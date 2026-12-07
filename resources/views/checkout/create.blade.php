@extends('layouts.app')
@section('title', 'Finalizar compra')
@section('content')
<h1 class="h3 mb-4">Finalizar compra</h1>
<div class="row g-4">
    <div class="col-md-7">
        <form method="POST" action="{{ route('checkout.store') }}" class="checkout-form">
            @csrf
            <input type="hidden" name="origem" value="{{ $source }}">
            <h2 class="h5">Dados do comprador</h2>
            @include('partials.payment-fields')
            <button type="submit" class="btn btn-success w-100">Criar pedido e iniciar pagamento</button>
            <p class="small text-secondary mt-2 mb-0">Os dados do cartão são digitados somente no ambiente do provedor.</p>
        </form>
    </div>
    <div class="col-md-5">
        <h2 class="h5">Resumo</h2>
        @if($source === 'agora')<p class="small text-secondary">Compra direta. Os itens do carrinho continuam guardados.</p>@endif
        @php($fotos = \App\Models\Product::whereIn('id', array_column($quote['itens'], 'produto_id'))->get()->keyBy('id'))
        <ul class="list-group mb-3">
        @foreach($quote['itens'] as $item)
            <li class="list-group-item d-flex align-items-center gap-3">
                <img class="thumb" src="{{ $fotos[$item['produto_id']]->imageUrl() }}" alt="" width="64" height="48">
                <div class="flex-grow-1">{{ $item['nome'] }}<div class="small text-secondary">{{ $item['quantidade'] }}x {{ \App\Support\Money::brl($item['preco_unitario_centavos']) }}</div></div>
                <strong>{{ \App\Support\Money::brl($item['subtotal_centavos']) }}</strong>
            </li>
        @endforeach
        </ul>
        <h3 class="h5 text-end">Total: {{ \App\Support\Money::brl($quote['total_centavos']) }}</h3>
    </div>
</div>
@endsection
