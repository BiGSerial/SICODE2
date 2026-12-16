@props(['service', 'id', 'ids' => [], 'can' => true, 'isRi' => false])
{{-- Ações da linha numa lista de atividade que pode pedir RI (docs/ri/PLANO_RI.md). Com RI aberto, a atividade está pausada por ele: no
     lugar das ações (slot) fica só o RI. Sem RI, entra "Abrir RI" depois das ações, se o configurador ligou a atividade e `can`.
     `ids` = produções da página (uma consulta só); `isRi` = a linha já é um RI (não pede outro). --}}
@php
    $ri       = app(\App\Services\Production\ActivityInternalReturns::class);
    $active   = $isRi ? null : $ri->activeFor($service->folder, (int) $id, $ids);
    $canOpen  = !$isRi && !$active && $can && $ri->targets($service->folder)->isNotEmpty();
    $answered = $active?->effectiveStatus === \App\Enum\InternalReturnStatus::DELIVERED;
@endphp
@if ($active)
    <x-ops.act primary :class="$answered ? 'btn-success' : 'btn-outline-primary'" icon="ri-arrow-go-back-line" :label="$answered ? 'Validar RI' : 'Aguardando RI'"
        wire:click.prevent="$dispatchTo('internal-returns.show', 'openRi', [{{ $active->ref->id }}])" />
@else
    {{ $slot }}
    @if ($canOpen)
        <x-ops.act class="btn-outline-warning" icon="ri-arrow-go-back-line" label="Abrir RI" data-tour="ri.abrir" wire:click.prevent="$dispatchTo('internal-returns.request', 'openRequestRi', [{{ $id }}])" />
    @endif
@endif
