<!doctype html>
@php($doacoes = \App\Support\StoreMode::isDonations())
@php($qtdCarrinho = array_sum(session('cart', [])))
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Doações Demo') - Doações Demo</title>
    <link rel="icon" href="{{ asset('img/favicon.svg') }}" type="image/svg+xml">
    <link href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="{{ route('store.index') }}">Doações Demo</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menu" aria-controls="menu" aria-expanded="false" aria-label="Abrir menu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="menu">
            @unless($doacoes)
                <form class="busca mx-lg-3 my-2 my-lg-0" role="search" action="{{ route('store.index') }}" method="GET" data-url="{{ url('/api/produtos') }}">
                    <input class="form-control form-control-sm" name="q" type="search" placeholder="Buscar produto" value="{{ request('q') }}" autocomplete="off" maxlength="60" aria-label="Buscar produto">
                    <div class="busca-resultados list-group" hidden></div>
                </form>
            @endunless
            <div class="d-flex align-items-center gap-2 ms-auto">
                @if(config('payments.driver') === 'simulated')
                    <span class="badge text-bg-warning">Modo simulado</span>
                @endif
                @unless(app()->isProduction())
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary text-light dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Ferramentas</button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="{{ route('dev.tests') }}" target="_blank" rel="noopener">Testes (nova aba)</a></li>
                            <li><a class="dropdown-item" href="{{ route('dev.logs') }}" target="_blank" rel="noopener">Logs (nova aba)</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item @unless($doacoes) active @endunless" href="{{ route('dev.mode', 'loja') }}">Modo loja</a></li>
                            <li><a class="dropdown-item @if($doacoes) active @endif" href="{{ route('dev.mode', 'doacoes') }}">Modo doações</a></li>
                        </ul>
                    </div>
                @endunless
                @unless($doacoes)
                    <a class="btn btn-outline-light btn-sm" href="{{ route('cart.show') }}">
                        Carrinho <span class="badge text-bg-light" id="qtd-carrinho" @if($qtdCarrinho === 0) hidden @endif>{{ $qtdCarrinho }}</span>
                    </a>
                @endunless
            </div>
        </div>
    </div>
</nav>
<main class="container py-4">
    @if(session('success')) <div class="alert alert-success" role="status">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    @yield('content')
</main>
<footer class="border-top py-3 mt-4">
    <div class="container small text-secondary">Doações Demo - Trabalho de faculdade</div>
</footer>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('js/app.js') }}"></script>
</body>
</html>
