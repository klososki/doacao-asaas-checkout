<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PaymentService
{
    private const SYNC_INTERVAL_MS = 3000;
    private const STALE_RESERVATION_SECONDS = 60;

    public const EVENT_APPLIED = 'aplicado';
    public const EVENT_IGNORED = 'ignorado';
    public const EVENT_NO_PAYMENT = 'sem_pagamento';
    public const EVENT_OTHER = 'outro_dominio';

    public function __construct(private readonly PaymentGateway $gateway)
    {
    }

    public function startCheckout(Order $order, string $method, string $cpf): Payment
    {
        Payment::where('order_id', $order->id)
            ->whereNull('external_id')
            ->where('created_at', '<', now()->subSeconds(self::STALE_RESERVATION_SECONDS))
            ->delete();

        $existing = Payment::where('order_id', $order->id)->first();
        if ($existing?->external_id) {
            return $existing;
        }
        if ($existing) {
            throw $this->inProgress();
        }
        if ($order->fresh()->status !== PaymentStatus::PENDING) {
            throw new PaymentGatewayException('ORDER_CLOSED', 'Este pedido não aceita pagamento.', 409);
        }

        $split = $this->splitFor($order);

        try {
            $payment = Payment::create([
                'order_id' => $order->id,
                'provider' => $this->gateway->name(),
                'method' => $method,
                'amount_cents' => $order->total_cents,
                'status' => PaymentStatus::PENDING,
                'status_detail' => 'Criando cobrança no provedor',
                'split_wallet_id' => $split['wallet_id'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw $this->inProgress();
        }

        try {
            $charge = $this->gateway->createCheckout($order, ['method' => $method, 'cpf' => $cpf, 'split' => $split]);
            $payment->update([
                'external_id' => $charge['external_id'],
                'provider_status' => $charge['provider_status'] ?? null,
                'status_detail' => 'Aguardando pagamento',
                'due_date' => $charge['due_date'] ?? null,
                'checkout_url' => $charge['checkout_url'],
                'pix_payload' => $charge['pix_payload'],
                'pix_qr_image' => $charge['pix_qr_image'],
            ]);
        } catch (Throwable $e) {
            Payment::whereKey($payment->id)->whereNull('external_id')->delete();
            Log::warning('Falha ao criar cobrança', [
                'order' => $order->public_id,
                'code' => $e instanceof PaymentGatewayException ? $e->errorCode : class_basename($e),
            ]);
            throw $e;
        }

        Log::info('Cobrança criada', [
            'order' => $order->public_id,
            'provider' => $this->gateway->name(),
            'external_id' => $charge['external_id'],
            'method' => $method,
            'split' => $split['wallet_id'] ?? null,
        ]);

        return $payment;
    }

    public function sync(Order $order): array
    {
        $payment = Payment::where('order_id', $order->id)->first();

        if (! $payment?->external_id || $payment->provider !== $this->gateway->name()) {
            return ['synced' => false, 'warning' => null];
        }
        if ($payment->synced_at && $payment->synced_at->diffInMilliseconds(now()) < self::SYNC_INTERVAL_MS) {
            return ['synced' => false, 'warning' => null];
        }

        $payment->update(['synced_at' => now()]);

        try {
            $remote = $this->gateway->fetchCharge($payment);
        } catch (PaymentGatewayException $e) {
            Log::warning('Falha ao consultar o provedor', ['order' => $order->public_id, 'code' => $e->errorCode]);

            return ['synced' => false, 'warning' => 'Não foi possível consultar o provedor agora.'];
        }

        DB::transaction(function () use ($payment, $remote) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $this->applyStatus($locked, $remote['status'], $remote['amount_cents'], 'consulta', $remote['provider_status'] ?? null);
        });

        return ['synced' => true, 'warning' => null];
    }

    public function handleWebhook(array $event): array
    {
        $result = DB::transaction(function () use ($event) {
            $inserted = DB::table('payment_events')->insertOrIgnore([
                'provider' => $this->gateway->name(),
                'event_id' => $event['event_id'],
                'external_reference' => $event['external_id'],
                'type' => Str::limit($event['type'], 60, ''),
                'sanitized_payload' => json_encode($event['sanitized'], JSON_UNESCAPED_UNICODE),
                'received_at' => now(),
            ]);

            if ($inserted === 0) {
                return ['duplicado' => true, 'aplicado' => false, 'resultado' => 'duplicado'];
            }

            $outcome = $this->applyEvent($event);
            DB::table('payment_events')
                ->where('provider', $this->gateway->name())
                ->where('event_id', $event['event_id'])
                ->update(['result' => $outcome]);

            return ['duplicado' => false, 'aplicado' => $outcome === self::EVENT_APPLIED, 'resultado' => $outcome];
        });

        Log::info('Webhook recebido', [
            'provider' => $this->gateway->name(),
            'event' => $event['event_id'],
            'type' => $event['type'],
            'external_id' => $event['external_id'],
            'resultado' => $result['resultado'],
        ]);

        return $result;
    }

    private function applyEvent(array $event): string
    {
        if (! $event['external_id']) {
            return self::EVENT_OTHER;
        }

        $payment = Payment::where('provider', $this->gateway->name())
            ->where('external_id', $event['external_id'])
            ->lockForUpdate()->first();

        if (! $payment && $event['order_reference'] && Str::isUuid($event['order_reference'])) {
            $orderId = Order::where('public_id', strtolower($event['order_reference']))->value('id');
            $candidate = $orderId
                ? Payment::where('order_id', $orderId)->where('provider', $this->gateway->name())
                    ->whereNull('external_id')->lockForUpdate()->first()
                : null;
            if ($candidate) {
                $candidate->update(['external_id' => $event['external_id']]);
                $payment = $candidate;
            }
        }

        if (! $payment) {
            Log::warning('Webhook sem pagamento correspondente', ['event' => $event['event_id'], 'type' => $event['type']]);

            return self::EVENT_NO_PAYMENT;
        }

        $applied = $this->applyStatus($payment, $event['status'], $event['amount_cents'], 'webhook', $event['provider_status'] ?? null);

        return $applied ? self::EVENT_APPLIED : self::EVENT_IGNORED;
    }

    private function applyStatus(Payment $payment, ?string $new, ?int $amountCents, string $source, ?string $providerStatus = null): bool
    {
        if ($providerStatus && $providerStatus !== $payment->provider_status) {
            $payment->update(['provider_status' => $providerStatus]);
        }
        if (! $new || $new === $payment->status) {
            return false;
        }
        if (! PaymentStatus::canTransition($payment->status, $new)) {
            Log::notice('Transição ignorada', ['payment' => $payment->id, 'from' => $payment->status, 'to' => $new, 'source' => $source]);

            return false;
        }

        $order = Order::whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
        if ($new === PaymentStatus::APPROVED && $amountCents !== $order->total_cents) {
            Log::error('Valor divergente: aprovação bloqueada', [
                'order' => $order->public_id, 'expected' => $order->total_cents, 'received' => $amountCents, 'source' => $source,
            ]);
            $payment->update(['status_detail' => 'Valor divergente: aprovação bloqueada']);

            return false;
        }

        $previous = $payment->status;
        $payment->update([
            'status' => $new,
            'status_detail' => PaymentStatus::detail($new, $source),
            'processed_at' => now(),
            'paid_at' => $new === PaymentStatus::APPROVED ? now() : $payment->paid_at,
        ]);
        $order->update(['status' => $new]);
        OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => $previous,
            'to_status' => $new,
            'source' => $source,
            'created_at' => now(),
        ]);
        Log::info('Status atualizado', ['order' => $order->public_id, 'from' => $previous, 'to' => $new, 'source' => $source]);

        return true;
    }

    private function splitFor(Order $order): ?array
    {
        if (! $order->isDonation()) {
            return null;
        }
        $wallet = $order->organization?->asaas_wallet_id;
        if (! $wallet) {
            Log::warning('ONG sem carteira: doação fica na conta da plataforma', ['order' => $order->public_id]);

            return null;
        }
        $fee = max(0.0, min(100.0, (float) config('store.donation_platform_fee_percent')));

        return ['wallet_id' => $wallet, 'percent' => round(100 - $fee, 2)];
    }

    private function inProgress(): PaymentGatewayException
    {
        return new PaymentGatewayException('CHECKOUT_IN_PROGRESS', 'O pagamento deste pedido já está sendo criado.', 409);
    }
}
