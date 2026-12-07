@if($pix)
    @php($cor = ['simulado' => 'warning', 'api' => 'success', 'invalido' => 'danger'][$pix['origem']])
    @php($nome = ['simulado' => 'Pix falso (simulador)', 'api' => 'Pix real da API', 'invalido' => 'Pix inválido'][$pix['origem']])
    <div class="alert alert-{{ $cor }} text-start small py-2">
        <strong>{{ $nome }}.</strong> {{ $pix['resumo'] }}
        @if($full ?? false)
            <ul class="mb-0 mt-1">
                @foreach($pix['detalhes'] as $k => $v)<li>{{ $k }}: {{ $v }}</li>@endforeach
            </ul>
        @endif
    </div>
@endif
