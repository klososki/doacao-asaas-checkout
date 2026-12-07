@extends('layouts.app')
@section('title', $order->isDonation() ? 'Doação' : 'Pedido')
@section('content')
@php($S = \App\Services\Payments\PaymentStatus::class)
@php($pendente = $order->status === 'pending')
@php($fmt = fn ($d) => $d?->timezone('America/Sao_Paulo')->format('d/m/Y H:i:s'))
<div class="row justify-content-center">
<div class="col-lg-8" id="order-status" data-status="{{ $order->status }}" @if($pendente && $payment) data-status-url="{{ route('orders.status', $order->public_id) }}" @endif>
<h1 class="h4 text-break">{{ $order->isDonation() ? 'Doação' : 'Pedido' }} {{ $order->public_id }}</h1>
@if($order->isDonation())<p class="mb-1">Doação para <strong>{{ $order->organization?->name }}</strong></p>@endif
<p>Status: <span class="badge text-bg-{{ $S::badge($order->status) }}">{{ strtoupper($S::label($order->status)) }}</span></p>
<p>{{ $order->isDonation() ? 'Doador' : 'Comprador' }}: {{ $order->buyer_name }}</p>
<div id="status-warning" class="alert alert-warning" role="status" @unless($warning) hidden @endunless>{{ $warning }}</div>

@if($pendente && $payment)
    <div class="card mb-3"><div class="card-body text-center">
        @if($payment->pix_payload)
            <h2 class="h5">Pague com Pix</h2>
            @include('partials.pix-origin', ['pix' => $payment->pixInspection()])
            @if($payment->pix_qr_image)<img class="pix-qr mb-3" src="{{ $payment->pix_qr_image }}" alt="QR Code Pix" width="220" height="220">@endif
            <label class="form-label d-block text-start" for="pix-code">Pix copia e cola</label>
            <textarea class="form-control mb-2" id="pix-code" rows="3" readonly>{{ $payment->pix_payload }}</textarea>
            <button class="btn btn-outline-primary btn-sm mb-3" type="button" id="copy-pix">Copiar código</button>
        @endif
        @if($payment->checkout_url)
            <a class="btn btn-primary d-block" href="{{ $payment->checkout_url }}" @unless($payment->isSimulated()) target="_blank" rel="noopener noreferrer" @endunless>
                {{ $payment->isSimulated() ? 'Continuar para pagamento de teste' : 'Abrir página de pagamento' }}
            </a>
        @endif
        <p class="small text-secondary mt-2 mb-0">Esta tela é atualizada quando o provedor confirmar.</p>
    </div></div>
@endif

@if($payment)
    <h2 class="h5 mt-4">Pagamento</h2>
    <table class="table table-sm bg-white">
        <tbody>
            <tr><th class="w-40">Provedor</th><td>{{ $payment->isSimulated() ? 'Simulador' : ucfirst($payment->provider) }}</td></tr>
            <tr><th>Forma</th><td>{{ $payment->methodLabel() }}</td></tr>
            <tr><th>Valor cobrado</th><td>{{ $payment->amount_cents !== null ? \App\Support\Money::brl($payment->amount_cents) : '-' }}</td></tr>
            <tr><th>Status</th><td><span class="badge text-bg-{{ $S::badge($payment->status) }}">{{ $S::label($payment->status) }}</span></td></tr>
            <tr><th>Status no provedor</th><td>{{ $payment->provider_status ?? '-' }}</td></tr>
            <tr><th>Detalhe</th><td>{{ $payment->status_detail ?? '-' }}</td></tr>
            <tr><th>Vencimento</th><td>{{ $payment->due_date?->format('d/m/Y') ?? '-' }}</td></tr>
            <tr><th>Pago em</th><td>{{ $fmt($payment->paid_at) ?? '-' }}</td></tr>
            <tr><th>ID no provedor</th><td class="text-break">{{ $payment->external_id ?? '-' }}</td></tr>
            @if($payment->split_wallet_id)<tr><th>Repasse (split)</th><td class="text-break">{{ $payment->split_wallet_id }}</td></tr>@endif
        </tbody>
    </table>
    @if($payment->external_id)<p><a href="{{ route('payments.show', $payment) }}">Verificar pagamento</a></p>@endif
@endif

<h2 class="h5 mt-4">{{ $order->isDonation() ? 'Doação' : 'Itens' }}</h2>
<ul class="list-group mb-3">
@if($order->isDonation())
    <li class="list-group-item d-flex justify-content-between gap-3">
        <span>{{ $order->organization?->name }} ({{ $order->organization?->cause }})</span>
        <strong>{{ \App\Support\Money::brl($order->total_cents) }}</strong>
    </li>
@else
    @foreach($order->items as $item)
    <li class="list-group-item d-flex align-items-center gap-3">
        <img class="thumb" src="{{ $item->product->imageUrl() }}" alt="" width="64" height="48">
        <span class="flex-grow-1">{{ $item->quantity }}x {{ $item->product->name }}</span>
        <strong>{{ \App\Support\Money::brl($item->unit_price_cents * $item->quantity) }}</strong>
    </li>
    @endforeach
@endif
</ul>
<h2 class="h5">Total: {{ \App\Support\Money::brl($order->total_cents) }}</h2>

<h2 class="h6 mt-4">Histórico</h2>
<ol class="small text-secondary">
@foreach($order->statusHistories as $history)
    <li>{{ $fmt($history->created_at) }}:
        @if($history->from_status){{ $S::label($history->from_status) }} para @endif{{ $S::label($history->to_status) }} ({{ $S::source($history->source) }})</li>
@endforeach
</ol>
<a class="btn btn-outline-secondary mt-2" href="{{ route('store.index') }}">Voltar</a>
</div>
</div>
@endsection
