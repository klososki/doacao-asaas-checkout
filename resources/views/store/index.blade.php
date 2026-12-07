@extends('layouts.app')
@section('title', 'Produtos')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0">{{ $search === '' ? 'Produtos' : 'Resultados para "'.$search.'"' }}</h1>
    @if($search !== '')<a href="{{ route('store.index') }}">Ver todos</a>@endif
</div>
<div class="row g-3">
@forelse($products as $product)
    <div class="col-sm-6 col-lg-4">
        <div class="card product-card h-100">
            <img class="card-img-top" src="{{ $product->imageUrl() }}" alt="{{ $product->name }}" width="400" height="300" loading="lazy">
            <div class="card-body d-flex flex-column">
                <h2 class="h5">{{ $product->name }}</h2>
                <p class="text-secondary">{{ $product->description }}</p>
                <p class="price mt-auto">{{ \App\Support\Money::brl($product->price_cents) }}</p>
                <form method="POST" action="{{ route('cart.add') }}" class="add-carrinho">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                    <div class="d-flex gap-2 mb-2">
                        <input class="form-control qtd" type="number" name="quantity" min="1" max="20" value="1" aria-label="Quantidade">
                        <button class="btn btn-outline-primary flex-grow-1" type="submit">Adicionar ao carrinho</button>
                    </div>
                    <button class="btn btn-primary w-100" type="submit" formaction="{{ route('cart.buy-now') }}" data-comprar-agora>Comprar agora</button>
                </form>
            </div>
        </div>
    </div>
@empty
    <p>Nenhum produto encontrado.</p>
@endforelse
</div>
@endsection
