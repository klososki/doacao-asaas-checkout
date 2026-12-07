<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Testing\CheckoutScenarios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    private const CPF = '529.982.247-25';
    private Product $caneca;
    private Product $caderno;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.driver' => 'simulated', 'payments.webhook_token' => 'token-de-teste-com-mais-de-32-caracteres', 'store.mode' => 'loja']);
        $this->caneca = Product::create(['name' => 'Caneca', 'description' => 'Cerâmica', 'price_cents' => 3990, 'image_path' => 'img/produtos/caneca.jpg']);
        $this->caderno = Product::create(['name' => 'Caderno', 'description' => 'Pontilhado', 'price_cents' => 4590]);
    }

    private function comprador(array $extra = []): array
    {
        return ['buyer_name' => 'Ana Teste', 'buyer_email' => 'ana@exemplo.com', 'method' => 'pix', 'cpf' => self::CPF] + $extra;
    }

    public function test_adicionar_ao_carrinho_continua_na_pagina(): void
    {
        $this->from('/?q=can')->post('/carrinho', ['product_id' => $this->caneca->id, 'quantity' => 1])
            ->assertRedirect('/?q=can')->assertSessionHas('cart', [$this->caneca->id => 1]);

        $this->postJson('/carrinho', ['product_id' => $this->caneca->id, 'quantity' => 2])
            ->assertOk()->assertJsonPath('itens_no_carrinho', 3);
    }

    public function test_comprar_agora_vai_ao_checkout_sem_mexer_no_carrinho(): void
    {
        $this->post('/carrinho', ['product_id' => $this->caderno->id, 'quantity' => 1]);
        $this->post('/comprar-agora', ['product_id' => $this->caneca->id, 'quantity' => 1])
            ->assertRedirect('/checkout?origem=agora');

        $this->get('/checkout?origem=agora')->assertOk()->assertSee('Caneca')->assertDontSee('Caderno');
        $this->post('/checkout', $this->comprador(['origem' => 'agora']))->assertRedirect();

        $order = Order::with('items')->firstOrFail();
        $this->assertSame([$this->caneca->id], $order->items->pluck('product_id')->all());
        $this->assertSame([$this->caderno->id => 1], session('cart'), 'O carrinho continua guardado.');
        $this->assertNull(session('buy_now'));
    }

    public function test_checkout_sem_itens_volta(): void
    {
        $this->get('/checkout')->assertRedirect('/carrinho');
        $this->get('/checkout?origem=agora')->assertRedirect('/');
    }

    public function test_busca_mostra_fotos_dos_produtos(): void
    {
        $this->get('/?q=Can')->assertOk()->assertSee('img/produtos/caneca.jpg')->assertDontSee('Pontilhado');
        $this->getJson('/api/produtos?busca=can')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.nome', 'Caneca')
            ->assertJsonPath('0.imagem_url', asset('img/produtos/caneca.jpg'));
        $this->getJson('/api/produtos?busca=%25')->assertOk()->assertJsonCount(0);
        $this->getJson('/api/produtos?busca=Caderno')->assertJsonPath('0.imagem_url', asset('img/produtos/sem-foto.svg'));
    }

    public function test_situacao_do_pagamento_fica_estruturada_no_banco(): void
    {
        $this->post('/carrinho', ['product_id' => $this->caneca->id, 'quantity' => 1]);
        $this->post('/checkout', $this->comprador());
        $order = Order::firstOrFail();
        $payment = $order->payments()->firstOrFail();

        $this->assertSame(3990, $payment->amount_cents);
        $this->assertSame('PENDING', $payment->provider_status);
        $this->assertNotNull($payment->due_date);

        $this->getJson("/pedido/{$order->public_id}/status")->assertOk()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('status_texto', 'Pendente')
            ->assertJsonPath('pagamento.status_provedor', 'PENDING');

        $this->post("/pagamento/{$payment->external_id}/simular", ['result' => 'approved'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'HTTP 200'));
        $payment->refresh();
        $this->assertSame('RECEIVED', $payment->provider_status);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame('aplicado', DB::table('payment_events')->value('result'));
        $this->get("/pedido/{$order->public_id}")->assertSee('Status no provedor')->assertSee('RECEIVED');
    }

    public function test_tela_de_verificacao_identifica_pix_falso(): void
    {
        $this->post('/carrinho', ['product_id' => $this->caneca->id, 'quantity' => 1]);
        $this->post('/checkout', $this->comprador());
        $payment = Order::firstOrFail()->payments()->firstOrFail();

        $this->get("/pagamento/{$payment->external_id}")->assertOk()
            ->assertSee('Pix falso (simulador)')->assertSee('Simular aprovação');
    }

    public function test_pix_da_api_nao_pode_ser_aprovado_pela_loja(): void
    {
        $this->post('/carrinho', ['product_id' => $this->caneca->id, 'quantity' => 1]);
        $this->post('/checkout', $this->comprador());
        $payment = Order::firstOrFail()->payments()->firstOrFail();
        $payment->update(['provider' => 'asaas', 'pix_payload' => CheckoutScenarios::SAMPLE_BR_CODE]);

        $this->get("/pagamento/{$payment->external_id}")->assertOk()
            ->assertSee('Pix real da API')->assertDontSee('Simular aprovação');
        $this->post("/pagamento/{$payment->external_id}/simular", ['result' => 'approved'])->assertSessionHasErrors('pagamento');
        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_doacoes_e_o_modo_padrao(): void
    {
        $this->assertSame('doacoes', (require config_path('store.php'))['mode']);

        Organization::create(['name' => 'Patas', 'cause' => 'Animais', 'asaas_wallet_id' => 'wallet-1']);
        config(['store.mode' => 'doacoes']);
        $this->get('/')->assertOk()->assertSee('Patas')->assertDontSee('Caneca');
    }

    public function test_modo_doacoes_com_split(): void
    {
        $ong = Organization::create(['name' => 'Patas', 'cause' => 'Animais', 'asaas_wallet_id' => 'wallet-1', 'goal_cents' => 100000]);

        $this->get('/dev/modo/doacoes')->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('Patas')->assertDontSee('Caneca');

        $this->get("/doar/{$ong->id}")->assertOk()->assertSee('Valor da doação');
        $this->post("/doar/{$ong->id}", $this->comprador(['amount' => '25,50']))->assertRedirect();

        $order = Order::with('payments')->firstOrFail();
        $this->assertTrue($order->isDonation());
        $this->assertSame(2550, $order->total_cents);
        $this->assertSame('wallet-1', $order->payments->first()->split_wallet_id);
        $this->get("/pedido/{$order->public_id}")->assertOk()->assertSee('Patas');

        $this->post("/doar/{$ong->id}", $this->comprador(['amount' => '1']))->assertSessionHasErrors('valor');

        $this->getJson('/api/ongs')->assertOk()->assertJsonPath('0.nome', 'Patas');
        $this->postJson('/api/doacoes', ['ong_id' => $ong->id, 'valor_centavos' => 1000, 'doador' => 'Bia', 'email' => 'b@b.test'])
            ->assertCreated()->assertJsonPath('tipo', 'doacao')->assertJsonPath('ong.nome', 'Patas');

        $this->get('/dev/modo/loja');
        $this->get('/')->assertSee('Caneca');
    }

    public function test_paginas_de_desenvolvimento(): void
    {
        $this->get('/dev/testes')->assertOk()->assertSee('Testes do checkout')->assertSee('Webhook perdido');
        $this->postJson('/dev/testes/webhook_duplicado')->assertOk()->assertJsonPath('ok', true);
        $this->postJson('/dev/testes/nao_existe')->assertNotFound();

        $this->get('/dev/logs')->assertOk()->assertSee('storage/logs/laravel.log');
        $this->getJson('/dev/logs/dados')->assertOk()
            ->assertJsonStructure(['ambiente', 'logs', 'webhooks', 'historico', 'pedidos', 'contagem']);
    }

    public function test_ferramentas_de_dev_nao_existem_em_producao(): void
    {
        $this->app['env'] = 'production';
        $this->get('/dev/testes')->assertNotFound();
        $this->get('/dev/logs')->assertNotFound();
        $this->get('/dev/modo/doacoes')->assertNotFound();
    }
}
