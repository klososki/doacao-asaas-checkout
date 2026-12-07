<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class SimulatedPaymentGateway implements PaymentGateway
{
    public const RESULTS = [
        PaymentStatus::APPROVED, PaymentStatus::REJECTED, PaymentStatus::EXPIRED, PaymentStatus::CANCELLED,
    ];

    private const PROVIDER_STATUS = [
        PaymentStatus::PENDING => 'PENDING',
        PaymentStatus::APPROVED => 'RECEIVED',
        PaymentStatus::REJECTED => 'REFUSED',
        PaymentStatus::EXPIRED => 'OVERDUE',
        PaymentStatus::CANCELLED => 'DELETED',
    ];

    public function name(): string
    {
        return 'simulated';
    }

    public function createCheckout(Order $order, array $context): array
    {
        $externalId = 'SIM-'.strtoupper(bin2hex(random_bytes(6)));
        Cache::forever($this->key($externalId), [
            'status' => PaymentStatus::PENDING,
            'amount_cents' => $order->total_cents,
            'order_reference' => $order->public_id,
            'split' => $context['split'] ?? null,
        ]);

        $pix = $context['method'] === 'pix' ? 'PIX-SIMULADO-SEM-VALOR-'.$externalId : null;

        return [
            'external_id' => $externalId,
            'status' => PaymentStatus::PENDING,
            'provider_status' => self::PROVIDER_STATUS[PaymentStatus::PENDING],
            'due_date' => now('America/Sao_Paulo')->addDay()->toDateString(),
            'checkout_url' => route('payments.show', $externalId),
            'pix_payload' => $pix,
            'pix_qr_image' => $pix ? $this->qrCode($pix) : null,
        ];
    }

    public function fetchCharge(Payment $payment): array
    {
        $charge = $this->charge($payment->external_id);
        if (! $charge) {
            throw new PaymentGatewayException('PROVIDER_NOT_FOUND', 'Cobrança não encontrada no simulador.', 404);
        }

        return [
            'status' => $charge['status'],
            'provider_status' => self::PROVIDER_STATUS[$charge['status']] ?? null,
            'amount_cents' => $charge['amount_cents'],
        ];
    }

    public function charge(string $externalId): ?array
    {
        return Cache::get($this->key($externalId));
    }

    public function simulate(string $externalId, string $result): ?array
    {
        $charge = $this->charge($externalId);
        if (! $charge || ! in_array($result, self::RESULTS, true)) {
            return null;
        }

        $charge['status'] = $result;
        Cache::forever($this->key($externalId), $charge);

        return [
            'id' => 'evt_'.Str::uuid(),
            'event' => 'SIMULATED_'.strtoupper($result),
            'status' => $result,
            'payment' => [
                'id' => $externalId,
                'status' => self::PROVIDER_STATUS[$result],
                'value' => $charge['amount_cents'],
                'externalReference' => $charge['order_reference'],
            ],
        ];
    }

    public function validateWebhook(Request $request): bool
    {
        return WebhookToken::matches($request->header('x-simulator-token'));
    }

    public function parseWebhook(array $body): ?array
    {
        $payment = $body['payment'] ?? null;
        if (! is_string($body['id'] ?? null) || ! is_string($body['event'] ?? null)
            || ! is_array($payment) || ! is_string($payment['id'] ?? null)
            || ! in_array($body['status'] ?? null, self::RESULTS, true)) {
            return null;
        }

        return [
            'event_id' => $body['id'],
            'type' => $body['event'],
            'external_id' => $payment['id'],
            'order_reference' => is_string($payment['externalReference'] ?? null) ? $payment['externalReference'] : null,
            'status' => $body['status'],
            'provider_status' => self::PROVIDER_STATUS[$body['status']],
            'amount_cents' => is_int($payment['value'] ?? null) ? $payment['value'] : null,
            'sanitized' => [
                'id' => $body['id'],
                'event' => $body['event'],
                'status' => $body['status'],
                'payment' => ['id' => $payment['id'], 'value' => $payment['value'] ?? null],
            ],
        ];
    }

    private function key(string $externalId): string
    {
        return 'simulated_charge:'.$externalId;
    }

    private function qrCode(string $text): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd()));

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($text));
    }
}
