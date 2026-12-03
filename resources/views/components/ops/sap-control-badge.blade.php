@props([
    'sap' => null,
])

{{-- Controles: selo da finalizada que aguarda o SAP (`ControlSapWaiting::badge()`): "Aguardando SAP" (verde, até 24 h) ou "SAP pendente"
     (vermelho). A linha leva a mesma cor (`ops-row-done` / `ops-row-late`). Sem `sap`, nada. --}}
@if ($sap)
    <x-ops.badge sm :tone="$sap['state'] === \App\Support\Ops\RowState::LATE ? 'red' : 'green'" icon="ri-time-line" :label="$sap['label']" :hint="$sap['hint']" {{ $attributes }} />
@endif
