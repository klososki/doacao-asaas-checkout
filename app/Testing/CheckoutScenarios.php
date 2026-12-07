<?php

namespace App\Testing;

use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\StoreController;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Product;
use App\Services\OrderService;
use App\Services\Payments\AsaasPaymentGateway;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedPaymentGateway;
use App\Support\PixPayload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class CheckoutScenarios
{
    public const CPF = '52998224725';
    private const TEST_TOKEN = 'token-de-teste-com-mais-de-32-caracteres-x';

    public const SAMPLE_BR_CODE = '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***63041D3D';

    private array $steps = [];
    private float $stepStart = 0;
    private SimulatedPaymentGateway $gateway;
    private PaymentService $payments;
    private OrderService $orders;
    private Product $product;

    public static function all(): array
    {
        return [
            'catalogo' => ['titulo' => 'RF01: catálogo mostra só produtos ativos', 'grupo' => 'Loja'],
            'total_backend' => ['titulo' => 'RF02: total calculado no backend', 'grupo' => 'Loja'],
            'entrada_invalida' => ['titulo' => 'RF02: rejeita produto inativo e quantidade inválida', 'grupo' => 'Loja'],
            'uuid' => ['titulo' => 'RF03: pedido com identificador único (UUID)', 'grupo' => 'Loja'],
            'pix_e_cartao' => ['titulo' => 'RF04/RF05: Pix com QR Code e cartão com link', 'grupo' => 'Pagamento'],
            'pix_falso_ou_api' => ['titulo' => 'Pix falso (simulador) ou Pix da API (BR Code)', 'grupo' => 'Pagamento'],
            'checkout_repetido' => ['titulo' => 'Checkout repetido gera uma única cobrança', 'grupo' => 'Pagamento'],
            'pagamento_estruturado' => ['titulo' => 'Situação do pagamento gravada no banco', 'grupo' => 'Pagamento'],
            'falha_provedor' => ['titulo' => 'Falha do provedor libera nova tentativa', 'grupo' => 'Pagamento'],
            'webhook_aprova' => ['titulo' => 'RF06: webhook autenticado aprova', 'grupo' => 'Webhook'],
            'webhook_sem_token' => ['titulo' => 'Segurança: webhook sem token ou com token errado', 'grupo' => 'Webhook'],
            'webhook_duplicado' => ['titulo' => 'RF07: evento reentregue não duplica', 'grupo' => 'Webhook'],
            'fora_de_ordem' => ['titulo' => 'Evento fora de ordem não desfaz aprovação', 'grupo' => 'Webhook'],
            'valor_divergente' => ['titulo' => 'Valor divergente não aprova', 'grupo' => 'Webhook'],
            'webhook_perdido' => ['titulo' => 'Webhook perdido é corrigido por consulta', 'grupo' => 'Webhook'],
            'doacao_split' => ['titulo' => 'Doação com repasse (split) para a carteira da ONG', 'grupo' => 'Doações'],
            'asaas_sandbox' => ['titulo' => 'Asaas sandbox: Pix real criado pela API', 'grupo' => 'Provedor real'],
        ];
    }

    public function run(string $key, bool $keepData = false): array
    {
        if (! isset(self::all()[$key])) {
            throw new RuntimeException("Cenário desconhecido: {$key}");
        }

        $this->steps = [];
        $started = microtime(true);
        $this->stepStart = $started;
        $error = null;
        $skipped = false;
        $previousToken = config('payments.webhook_token');

        Log::withContext(['teste' => $key]);

        DB::beginTransaction();
        try {
            config(['payments.webhook_token' => self::TEST_TOKEN]);
            $this->gateway = new SimulatedPaymentGateway();
            $this->payments = new PaymentService($this->gateway);
            $this->orders = new OrderService();
            $this->product = Product::create([
                'name' => 'Produto de teste '.Str::random(4), 'description' => 'Criado pelo teste', 'price_cents' => 3990,
            ]);
            $this->{Str::camel($key)}();
        } catch (ScenarioSkipped $e) {
            $skipped = true;
            $this->steps[] = ['texto' => $e->getMessage(), 'ok' => true, 'ms' => 0, 'pulado' => true];
        } catch (Throwable $e) {
            $error = $e->getMessage();
            $this->steps[] = ['texto' => 'Erro: '.$e->getMessage(), 'ok' => false, 'ms' => $this->elapsed()];
        } finally {
            config(['payments.webhook_token' => $previousToken]);
            $keepData && $error === null ? DB::commit() : DB::rollBack();
        }

        $ok = $error === null && ! in_array(false, array_column($this->steps, 'ok'), true);
        Log::log($ok ? 'info' : 'warning', 'Teste '.($skipped ? 'pulado' : ($ok ? 'passou' : 'falhou')), ['cenario' => $key]);

        return [
            'cenario' => $key,
            'titulo' => self::all()[$key]['titulo'],
            'ok' => $ok,
            'pulado' => $skipped,
            'passos' => $this->steps,
            'erro' => $error,
            'ms' => (int) round((microtime(true) - $started) * 1000),
        ];
    }

    private function catalogo(): void
    {
        $inactive = Product::create(['name' => 'Produto inativo', 'description' => 'x', 'price_cents' => 100, 'active' => false]);
        $ids = StoreController::search('')->pluck('id');
        $this->check($ids->contains($this->product->id), 'Produto ativo aparece no catálogo');
        $this->check(! $ids->contains($inactive->id), 'Produto inativo não aparece');
        $this->check(StoreController::search('Produto de teste')->pluck('id')->contains($this->product->id), 'Busca por nome encontra o produto');
    }

    private function totalBackend(): void
    {
        $quote = $this->orders->quote([$this->product->id => 2]);
        $this->check($quote['total_centavos'] === 7980, 'Total de 2 x R$ 39,90 = R$ 79,80, vindo do banco');
    }

    private function entradaInvalida(): void
    {
        $inactive = Product::create(['name' => 'Produto inativo', 'description' => 'x', 'price_cents' => 100, 'active' => false]);
        $this->expectValidation(fn () => $this->orders->quote([$inactive->id => 1]), 'Produto inativo é recusado');
        $this->expectValidation(fn () => $this->orders->quote([$this->product->id => 21]), 'Quantidade 21 é recusada');
        $this->expectValidation(fn () => $this->orders->quote([]), 'Carrinho vazio é recusado');
    }

    private function uuid(): void
    {
        $a = $this->order();
        $b = $this->order();
        $this->check(Str::isUuid($a->public_id), "Pedido criado com UUID {$a->public_id}");
        $this->check($a->public_id !== $b->public_id, 'Dois pedidos têm IDs diferentes');
    }

    private function pixECartao(): void
    {
        $pix = $this->paidOrder('pix');
        $this->check((bool) $pix->pix_payload, 'Pix tem código copia e cola');
        $this->check(str_starts_with((string) $pix->pix_qr_image, 'data:image/'), 'Pix tem imagem de QR Code');

        $card = $this->paidOrder('card');
        $this->check((bool) $card->checkout_url, 'Cartão tem link para a página de pagamento');
        $this->check($card->pix_payload === null, 'Cartão não tem código Pix');
    }

    private function pixFalsoOuApi(): void
    {
        $fake = PixPayload::inspect((string) $this->paidOrder('pix')->pix_payload);
        $this->check($fake['origem'] === PixPayload::ORIGIN_SIMULATED, 'Pix do simulador é identificado como FALSO');
        $this->check(! $fake['valido'], 'Pix falso não passa como BR Code pagável');

        $real = PixPayload::inspect(self::SAMPLE_BR_CODE);
        $this->check($real['origem'] === PixPayload::ORIGIN_API && $real['valido'], 'BR Code no padrão do Banco Central é reconhecido como Pix da API');

        $tampered = PixPayload::inspect(substr(self::SAMPLE_BR_CODE, 0, -4).'0000');
        $this->check($tampered['origem'] === PixPayload::ORIGIN_INVALID, 'BR Code adulterado (CRC errado) é rejeitado');
    }

    private function checkoutRepetido(): void
    {
        $order = $this->order();
        $first = $this->payments->startCheckout($order, 'pix', self::CPF);
        $second = $this->payments->startCheckout($order, 'pix', self::CPF);
        $this->check($first->id === $second->id, 'A segunda chamada devolve a mesma cobrança');
        $this->check(Payment::where('order_id', $order->id)->count() === 1, 'Só existe 1 pagamento no banco para o pedido');
    }

    private function pagamentoEstruturado(): void
    {
        $payment = $this->paidOrder('pix');
        $this->check($payment->amount_cents === $payment->order->total_cents, 'Valor da cobrança gravado em centavos');
        $this->check($payment->provider_status === 'PENDING', 'Status do provedor gravado (PENDING)');
        $this->check($payment->due_date !== null, 'Vencimento gravado: '.$payment->due_date?->format('d/m/Y'));

        $this->deliver($this->event($payment, 'approved'));
        $payment->refresh();
        $this->check($payment->status === 'approved' && $payment->provider_status === 'RECEIVED', 'Após aprovação: approved / RECEIVED');
        $this->check($payment->paid_at !== null, 'Data do pagamento gravada');
        $this->check(str_contains((string) $payment->status_detail, 'webhook'), 'Detalhe: '.$payment->status_detail);
    }

    private function falhaProvedor(): void
    {
        $order = $this->order();
        $broken = new PaymentService(new class extends SimulatedPaymentGateway {
            public function createCheckout(Order $order, array $context): array
            {
                throw new PaymentGatewayException('PROVIDER_TIMEOUT', 'Demorou', 504);
            }
        });
        try {
            $broken->startCheckout($order, 'pix', self::CPF);
            $this->check(false, 'Deveria ter falhado');
        } catch (PaymentGatewayException $e) {
            $this->check($e->errorCode === 'PROVIDER_TIMEOUT', 'Provedor fora do ar devolve PROVIDER_TIMEOUT');
        }
        $this->check(Payment::where('order_id', $order->id)->count() === 0, 'Reserva do pagamento foi desfeita');
        $this->check((bool) $this->payments->startCheckout($order, 'pix', self::CPF)->external_id, 'Nova tentativa cria a cobrança');
    }

    private function webhookAprova(): void
    {
        $payment = $this->paidOrder('pix');
        $response = $this->deliver($this->event($payment, 'approved'));
        $this->check($response['http'] === 200, 'Webhook com token responde 200');
        $this->check($payment->order->fresh()->status === 'approved', 'Pedido ficou APROVADO');
    }

    private function webhookSemToken(): void
    {
        $payment = $this->paidOrder('pix');
        $this->check($this->deliver($this->event($payment, 'approved'), null)['http'] === 401, 'Sem token: 401');
        $this->check($this->deliver($this->event($payment, 'approved'), 'errado')['http'] === 401, 'Token errado: 401');
        $this->check($payment->order->fresh()->status === 'pending', 'Pedido continua pendente');
    }

    private function webhookDuplicado(): void
    {
        $payment = $this->paidOrder('pix');
        $event = $this->event($payment, 'approved');
        $this->check(($this->deliver($event)['duplicado'] ?? null) === false, '1ª entrega processada');
        $this->check(($this->deliver($event)['duplicado'] ?? null) === true, '2ª entrega reconhecida como duplicada');
        $this->check(DB::table('order_status_histories')->where('order_id', $payment->order_id)->where('to_status', 'approved')->count() === 1, 'Só uma mudança para aprovado no histórico');
    }

    private function foraDeOrdem(): void
    {
        $payment = $this->paidOrder('pix');
        $this->deliver($this->event($payment, 'approved'));
        $late = $this->deliver($this->event($payment, 'rejected'));
        $this->check(($late['resultado'] ?? null) === PaymentService::EVENT_IGNORED, 'Recusa atrasada foi ignorada');
        $this->check($payment->order->fresh()->status === 'approved', 'Pedido continua aprovado');
    }

    private function valorDivergente(): void
    {
        $payment = $this->paidOrder('pix');
        $this->deliver($this->event($payment, 'approved', 1));
        $this->check($payment->order->fresh()->status === 'pending', 'Webhook com R$ 0,01 não aprova o pedido');
        $this->check(str_contains((string) $payment->fresh()->status_detail, 'divergente'), 'Motivo registrado no pagamento');
    }

    private function webhookPerdido(): void
    {
        $payment = $this->paidOrder('pix');
        $this->gateway->simulate($payment->external_id, 'approved');
        $this->check($this->gateway->fetchCharge($payment)['status'] === 'approved', 'No provedor já está pago (webhook não chegou)');
        $this->check($payment->order->fresh()->status === 'pending', 'No sistema ainda está pendente');
        $this->payments->sync($payment->order);
        $this->check($payment->order->fresh()->status === 'approved', 'Consulta ao provedor corrigiu para aprovado');
        $this->check(DB::table('order_status_histories')->where('order_id', $payment->order_id)->where('to_status', 'approved')->value('source') === 'consulta', 'Histórico mostra origem "consulta"');
    }

    private function doacaoSplit(): void
    {
        $ong = Organization::create(['name' => 'ONG de teste', 'cause' => 'Teste', 'asaas_wallet_id' => 'carteira-teste-123']);
        $order = $this->orders->createDonation(['buyer_name' => 'Ana Teste', 'buyer_email' => 'ana@teste.com'], $ong, 2500);
        $this->check($order->isDonation() && $order->total_cents === 2500, 'Doação de R$ 25,00 criada');
        $payment = $this->payments->startCheckout($order, 'pix', self::CPF);
        $this->check($payment->split_wallet_id === 'carteira-teste-123', 'Cobrança indica a carteira da ONG');
        $split = $this->gateway->charge($payment->external_id)['split'] ?? null;
        $this->check(($split['wallet_id'] ?? null) === 'carteira-teste-123', 'Provedor recebeu o split ('.($split['percent'] ?? '?').'% para a ONG)');
        $this->expectValidation(fn () => $this->orders->createDonation(['buyer_name' => 'Ana', 'buyer_email' => 'a@a.test'], $ong, 100), 'Doação abaixo do mínimo é recusada');
    }

    private function asaasSandbox(): void
    {
        $gateway = app(PaymentGateway::class);
        if (! $gateway instanceof AsaasPaymentGateway || ! config('payments.asaas.api_key')) {
            throw new ScenarioSkipped('Pulado: ative PAYMENT_DRIVER=asaas e ASAAS_API_KEY para criar um Pix real no sandbox.');
        }
        if (! str_contains((string) config('payments.asaas.base_url'), 'sandbox')) {
            throw new ScenarioSkipped('Pulado: por segurança, só roda contra o sandbox do Asaas.');
        }

        $order = $this->order();
        $payment = (new PaymentService($gateway))->startCheckout($order, 'pix', self::CPF);
        $this->check(str_starts_with((string) $payment->external_id, 'pay_'), "Cobrança criada no Asaas: {$payment->external_id}");
        $inspection = $payment->pixInspection();
        $this->check($inspection !== null, 'A API devolveu um Pix copia e cola');
        if ($inspection) {
            $this->check($inspection['origem'] === PixPayload::ORIGIN_API, 'O código é um BR Code real (Pix da API)');
        }
    }

    private function order(int $quantity = 2): Order
    {
        return $this->orders->create(['buyer_name' => 'Ana Teste', 'buyer_email' => 'ana@teste.com'], [$this->product->id => $quantity]);
    }

    private function paidOrder(string $method): Payment
    {
        $order = $this->order();
        $payment = $this->payments->startCheckout($order, $method, self::CPF);
        $this->steps[] = ['texto' => "Pedido {$order->public_id} criado com cobrança {$payment->external_id} ({$method})", 'ok' => true, 'ms' => $this->elapsed()];

        return $payment->fresh('order');
    }

    private function event(Payment $payment, string $status, ?int $value = null): array
    {
        return [
            'id' => 'evt_teste_'.Str::random(10),
            'event' => 'TESTE',
            'status' => $status,
            'payment' => ['id' => $payment->external_id, 'value' => $value ?? $payment->order->total_cents],
        ];
    }

    private function deliver(array $body, ?string $token = self::TEST_TOKEN): array
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($token !== null) {
            $server['HTTP_X_SIMULATOR_TOKEN'] = $token;
        }
        $request = Request::create('/api/webhooks/simulated', 'POST', server: $server, content: json_encode($body));
        $response = app(WebhookController::class)($request, 'simulated', $this->gateway, $this->payments);

        return ['http' => $response->getStatusCode()] + (array) $response->getData(true);
    }

    private function check(bool $condition, string $text): void
    {
        $this->steps[] = ['texto' => $text, 'ok' => $condition, 'ms' => $this->elapsed()];
    }

    private function expectValidation(callable $fn, string $text): void
    {
        try {
            $fn();
            $this->check(false, $text);
        } catch (ValidationException) {
            $this->check(true, $text);
        }
    }

    private function elapsed(): int
    {
        $now = microtime(true);
        $ms = (int) round(($now - $this->stepStart) * 1000);
        $this->stepStart = $now;

        return $ms;
    }
}
