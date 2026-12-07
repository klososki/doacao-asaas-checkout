@extends('layouts.app')
@section('title', 'Doações')
@section('content')
<h1 class="h3">Doações</h1>
<p class="text-secondary mb-4">Escolha uma ONG. O valor vai direto para a conta dela no provedor de pagamento.</p>
<div class="row g-3">
@forelse($organizations as $ong)
    @php($raised = $ong->raisedCents())
    <div class="col-md-6 col-lg-4">
        <div class="card product-card h-100">
            <img class="card-img-top" src="{{ $ong->imageUrl() }}" alt="{{ $ong->name }}" width="400" height="300" loading="lazy">
            <div class="card-body d-flex flex-column">
                <h2 class="h5 mb-0">{{ $ong->name }}</h2>
                <p class="small text-secondary">{{ $ong->cause }}</p>
                <p>{{ $ong->description }}</p>
                @if($ong->goal_cents)
                    <div class="mt-auto mb-3 small">
                        <progress class="meta" max="{{ $ong->goal_cents }}" value="{{ min($raised, $ong->goal_cents) }}" aria-label="Meta"></progress>
                        {{ \App\Support\Money::brl($raised) }} de {{ \App\Support\Money::brl($ong->goal_cents) }}
                    </div>
                @endif
                <a class="btn btn-primary @unless($ong->goal_cents) mt-auto @endunless" href="{{ route('donations.show', $ong) }}">Doar</a>
            </div>
        </div>
    </div>
@empty
    <p>Nenhuma ONG cadastrada. Rode <code>php artisan db:seed</code>.</p>
@endforelse
</div>
@endsection
