@extends('layouts.app')
@section('title', $simulated ? 'Pagamento de teste' : 'Verificar pagamento')
@section('content')
@php($S = \App\Services\Payments\PaymentStatus::class)
<div class="row justify-content-center">
<div class="col-lg-7">
    <div class="card">
        <div class="card-body p-4">
            @if($simulated)
                <span class="badge text-bg-warning mb-3">AMBIENTE SIMULADO</span>
                <h1 class="h3">Pagamento de teste</h1>
            @else
                <span class="badge text-bg-success mb-3">{{ strtoupper($payment->provider) }}</span>
                <h1 class="h3">Verificar pagamento</h1>
            @endif
            <p class="text-break">Pedido: {{ $payment->order->public_id }}</p>
            <p class="display-6">{{ \App\Support\Money::brl($payment->order->total_cents) }}</p>
            <p>Método: {{ $payment->methodLabel() }}<br>No provedor:
                @if($providerStatus)<strong>{{ $S::label($providerStatus) }}</strong>@else<span class="text-danger">{{ $providerError ?? 'indisponível' }}</span>@endif
            </p>

            @if($pix)
                @include('partials.pix-origin', ['pix' => $pix, 'full' => true])
            @endif

            @if($simulated)
                <p class="text-secondary">Nenhuma transação real será realizada. Escolha um resultado para testar o fluxo.</p>
                <form method="POST" action="{{ route('payments.simulate', $payment) }}">
                    @csrf
                    <fieldset class="mb-3">
                        <legend class="form-label fs-6">Entrega do webhook</legend>
                        <div class="form-check"><input class="form-check-input" type="radio" name="delivery" id="d-normal" value="normal" checked><label class="form-check-label" for="d-normal">Normal (uma entrega)</label></div>
                        <div class="form-check"><input class="form-check-input" type="radio" name="delivery" id="d-dup" value="duplicated"><label class="form-check-label" for="d-dup">Duplicada (mesmo evento duas vezes)</label></div>
                        <div class="form-check"><input class="form-check-input" type="radio" name="delivery" id="d-lost" value="lost"><label class="form-check-label" for="d-lost">Perdida (o sistema descobre por consulta)</label></div>
                    </fieldset>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-success" name="result" value="approved">Simular aprovação</button>
                        <button class="btn btn-outline-danger" name="result" value="rejected">Simular recusa</button>
                        <button class="btn btn-outline-secondary" name="result" value="expired">Expirar</button>
                        <button class="btn btn-outline-secondary" name="result" value="cancelled">Cancelar</button>
                    </div>
                </form>
            @else
                <p class="text-secondary">Esse Pix foi gerado pela API do provedor, então o sistema não pode aprovar por aqui. Depois do pagamento, o status muda pelo webhook ou pela consulta automática.</p>
                @if($payment->checkout_url)<a class="btn btn-primary" href="{{ $payment->checkout_url }}" target="_blank" rel="noopener noreferrer">Abrir fatura</a>@endif
            @endif
        </div>
    </div>
    <a class="btn btn-link mt-2" href="{{ route('orders.show', $payment->order->public_id) }}">Voltar ao pedido</a>
</div>
</div>
@endsection
