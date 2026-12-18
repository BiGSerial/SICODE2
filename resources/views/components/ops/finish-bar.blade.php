@props(['steps' => [], 'ready' => 'Tudo pronto: confira e clique em encerrar.'])

{{--
    Rodapé fixo do encerramento (padrão da Pré-análise, docs/PADRAO_TELAS.md §9.1): à esquerda o próximo passo pendente
    (o mesmo do <x-ops.finish-steps>), à direita "Faltam N passos" e os botões (slot). Substitui os quadros "Próximo passo" antigos.
--}}
@php
    $next = collect($steps)->filter()->first(fn ($step) => $step->pending());
@endphp
<div {{ $attributes->class('ops-finish-bar') }}>
    <div class="ops-finish-bar-step">
        <span class="ops-finish-bar-icon"><i class="{{ $next ? 'ri-arrow-right-circle-line' : 'ri-checkbox-circle-line' }}" aria-hidden="true"></i></span>
        <div>
            <div class="ops-finish-bar-eyebrow">{{ $next ? 'Próximo passo' : 'Encerramento' }}</div>
            <div class="ops-finish-bar-text">{{ $next?->label ?? $ready }}</div>
        </div>
    </div>
    <div class="ops-finish-bar-actions">
        <x-ops.finish-pending :steps="$steps" />
        {{ $slot }}
    </div>
</div>
