@props(['ri'])
{{-- A atividade está antecipando a obra por RI (não trava a Ordem): selo que abre o RI. Docs: docs/encerramento/CONTRATO_RI_ENCERRAMENTO.md --}}
@php $done = $ri->effectiveStatus === \App\Enum\InternalReturnStatus::DELIVERED; @endphp
<x-ops.badge sm class="ops-clickable" role="button" :tone="$done ? 'green' : 'blue'" icon="ri-arrow-go-back-line" :label="$ri->destinationName . ($done ? ' entregou: validar' : ' antecipando')"
    :hint="'RI #' . $ri->ref->id . ' · ' . $ri->effectiveStatus->label() . ($ri->executorName ? ' · ' . $ri->executorName : '') . '. Clique para abrir.'" wire:click.prevent="$dispatchTo('internal-returns.show', 'openRi', [{{ $ri->ref->id }}])" />
