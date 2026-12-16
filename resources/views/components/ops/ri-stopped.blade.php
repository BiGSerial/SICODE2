@props(['ri', 'open' => true])

{{-- Linha de RI na tela "Meus RIs" da atividade: há quanto tempo o RI está parado na etapa (vermelho = prazo estourado) e o
     selo que abre o modal do RI (pedido, conversa, histórico) na própria tela. `:open="false"` quando a nota já é o selo RI que
     abre o modal (uma chamada só por linha). Dados do InternalReturnView (módulo de RI). Usar dentro de componente Livewire. --}}
@php
    $since = $ri->stageEnteredAt;
    $late  = $ri->breached || ($ri->dueAt && $ri->dueAt->isPast());
@endphp
<span class="d-inline-flex flex-wrap justify-content-center gap-1">
    @if ($since)
        <x-ops.badge sm :tone="$late ? 'red' : 'amber'" icon="ri-time-line" :label="'Parado há ' . $since->diffForHumans(null, \Carbon\CarbonInterface::DIFF_ABSOLUTE, true)"
            :hint="'Nesta etapa desde ' . $since->format('d/m/Y H:i') . ($ri->dueAt ? ' · prazo ' . $ri->dueAt->format('d/m/Y') : '')" />
    @endif
    @if ($open)
        <x-ops.badge sm tone="blue" icon="ri-arrow-go-back-line" class="ops-clickable" :label="'RI #' . $ri->ref->id" :hint="'Abrir o RI #' . $ri->ref->id . ': pedido, conversa e histórico'"
            wire:click.prevent="$dispatchTo('internal-returns.show', 'openRi', [{{ $ri->ref->id }}])" />
    @endif
</span>
