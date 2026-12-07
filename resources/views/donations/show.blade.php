@extends('layouts.app')
@section('title', 'Doar para '.$organization->name)
@section('content')
<div class="row g-4">
    <div class="col-md-5">
        <div class="card">
            <img class="card-img-top" src="{{ $organization->imageUrl() }}" alt="{{ $organization->name }}" width="400" height="300">
            <div class="card-body">
                <h1 class="h4 mb-0">{{ $organization->name }}</h1>
                <p class="small text-secondary">{{ $organization->cause }}</p>
                <p>{{ $organization->description }}</p>
                @if($organization->goal_cents)
                    <progress class="meta" max="{{ $organization->goal_cents }}" value="{{ min($raised, $organization->goal_cents) }}" aria-label="Meta"></progress>
                    <div class="small">{{ \App\Support\Money::brl($raised) }} de {{ \App\Support\Money::brl($organization->goal_cents) }}</div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <form method="POST" action="{{ route('donations.store', $organization) }}" class="checkout-form">
            @csrf
            <h2 class="h5">Valor da doação</h2>
            <div class="d-flex flex-wrap gap-2 mb-2">
                @foreach($presets as $cents)
                    <button type="button" class="btn btn-sm btn-outline-primary" data-valor="{{ number_format($cents / 100, 2, ',', '') }}">{{ \App\Support\Money::brl($cents) }}</button>
                @endforeach
            </div>
            <div class="mb-4">
                <label class="form-label" for="amount">Valor (R$)</label>
                <input class="form-control" id="amount" name="amount" inputmode="decimal" value="{{ old('amount', '25,00') }}" required>
            </div>
            <h2 class="h5">Seus dados</h2>
            @include('partials.payment-fields')
            <button type="submit" class="btn btn-success w-100">Doar</button>
            @if($organization->asaas_wallet_id)
                <p class="small text-secondary mt-2 mb-0">Repasse para a carteira {{ $organization->asaas_wallet_id }}.</p>
            @endif
        </form>
    </div>
</div>
@endsection
