@extends('layouts.app')
@section('title', 'Carrinho')
@section('content')
<h1 class="h3 mb-4">Seu carrinho</h1>
@if($products->isEmpty())
    <p>Seu carrinho está vazio. O capitalismo não vai se movimentar sozinho.</p>
    <a class="btn btn-primary" href="{{ route('store.index') }}">Ver produtos</a>
@else
    <div class="table-responsive">
    <table class="table align-middle bg-white">
        <thead><tr><th>Produto</th><th>Qtd.</th><th class="text-end">Subtotal</th></tr></thead>
        <tbody>
        @foreach($products as $product)
            <tr>
                <td>
                    <div class="d-flex align-items-center gap-3">
                        <img class="thumb" src="{{ $product->imageUrl() }}" alt="" width="64" height="48">
                        <div>{{ $product->name }}<div class="small text-secondary">{{ \App\Support\Money::brl($product->price_cents) }} cada</div></div>
                    </div>
                </td>
                <td>
                    <form method="POST" action="{{ route('cart.update', $product->id) }}" class="d-flex gap-1 cart-qty">
                        @csrf
                        @method('PATCH')
                        <input class="form-control form-control-sm" type="number" name="quantity" min="0" max="20" value="{{ $cart[$product->id] }}" aria-label="Quantidade de {{ $product->name }}">
                        <button class="btn btn-sm btn-outline-primary">Atualizar</button>
                        <button class="btn btn-sm btn-outline-danger" name="quantity" value="0">Remover</button>
                    </form>
                </td>
                <td class="text-end">{{ \App\Support\Money::brl($product->price_cents * $cart[$product->id]) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div class="d-flex justify-content-between align-items-center">
        <a href="{{ route('store.index') }}">Continuar comprando</a>
        <div class="text-end">
            <h2 class="h5">Total: {{ \App\Support\Money::brl($total) }}</h2>
            <a class="btn btn-success" href="{{ route('checkout.create') }}">Finalizar compra</a>
        </div>
    </div>
@endif
@endsection
