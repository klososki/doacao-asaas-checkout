<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\Product;
use App\Services\OrderService;
use App\Support\StoreMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class StoreController extends Controller
{
    public function index(Request $request)
    {
        if (StoreMode::isDonations()) {
            return view('donations.index', [
                'organizations' => Organization::where('active', true)->orderBy('name')->get(),
            ]);
        }

        $search = trim((string) $request->query('q', ''));
        $products = self::search($search)->orderBy('name')->get();

        return view('store.index', compact('products', 'search'));
    }

    public static function search(string $term): Builder
    {
        $query = Product::where('active', true);
        if ($term !== '') {
            $like = '%'.addcslashes(mb_substr($term, 0, 60), '%_\\').'%';
            $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('description', 'like', $like));
        }

        return $query;
    }

    public function add(Request $request)
    {
        [$product, $quantity] = $this->validatedItem($request);
        $cart = session('cart', []);
        $cart[$product->id] = min(OrderService::MAX_QUANTITY, ($cart[$product->id] ?? 0) + $quantity);
        session(['cart' => $cart]);

        $message = "{$product->name} adicionado ao carrinho.";
        if ($request->expectsJson()) {
            return response()->json(['mensagem' => $message, 'itens_no_carrinho' => array_sum($cart)]);
        }

        return back()->with('success', $message);
    }

    public function buyNow(Request $request)
    {
        [$product, $quantity] = $this->validatedItem($request);
        session(['buy_now' => [$product->id => $quantity]]);

        return redirect()->route('checkout.create', ['origem' => 'agora']);
    }

    public function update(Request $request, int $product)
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:'.OrderService::MAX_QUANTITY],
        ]);

        $cart = session('cart', []);
        if (isset($cart[$product])) {
            if ((int) $data['quantity'] === 0) {
                unset($cart[$product]);
            } else {
                $cart[$product] = (int) $data['quantity'];
            }
            session(['cart' => $cart]);
        }

        return redirect()->route('cart.show');
    }

    public function cart()
    {
        $cart = session('cart', []);
        $products = Product::whereIn('id', array_keys($cart))->where('active', true)->get();
        $total = $products->sum(fn ($p) => $p->price_cents * ($cart[$p->id] ?? 0));

        return view('store.cart', compact('products', 'cart', 'total'));
    }

    public function switchMode(string $mode)
    {
        abort_if(app()->isProduction(), 404);
        abort_unless(in_array($mode, [StoreMode::STORE, StoreMode::DONATIONS], true), 404);
        session(['store_mode' => $mode]);

        return redirect()->route('store.index')
            ->with('success', $mode === StoreMode::DONATIONS ? 'Modo doações ativado.' : 'Modo loja ativado.');
    }

    private function validatedItem(Request $request): array
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.OrderService::MAX_QUANTITY],
        ]);

        return [Product::where('active', true)->findOrFail($data['product_id']), (int) $data['quantity']];
    }
}
