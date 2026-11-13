@props([
    'tone' => 'muted',
    'date' => null,
    'days' => null,
    'hint' => null,
])

{{-- Selo em duas linhas das listas operacionais: a data em cima e os dias embaixo ("N dias"), na cor do tom. Sem dias, "—". --}}
@if ($days === null)
    <span class="ops-empty" aria-label="Sem prazo">—</span>
@else
    <x-ops.badge class="ops-badge--stack" :tone="$tone" :hint="$hint">
        @if ($date)
            <span class="ops-badge-day">{{ \Carbon\Carbon::parse($date)->format('d/m/Y') }}</span>
        @endif
        <span class="ops-badge-sub">{{ $days }} {{ abs($days) === 1 ? 'dia' : 'dias' }}</span>
    </x-ops.badge>
@endif
