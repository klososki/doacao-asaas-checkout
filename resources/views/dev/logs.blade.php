@extends('layouts.app')
@section('title', 'Logs')
@section('content')
<div id="painel-logs" data-url="{{ route('dev.logs.data') }}">
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Logs</h1>
    <div class="d-flex align-items-center gap-3 small">
        <span class="text-secondary" id="atualizado">carregando...</span>
        <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" id="auto" checked>
            <label class="form-check-label" for="auto">Atualizar sozinho</label>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-4">
        <h2 class="h6">Ambiente</h2>
        <table class="table table-sm small bg-white"><tbody id="ambiente"></tbody></table>
    </div>
    <div class="col-lg-8">
        <h2 class="h6">Últimos pedidos <span class="text-secondary fw-normal" id="contagem"></span></h2>
        <div class="table-responsive"><table class="table table-sm small bg-white">
            <thead><tr><th>Pedido</th><th>Tipo</th><th>Total</th><th>Status</th><th>Provedor</th><th>Criado</th></tr></thead>
            <tbody id="pedidos"></tbody>
        </table></div>
    </div>
    <div class="col-lg-6">
        <h2 class="h6">Webhooks recebidos</h2>
        <div class="table-responsive"><table class="table table-sm small bg-white">
            <thead><tr><th>Hora</th><th>Evento</th><th>Cobrança</th><th>Resultado</th></tr></thead>
            <tbody id="webhooks"></tbody>
        </table></div>
    </div>
    <div class="col-lg-6">
        <h2 class="h6">Mudanças de status</h2>
        <div class="table-responsive"><table class="table table-sm small bg-white">
            <thead><tr><th>Hora</th><th>Pedido</th><th>Mudança</th><th>Origem</th></tr></thead>
            <tbody id="historico"></tbody>
        </table></div>
    </div>
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="h6 mb-0">storage/logs/laravel.log</h2>
            <select class="form-select form-select-sm w-auto" id="nivel" aria-label="Nível">
                <option value="">Todos</option>
                <option value="info">Info</option>
                <option value="warning">Avisos</option>
                <option value="error">Erros</option>
            </select>
        </div>
        <pre class="log" id="linhas"></pre>
    </div>
</div>
</div>
@endsection
