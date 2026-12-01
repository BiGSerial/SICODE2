{{-- Há quanto tempo está no estado atual. Espera $since (Carbon|null). Verde < 2 dias, âmbar 2-4, vermelho 5+. --}}
@if ($since)
    @php
        $minutes = max(0, (int) $since->diffInMinutes(now(), true));
        $days    = intdiv($minutes, 1440);
        $hours   = intdiv($minutes % 1440, 60);
        $label   = $days ? "{$days} d {$hours} h" : ($hours ? "{$hours} h " . ($minutes % 60) . ' min' : "{$minutes} min");
        $tone    = $days >= 5 ? 'red' : ($days >= 2 ? 'amber' : 'green');
    @endphp
    <x-ops.badge sm :tone="$tone" :label="'há ' . $label" :hint="'Desde ' . $since->format('d/m/Y H:i')" />
@else
    <span class="ops-empty">—</span>
@endif
