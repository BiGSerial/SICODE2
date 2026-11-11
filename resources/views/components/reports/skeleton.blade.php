@props([
    // fields = grade de cartões da ficha; rows = linhas de tabela.
    'variant' => 'rows',
    'count'   => 6,
    'title'   => true,
])

{{-- Esqueleto de um painel da ficha da Nota. Use com `wire:loading.delay wire:target="acao"`: aparece só no bloco que está carregando. --}}
<section {{ $attributes->class(['mp-panel']) }} aria-hidden="true">
    @if ($title)
        <div class="mp-panel-head"><span class="rs-skel is-title"></span></div>
    @endif
    <div class="mp-panel-body">
        @if ($variant === 'fields')
            <div class="rs-fields">
                @for ($i = 0; $i < $count; $i++)
                    <span class="rs-skel is-field"></span>
                @endfor
            </div>
        @else
            <div class="d-grid gap-2">
                @for ($i = 0; $i < $count; $i++)
                    <span class="rs-skel is-row"></span>
                @endfor
            </div>
        @endif
    </div>
</section>
