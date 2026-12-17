@props([
    'sub'   => null,
    'title' => null,
    'muted' => false,
])

{{-- Célula de texto da lista (docs/PADRAO_LISTAS_OPERACIONAIS.md, "Gramática da linha"): no máximo duas linhas, a principal e a de apoio,
     cada uma numa linha só e cortada com reticências (o texto inteiro no `title`). Nunca vaza para a coluna ao lado em nenhuma largura
     ou zoom. `sub` aceita texto ou o slot nomeado (ex.: <x-ops.state>). `muted`: valor ausente/neutro ("Não atribuído"). --}}
<div {{ $attributes->class(['ops-cell']) }}>
    <span @class(['ops-cell-main', 'is-muted' => $muted]) @if ($title) title="{{ $title }}" @endif>{{ $slot->isEmpty() ? '—' : $slot }}</span>
    @if ($sub instanceof \Illuminate\View\ComponentSlot ? $sub->isNotEmpty() : filled($sub))
        <span class="ops-cell-sub" @if (! $sub instanceof \Illuminate\View\ComponentSlot) title="{{ $sub }}" @endif>{{ $sub }}</span>
    @endif
</div>
