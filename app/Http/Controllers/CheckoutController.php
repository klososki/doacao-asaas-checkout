<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Rules\Cpf;
use App\Services\OrderService;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PaymentStatus;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    private const SOURCES = ['carrinho' => 'cart', 'agora' => 'buy_now'];

    public function create(Request $request, OrderService $orders)
    {
        $source = $this->source($request->query('origem'));
        $items = session(self::SOURCES[$source], []);
        if ($items === []) {
            return redirect()->route($source === 'agora' ? 'store.index' : 'cart.show')
                ->withErrors(['itens' => 'Não há itens para finalizar.']);
        }

        try {
            $quote = $orders->quote($items);
        } catch (ValidationException $e) {
            session()->forget(self::SOURCES[$source]);

            return redirect()->route('store.index')->withErrors($e->errors());
        }

        return view('checkout.create', compact('quote', 'source'));
    }

    public function store(Request $request, OrderService $orders, PaymentService $payments)
    {
        $data = $request->validate([
            'buyer_name' => ['required', 'string', 'min:3', 'max:120'],
            'buyer_email' => ['required', 'email', 'max:160'],
            'method' => ['required', 'in:pix,card'],
            'cpf' => ['required', new Cpf],
            'origem' => ['nullable', 'in:carrinho,agora'],
        ]);
        $source = $this->source($data['origem'] ?? null);
        $sessionKey = self::SOURCES[$source];

        $cart = session($sessionKey, []);
        if ($cart === []) {
            return redirect()->route($source === 'agora' ? 'store.index' : 'cart.show')
                ->withErrors(['itens' => 'Não há itens para finalizar.']);
        }

        ksort($cart);
        $fingerprint = hash('sha256', json_encode([$source, $cart, $data['buyer_name'], $data['buyer_email']]));
        $pending = session('pending_checkout');
        $order = ($pending['fingerprint'] ?? null) === $fingerprint
            ? Order::where('public_id', $pending['order'])->where('status', 'pending')->first()
            : null;
        $order ??= $orders->create($data, $cart);
        session(['pending_checkout' => ['fingerprint' => $fingerprint, 'order' => $order->public_id]]);

        try {
            $payments->startCheckout($order, $data['method'], Cpf::digits($data['cpf']));
        } catch (PaymentGatewayException $e) {
            if ($e->httpStatus === 409) {
                return redirect()->route('orders.show', $order->public_id);
            }

            return back()->withInput($request->except('cpf'))->withErrors(['pagamento' => $e->getMessage()]);
        }

        session()->forget([$sessionKey, 'pending_checkout']);

        return redirect()->route('orders.show', $order->public_id);
    }

    public function show(Order $order, PaymentService $payments)
    {
        $sync = $payments->sync($order);
        $order->refresh()->load(['items.product', 'payments', 'statusHistories', 'organization']);
        $payment = $order->payments->last();
        $warning = $sync['warning'];

        return view('orders.show', compact('order', 'payment', 'warning'));
    }

    public function status(Order $order, PaymentService $payments)
    {
        $sync = $payments->sync($order);
        $order = $order->fresh(['payments']);
        $payment = $order->payments->last();

        return response()->json([
            'status' => $order->status,
            'status_texto' => PaymentStatus::label($order->status),
            'pagamento' => $payment ? [
                'status' => $payment->status,
                'status_provedor' => $payment->provider_status,
                'detalhe' => $payment->status_detail,
                'pago_em' => $payment->paid_at?->toIso8601String(),
            ] : null,
            'aviso' => $sync['warning'],
        ]);
    }

    private function source(?string $value): string
    {
        return $value === 'agora' ? 'agora' : 'carrinho';
    }
}
