<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\StoreController;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Rules\Cpf;
use App\Services\OrderService;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderApiController extends Controller
{
    public function products(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('busca', ''));

        return response()->json(
            StoreController::search($search)->orderBy('id')->limit(50)->get()->map(fn (Product $p) => [
                'id' => $p->id,
                'nome' => $p->name,
                'descricao' => $p->description,
                'preco_centavos' => $p->price_cents,
                'imagem_url' => $p->imageUrl(),
            ])
        );
    }

    public function organizations(): JsonResponse
    {
        return response()->json(
            Organization::where('active', true)->orderBy('name')->get()->map(fn (Organization $o) => [
                'id' => $o->id,
                'nome' => $o->name,
                'causa' => $o->cause,
                'descricao' => $o->description,
                'imagem_url' => $o->imageUrl(),
                'arrecadado_centavos' => $o->raisedCents(),
                'meta_centavos' => $o->goal_cents,
            ])
        );
    }

    public function donate(Request $request, OrderService $orders): JsonResponse
    {
        $data = $request->validate([
            'ong_id' => ['required', 'integer'],
            'valor_centavos' => ['required', 'integer', 'min:1'],
            'doador' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
        ]);
        $organization = Organization::findOrFail($data['ong_id']);
        $order = $orders->createDonation(
            ['buyer_name' => $data['doador'], 'buyer_email' => $data['email']],
            $organization,
            $data['valor_centavos'],
        );

        return response()->json($order->toPublicArray(), 201);
    }

    public function quote(Request $request, OrderService $orders): JsonResponse
    {
        return response()->json($orders->quote($this->cart($request)));
    }

    public function store(Request $request, OrderService $orders): JsonResponse
    {
        $buyer = $request->validate([
            'comprador' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
        ]);
        $order = $orders->create(
            ['buyer_name' => $buyer['comprador'], 'buyer_email' => $buyer['email']],
            $this->cart($request),
        );

        return response()->json($order->toPublicArray(), 201);
    }

    public function show(Order $order): JsonResponse
    {
        return response()->json($order->toPublicArray());
    }

    public function checkout(Request $request, Order $order, PaymentService $payments): JsonResponse
    {
        $data = $request->validate([
            'metodo' => ['required', 'in:pix,card'],
            'cpf' => ['required', new Cpf],
        ]);
        $payments->startCheckout($order, $data['metodo'], Cpf::digits($data['cpf']));

        return response()->json($order->fresh()->toPublicArray(), 201);
    }

    public function sync(Order $order, PaymentService $payments): JsonResponse
    {
        $sync = $payments->sync($order);

        return response()->json($order->fresh()->toPublicArray() + ['sincronizado' => $sync['synced'], 'aviso' => $sync['warning']]);
    }

    private function cart(Request $request): array
    {
        $data = $request->validate([
            'itens' => ['required', 'array', 'min:1', 'max:50'],
            'itens.*.produto_id' => ['required', 'integer', 'min:1'],
            'itens.*.quantidade' => ['required', 'integer', 'min:1', 'max:'.OrderService::MAX_QUANTITY],
        ]);

        $cart = [];
        foreach ($data['itens'] as $item) {
            $cart[(int) $item['produto_id']] = ($cart[(int) $item['produto_id']] ?? 0) + (int) $item['quantidade'];
        }

        return $cart;
    }
}
