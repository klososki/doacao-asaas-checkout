<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\SimulatedPaymentGateway;
use App\Testing\CheckoutScenarios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class CheckoutFlowTest extends TestCase
{
    use RefreshDatabase;

    private const CPF = '529.982.247-25';
    private const TOKEN = 'token-de-teste-com-mais-de-32-caracteres';
    private Product $caneca;
    private Product $inativo;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.driver' => 'simulated', 'payments.webhook_token' => self::TOKEN, 'store.mode' => 'loja']);
        $this->caneca = Product::create(['name' => 'Caneca', 'description' => 'x', 'price_cents' => 3990]);
        $this->inativo = Product::create(['name' => 'Inativo', 'description' => 'x', 'price_cents' => 100, 'active' => false]);
    }

    private function pedido(int $quantidade = 2): array
    {
        return $this->postJson('/api/pedidos', [
            'comprador' => 'Ana Teste',
            'email' => 'ana@exemplo.com',
            'itens' => [['produto_id' => $this->caneca->id, 'quantidade' => $quantidade]],
        ])->assertCreated()->json();
    }

    private function pedidoComCobranca(string $metodo = 'pix'): array
    {
        $pedido = $this->pedido();
        $dados = $this->postJson("/api/pedidos/{$pedido['id']}/checkout", ['metodo' => $metodo, 'cpf' => self::CPF])
            ->assertCreated()->json();

        return ['id' => $pedido['id'], 'externo' => $dados['pagamento']['id_externo'], 'total' => $pedido['total_centavos'], 'dados' => $dados];
    }

    private function webhook(array $corpo, ?string $token = self::TOKEN)
    {
        return $this->postJson('/api/webhooks/simulated', $corpo, $token ? ['x-simulator-token' => $token] : []);
    }

    private function evento(string $id, string $externo, string $status, int $valor): array
    {
        return ['id' => $id, 'event' => 'TESTE', 'status' => $status, 'payment' => ['id' => $externo, 'value' => $valor]];
    }

    private function statusDe(string $id): string
    {
        return Order::where('public_id', $id)->value('status');
    }

    public function test_rf01_lista_apenas_produtos_ativos(): void
    {
        $this->get('/')->assertOk()->assertSee('Caneca')->assertDontSee('Inativo');
        $this->getJson('/api/produtos')->assertOk()->assertJsonCount(1);
    }

    public function test_rf02_total_ignora_preco_do_navegador(): void
    {
        $this->postJson('/api/pedidos/cotacao', [
            'itens' => [['produto_id' => $this->caneca->id, 'quantidade' => 2, 'preco_centavos' => 1]],
            'total_centavos' => 1,
        ])->assertOk()->assertJsonPath('total_centavos', 7980);
    }

    public function test_rf02_rejeita_produto_inativo_e_entrada_invalida(): void
    {
        $this->postJson('/api/pedidos/cotacao', ['itens' => [['produto_id' => $this->inativo->id, 'quantidade' => 1]]])->assertUnprocessable();
        $this->postJson('/api/pedidos/cotacao', ['itens' => [['produto_id' => '1 OR 1=1', 'quantidade' => 1]]])->assertUnprocessable();
        $this->postJson('/api/pedidos/cotacao', ['itens' => [['produto_id' => $this->caneca->id, 'quantidade' => 21]]])->assertUnprocessable();
    }

    public function test_rf03_pedidos_tem_identificador_unico(): void
    {
        $a = $this->pedido();
        $b = $this->pedido();
        $this->assertTrue(Str::isUuid($a['id']));
        $this->assertNotSame($a['id'], $b['id']);
    }

    public function test_rf04_rf05_pix_tem_qr_e_cartao_tem_link(): void
    {
        $pix = $this->pedidoComCobranca('pix')['dados']['pagamento'];
        $this->assertNotEmpty($pix['pix_copia_cola']);
        $this->assertStringStartsWith('data:image/', $pix['pix_qr_image']);

        $cartao = $this->pedidoComCobranca('card')['dados']['pagamento'];
        $this->assertNotEmpty($cartao['checkout_url']);
        $this->assertNull($cartao['pix_copia_cola']);
    }

    public function test_fluxo_web_completo_ate_aprovacao(): void
    {
        $this->from('/')->post('/carrinho', ['product_id' => $this->caneca->id, 'quantity' => 2])->assertRedirect('/');
        $this->get('/checkout')->assertOk()->assertSee('R$ 79,80');
        $this->post('/checkout', ['buyer_name' => 'Ana Teste', 'buyer_email' => 'ana@exemplo.com', 'method' => 'pix', 'cpf' => self::CPF])->assertRedirect();

        $order = Order::firstOrFail();
        $payment = $order->payments()->firstOrFail();
        $this->assertSame(7980, $order->total_cents);
        $this->get("/pedido/{$order->public_id}")->assertOk()->assertSee('Pix copia e cola')->assertSee('Pix falso (simulador)')->assertDontSee('ana@exemplo.com');
        $this->post("/pagamento/{$payment->external_id}/simular", ['result' => 'approved', 'delivery' => 'normal'])->assertRedirect();
        $this->assertSame('approved', $order->fresh()->status);
    }

    public function test_checkout_repetido_gera_uma_unica_cobranca(): void
    {
        $p = $this->pedidoComCobranca();
        $this->postJson("/api/pedidos/{$p['id']}/checkout", ['metodo' => 'pix', 'cpf' => self::CPF])->assertCreated();
        $this->assertSame(1, Payment::count());
    }

    public function test_rf06_webhook_autenticado_aprova(): void
    {
        $p = $this->pedidoComCobranca();
        $this->webhook($this->evento('evt_ok', $p['externo'], 'approved', $p['total']))->assertOk();
        $this->assertSame('approved', $this->statusDe($p['id']));
    }

    public function test_seguranca_webhook_sem_token_ou_errado(): void
    {
        $p = $this->pedidoComCobranca();
        $this->webhook($this->evento('evt_a', $p['externo'], 'approved', $p['total']), null)->assertUnauthorized();
        $this->webhook($this->evento('evt_b', $p['externo'], 'approved', $p['total']), 'errado')->assertUnauthorized();
        $this->assertSame('pending', $this->statusDe($p['id']));
    }

    public function test_seguranca_token_nao_configurado_rejeita_tudo(): void
    {
        $p = $this->pedidoComCobranca();
        config(['payments.webhook_token' => '']);
        $this->webhook($this->evento('evt_c', $p['externo'], 'approved', $p['total']), '')->assertUnauthorized();
    }

    public function test_seguranca_tela_de_retorno_nao_aprova(): void
    {
        $p = $this->pedidoComCobranca();
        $this->get("/pedido/{$p['id']}?status=approved")->assertOk();
        $this->postJson("/api/pedidos/{$p['id']}/sincronizar", ['status' => 'approved'])->assertOk();
        $this->assertSame('pending', $this->statusDe($p['id']));
    }

    public function test_rf07_evento_reentregue_nao_duplica(): void
    {
        $p = $this->pedidoComCobranca();
        $e = $this->evento('evt_dup', $p['externo'], 'approved', $p['total']);
        $this->webhook($e)->assertOk()->assertJsonPath('duplicado', false);
        $this->webhook($e)->assertOk()->assertJsonPath('duplicado', true);
        $this->assertSame(1, DB::table('order_status_histories')->where('to_status', 'approved')->count());
        $this->assertSame(1, DB::table('payment_events')->count());
    }

    public function test_evento_fora_de_ordem_nao_desfaz_aprovacao(): void
    {
        $p = $this->pedidoComCobranca();
        $this->webhook($this->evento('evt_1', $p['externo'], 'approved', $p['total']));
        $this->webhook($this->evento('evt_2', $p['externo'], 'rejected', $p['total']));
        $this->assertSame('approved', $this->statusDe($p['id']));
    }

    public function test_valor_divergente_nao_aprova(): void
    {
        $p = $this->pedidoComCobranca();
        $this->webhook($this->evento('evt_v', $p['externo'], 'approved', 1))->assertOk();
        $this->assertSame('pending', $this->statusDe($p['id']));
    }

    public function test_webhook_perdido_e_reconciliado_por_consulta(): void
    {
        $p = $this->pedidoComCobranca();
        $this->post("/pagamento/{$p['externo']}/simular", ['result' => 'approved', 'delivery' => 'lost'])->assertRedirect();
        $this->assertSame('approved', app(PaymentGateway::class)->fetchCharge(Payment::firstOrFail())['status']);
        $this->assertSame('pending', $this->statusDe($p['id']));

        $this->postJson("/api/pedidos/{$p['id']}/sincronizar")->assertOk();
        $this->assertSame('approved', $this->statusDe($p['id']));
        $this->assertSame('consulta', DB::table('order_status_histories')->where('to_status', 'approved')->value('source'));
    }

    public function test_falha_do_provedor_libera_nova_tentativa(): void
    {
        $pedido = $this->pedido();
        $real = app(PaymentGateway::class);
        $this->app->instance(PaymentGateway::class, new class extends SimulatedPaymentGateway {
            public function createCheckout(Order $order, array $context): array
            {
                throw new PaymentGatewayException('PROVIDER_TIMEOUT', 'Demorou', 504);
            }
        });
        $this->postJson("/api/pedidos/{$pedido['id']}/checkout", ['metodo' => 'pix', 'cpf' => self::CPF])
            ->assertStatus(504)->assertJsonPath('erro.codigo', 'PROVIDER_TIMEOUT');
        $this->assertSame(0, Payment::count());

        $this->app->instance(PaymentGateway::class, $real);
        $this->postJson("/api/pedidos/{$pedido['id']}/checkout", ['metodo' => 'pix', 'cpf' => self::CPF])->assertCreated();
    }

    public function test_privacidade_nao_expoe_email_nem_salva_cpf(): void
    {
        $p = $this->pedidoComCobranca();
        $this->getJson("/api/pedidos/{$p['id']}")->assertOk()->assertDontSee('ana@exemplo.com');
        foreach (['orders', 'payments', 'payment_events'] as $tabela) {
            foreach (Schema::getColumnListing($tabela) as $coluna) {
                $this->assertDoesNotMatchRegularExpression('/cpf|cvv|card_number/i', $coluna);
            }
        }
    }

    public function test_cenarios_do_laboratorio_passam(): void
    {
        $lab = new CheckoutScenarios();
        foreach (array_keys(CheckoutScenarios::all()) as $cenario) {
            $resultado = $lab->run($cenario);
            $falhas = array_column(array_filter($resultado['passos'], fn ($p) => ! $p['ok']), 'texto');
            $this->assertTrue($resultado['ok'], "Cenário {$cenario} falhou: ".implode('; ', $falhas).' '.$resultado['erro']);
        }
        $this->assertSame(0, Order::count());
    }
}
