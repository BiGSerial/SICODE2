@props([
    'hidden' => false,
    'counts' => ['total' => 0, 'late' => 0],
])

{{-- Accompany: esconde/mostra as finalizadas que esperam o SAP (`WithSapWaitingToggle`). Escondidas, conta quantas são e quantas estão vermelhas. --}}
@if ($counts['total'] > 0 || $hidden)
    <x-ops.toggle :on="$hidden" :icon="$hidden ? 'ri-eye-off-line' : 'ri-eye-line'" :label="$hidden ? 'Finalizadas ocultas' : 'Ocultar finalizadas'" :count="$counts['total']"
        wire:click.prevent="toggleSapWaiting"
        :title="$hidden ? 'Mostrar de novo as finalizadas que aguardam o SAP' : 'Esconder as finalizadas que só aguardam o SAP (a contagem continua aqui)'" />
    @if ($hidden && $counts['late'] > 0)
        <x-ops.badge sm tone="red" icon="ri-time-line" :label="$counts['late'] . ' com SAP pendente'" hint="Finalizadas há 24 h ou mais sem a confirmação no SAP (ocultas da lista)" />
    @endif
@endif
