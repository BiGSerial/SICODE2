@props(['steps' => []])

{{-- Rodapé do encerramento: "Faltam N passos" ao lado do botão, levando ao passo a passo (<x-ops.finish-steps>). --}}
@php($pending = count(array_filter($steps, fn ($step) => $step->pending())))
@if ($pending)
    <a href="#para-encerrar" class="ops-finish-pending" data-tour="encerrar.botoes"><i class="ri-error-warning-line" aria-hidden="true"></i> Falta{{ $pending > 1 ? 'm' : '' }} {{ $pending }} passo{{ $pending > 1 ? 's' : '' }} para encerrar</a>
@else
    <span class="ops-finish-pending is-ready" data-tour="encerrar.botoes"><i class="ri-checkbox-circle-line" aria-hidden="true"></i> Tudo pronto para encerrar</span>
@endif
