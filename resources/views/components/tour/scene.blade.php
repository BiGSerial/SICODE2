@props(['title', 'sub' => null])
{{-- Uma tela da simulação: aparece quando o passo aponta para algo dentro dela. Botão com `data-tour-next` avança o tutorial. --}}
<section class="mp-panel tour-demo-scene" data-tour-scene hidden>
    <div class="mp-panel-head">
        <div>
            <h2 class="mp-panel-title">{{ $title }}</h2>
            @if ($sub)
                <div class="mp-panel-sub">{{ $sub }}</div>
            @endif
        </div>
    </div>
    {{ $slot }}
</section>
