@extends('layouts.app')
@section('title', 'Testes')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Testes do checkout</h1>
        <p class="text-secondary small mb-0">Mesmos cenários do <code>tests/Feature/CheckoutFlowTest.php</code>. Provedor: {{ $driver }}.</p>
    </div>
    <div class="d-flex align-items-center gap-3">
        <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" id="manter-dados">
            <label class="form-check-label small" for="manter-dados">Manter dados no banco</label>
        </div>
        <button class="btn btn-primary" id="rodar-todos" type="button">Rodar todos</button>
    </div>
</div>

<p class="small mb-3" id="resumo" aria-live="polite">0 de {{ $scenarios->flatten(1)->count() }} executados</p>

@foreach($scenarios as $group => $items)
    <h2 class="h6 mt-4">{{ $group }}</h2>
    <div class="list-group">
        @foreach($items as $key => $scenario)
            <div class="list-group-item cenario" data-url="{{ route('dev.tests.run', $key) }}" data-estado="">
                <div class="d-flex align-items-center gap-2">
                    <span class="flex-grow-1">{{ $scenario['titulo'] }}</span>
                    <span class="badge text-bg-light estado">-</span>
                    <button class="btn btn-sm btn-outline-secondary rodar" type="button">Rodar</button>
                </div>
                <ol class="passos small mb-0 mt-2" hidden></ol>
            </div>
        @endforeach
    </div>
@endforeach
@endsection
