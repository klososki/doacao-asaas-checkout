<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\AsaasPaymentGateway;
use App\Services\Payments\PaymentGatewayException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AsaasGatewayTest extends TestCase
{
    private const BASE = 'https://api.teste/v3';

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.asaas.api_key' => 'chave', 'payments.asaas.base_url' => self::BASE]);
    }

    private function order(): Order
    {
        return new Order(['public_id' => '11111111-1111-4111-8111-111111111111', 'buyer_name' => 'Ana', 'buyer_email' => 'a@b.co', 'total_cents' => 12990]);
    }

    public function test_cria_cliente_cobranca_e_qr_pix(): void
    {
        Http::fake([
            self::BASE.'/payments?*' => Http::response(['data' => []]),
            self::BASE.'/customers' => Http::response(['id' => 'cus_1']),
            self::BASE.'/payments/pay_1/pixQrCode' => Http::response(['encodedImage' => 'QR', 'payload' => 'COPIA']),
            self::BASE.'/payments' => Http::response(['id' => 'pay_1', 'status' => 'PENDING', 'invoiceUrl' => 'https://fatura']),
        ]);

        $r = (new AsaasPaymentGateway)->createCheckout($this->order(), ['method' => 'pix', 'cpf' => '52998224725']);

        $this->assertSame('pay_1', $r['external_id']);
        $this->assertSame('COPIA', $r['pix_payload']);
        $this->assertSame('data:image/png;base64,QR', $r['pix_qr_image']);
        Http::assertSent(fn (Request $q) => $q->method() === 'POST' && $q->url() === self::BASE.'/payments'
            && $q['value'] === 129.9 && $q['billingType'] === 'PIX'
            && $q['externalReference'] === '11111111-1111-4111-8111-111111111111'
            && $q->hasHeader('access_token', 'chave'));
    }

    public function test_reaproveita_cobranca_apos_timeout(): void
    {
        Http::fake([
            self::BASE.'/payments?*' => Http::response(['data' => [['id' => 'pay_9', 'status' => 'PENDING', 'invoiceUrl' => 'https://f']]]),
            self::BASE.'/payments/pay_9/pixQrCode' => Http::response(['encodedImage' => 'Q', 'payload' => 'P']),
        ]);

        $r = (new AsaasPaymentGateway)->createCheckout($this->order(), ['method' => 'pix', 'cpf' => '52998224725']);

        $this->assertSame('pay_9', $r['external_id']);
        Http::assertNotSent(fn (Request $q) => $q->method() === 'POST');
    }

    public function test_nunca_repete_post(): void
    {
        Http::fake([
            self::BASE.'/payments?*' => Http::response(['data' => []]),
            self::BASE.'/customers' => Http::response([], 503),
        ]);

        try {
            (new AsaasPaymentGateway)->createCheckout($this->order(), ['method' => 'pix', 'cpf' => '52998224725']);
            $this->fail('Deveria falhar');
        } catch (PaymentGatewayException $e) {
            $this->assertSame('PROVIDER_UNAVAILABLE', $e->errorCode);
        }
        Http::assertSentCount(2);
    }

    public function test_trata_timeout_limite_e_json_invalido(): void
    {
        $payment = new Payment(['external_id' => 'pay_1']);
        foreach ([
            'PROVIDER_TIMEOUT' => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
            'PROVIDER_RATE_LIMIT' => Http::response([], 429),
            'PROVIDER_INVALID_RESPONSE' => Http::response('<html>', 200),
        ] as $code => $response) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake([self::BASE.'/*' => $response]);
            try {
                (new AsaasPaymentGateway)->fetchCharge($payment);
                $this->fail("Deveria falhar: {$code}");
            } catch (PaymentGatewayException $e) {
                $this->assertSame($code, $e->errorCode);
            }
        }
    }

    public function test_interpreta_webhook_sem_guardar_dados_pessoais(): void
    {
        $e = (new AsaasPaymentGateway)->parseWebhook([
            'id' => 'evt_1', 'event' => 'PAYMENT_RECEIVED', 'dateCreated' => '2026-11-21',
            'payment' => ['id' => 'pay_1', 'status' => 'RECEIVED', 'value' => 129.9, 'customer' => 'cus_1', 'creditCard' => ['creditCardNumber' => '1234']],
        ]);

        $this->assertSame('approved', $e['status']);
        $this->assertSame(12990, $e['amount_cents']);
        $this->assertStringNotContainsString('creditCard', json_encode($e['sanitized']));
        $this->assertNull((new AsaasPaymentGateway)->parseWebhook(['event' => 'X']));
    }
}
