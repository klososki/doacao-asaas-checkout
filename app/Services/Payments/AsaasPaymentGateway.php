<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AsaasPaymentGateway implements PaymentGateway
{
    private const CHARGE_STATUS = [
        'PENDING' => PaymentStatus::PENDING,
        'AWAITING_RISK_ANALYSIS' => PaymentStatus::PENDING,
        'CONFIRMED' => PaymentStatus::APPROVED,
        'RECEIVED' => PaymentStatus::APPROVED,
        'RECEIVED_IN_CASH' => PaymentStatus::APPROVED,
        'OVERDUE' => PaymentStatus::EXPIRED,
        'REFUNDED' => PaymentStatus::CANCELLED,
    ];

    private const EVENT_STATUS = [
        'PAYMENT_CONFIRMED' => PaymentStatus::APPROVED,
        'PAYMENT_RECEIVED' => PaymentStatus::APPROVED,
        'PAYMENT_OVERDUE' => PaymentStatus::EXPIRED,
        'PAYMENT_DELETED' => PaymentStatus::CANCELLED,
        'PAYMENT_REFUNDED' => PaymentStatus::CANCELLED,
        'PAYMENT_CREDIT_CARD_CAPTURE_REFUSED' => PaymentStatus::REJECTED,
        'PAYMENT_REPROVED_BY_RISK_ANALYSIS' => PaymentStatus::REJECTED,
    ];

    private const BILLING_TYPES = ['pix' => 'PIX', 'card' => 'CREDIT_CARD'];

    public function name(): string
    {
        return 'asaas';
    }

    public function createCheckout(Order $order, array $context): array
    {
        $existing = $this->call('GET', '/payments?externalReference='.urlencode($order->public_id).'&limit=1');
        $charge = $existing['data'][0] ?? null;

        if (! $charge) {
            $customer = $this->call('POST', '/customers', [
                'name' => $order->buyer_name,
                'email' => $order->buyer_email,
                'cpfCnpj' => $context['cpf'],
                'notificationDisabled' => true,
            ]);
            if (! is_string($customer['id'] ?? null)) {
                throw $this->invalidResponse();
            }

            $body = [
                'customer' => $customer['id'],
                'billingType' => self::BILLING_TYPES[$context['method']],
                'value' => round($order->total_cents / 100, 2),
                'dueDate' => now('America/Sao_Paulo')->addDay()->toDateString(),
                'description' => ($order->isDonation() ? 'Doação ' : 'Pedido ').substr($order->public_id, 0, 8),
                'externalReference' => $order->public_id,
            ];

            if (Str::isUuid($context['split']['wallet_id'] ?? null)) {
                $body['split'] = [[
                    'walletId' => $context['split']['wallet_id'],
                    'percentualValue' => $context['split']['percent'],
                ]];
            }
            $charge = $this->call('POST', '/payments', $body);
        }
        if (! is_string($charge['id'] ?? null)) {
            throw $this->invalidResponse();
        }

        $pix = [];
        if ($context['method'] === 'pix') {
            try {
                $pix = $this->call('GET', '/payments/'.rawurlencode($charge['id']).'/pixQrCode');
            } catch (PaymentGatewayException $e) {
                Log::warning('QR Code Pix indisponível', ['external_id' => $charge['id'], 'code' => $e->errorCode]);
            }
        }

        return [
            'external_id' => $charge['id'],
            'status' => self::CHARGE_STATUS[$charge['status'] ?? ''] ?? PaymentStatus::PENDING,
            'provider_status' => is_string($charge['status'] ?? null) ? $charge['status'] : null,
            'due_date' => is_string($charge['dueDate'] ?? null) ? $charge['dueDate'] : null,
            'checkout_url' => $charge['invoiceUrl'] ?? null,
            'pix_payload' => $pix['payload'] ?? null,
            'pix_qr_image' => isset($pix['encodedImage']) ? 'data:image/png;base64,'.$pix['encodedImage'] : null,
        ];
    }

    public function fetchCharge(Payment $payment): array
    {
        $charge = $this->call('GET', '/payments/'.rawurlencode($payment->external_id));
        if (($charge['id'] ?? null) !== $payment->external_id) {
            throw $this->invalidResponse();
        }

        return [
            'status' => ! empty($charge['deleted'])
                ? PaymentStatus::CANCELLED
                : (self::CHARGE_STATUS[$charge['status'] ?? ''] ?? null),
            'provider_status' => ! empty($charge['deleted']) ? 'DELETED' : ($charge['status'] ?? null),
            'amount_cents' => $this->toCents($charge['value'] ?? null),
        ];
    }

    public function validateWebhook(Request $request): bool
    {
        return WebhookToken::matches($request->header('asaas-access-token'));
    }

    public function parseWebhook(array $body): ?array
    {
        if (! is_string($body['id'] ?? null) || ! is_string($body['event'] ?? null)) {
            return null;
        }

        $payment = $body['payment'] ?? null;
        if (! str_starts_with($body['event'], 'PAYMENT_') || ! is_array($payment) || ! is_string($payment['id'] ?? null)) {
            return [
                'event_id' => $body['id'],
                'type' => $body['event'],
                'external_id' => null,
                'order_reference' => null,
                'status' => null,
                'provider_status' => null,
                'amount_cents' => null,
                'sanitized' => ['id' => $body['id'], 'event' => $body['event']],
            ];
        }

        return [
            'event_id' => $body['id'],
            'type' => $body['event'],
            'external_id' => $payment['id'],
            'order_reference' => is_string($payment['externalReference'] ?? null) ? $payment['externalReference'] : null,
            'status' => self::EVENT_STATUS[$body['event']] ?? null,
            'provider_status' => is_string($payment['status'] ?? null) ? $payment['status'] : null,
            'amount_cents' => $this->toCents($payment['value'] ?? null),
            'sanitized' => [
                'id' => $body['id'],
                'event' => $body['event'],
                'dateCreated' => $body['dateCreated'] ?? null,
                'payment' => [
                    'id' => $payment['id'],
                    'status' => $payment['status'] ?? null,
                    'billingType' => $payment['billingType'] ?? null,
                    'value' => $payment['value'] ?? null,
                    'externalReference' => $payment['externalReference'] ?? null,
                ],
            ],
        ];
    }

    private function call(string $method, string $path, ?array $body = null): array
    {
        $client = Http::baseUrl(rtrim((string) config('payments.asaas.base_url'), '/'))
            ->withHeaders(['access_token' => (string) config('payments.asaas.api_key'), 'User-Agent' => 'checkout-academico/1.0'])
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(config('payments.timeout'));

        if ($method === 'GET') {
            $client = $client->retry(3, function (int $attempt, Throwable $e) {
                $retryAfter = $e instanceof RequestException ? (int) $e->response->header('Retry-After') : 0;

                return min($retryAfter > 0 ? $retryAfter * 1000 : 300 * (2 ** ($attempt - 1)), 5000);
            }, function (Throwable $e) {
                return $e instanceof ConnectionException
                    || ($e instanceof RequestException && ($e->response->status() === 429 || $e->response->serverError()));
            }, throw: false);
        }

        try {
            $response = $client->send($method, $path, $body === null ? [] : ['json' => $body]);
        } catch (ConnectionException $e) {
            if (str_contains(strtolower($e->getMessage()), 'timed out')) {
                throw new PaymentGatewayException('PROVIDER_TIMEOUT', 'O provedor demorou para responder.', 504);
            }
            throw new PaymentGatewayException('PROVIDER_UNAVAILABLE', 'Não foi possível contatar o provedor.', 503);
        }

        if ($response->status() === 429) {
            throw new PaymentGatewayException('PROVIDER_RATE_LIMIT', 'Muitas requisições ao provedor. Tente em instantes.', 503);
        }
        if ($response->serverError()) {
            throw new PaymentGatewayException('PROVIDER_UNAVAILABLE', 'Provedor de pagamento indisponível.', 503);
        }

        $data = json_decode($response->body(), true);
        if (! is_array($data)) {
            throw $this->invalidResponse();
        }
        if (! $response->successful()) {
            Log::warning('Provedor recusou a requisição', [
                'http' => $response->status(),
                'codes' => array_column($data['errors'] ?? [], 'code'),
            ]);
            throw new PaymentGatewayException('PROVIDER_REFUSED', 'O provedor recusou a solicitação.', 422);
        }

        return $data;
    }

    private function toCents(mixed $value): ?int
    {
        return is_int($value) || is_float($value) ? (int) round($value * 100) : null;
    }

    private function invalidResponse(): PaymentGatewayException
    {
        return new PaymentGatewayException('PROVIDER_INVALID_RESPONSE', 'Resposta inválida do provedor.');
    }
}
