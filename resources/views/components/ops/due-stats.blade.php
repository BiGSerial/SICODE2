@props([
    'counts' => [],
    'prazos' => [],
    'what'   => 'do prazo',
])

{{-- Cartões de vencimento (No prazo · Vencendo · Vencidos) no padrão do painel de situação (§10): contam no recorte atual, sem o filtro
     de prazo, e são filtros (`togglePrazo`), ligando e desligando junto com os atalhos da barra. Regra: App\Services\Ops\DueWindow. --}}
<section class="ops-stats" aria-label="Situação {{ $what }}">
    @foreach (\App\Services\Ops\DueWindow::PRAZOS as $key => $def)
        <x-ops.stat :tone="$def['tone']" :label="$def['label']" :value="number_format((int) ($counts[$key] ?? 0), 0, ',', '.')" :icon="$def['icon']"
            :active="in_array($key, (array) $prazos, true)" wire:click.prevent="togglePrazo('{{ $key }}')" wire:key="due-stat-{{ $key }}"
            :title="$def['hint'] . ' (clique para filtrar)'" />
    @endforeach
    @if (($counts['sem_prazo'] ?? 0) > 0)
        <x-ops.stat tone="muted" label="Sem prazo" :value="number_format((int) $counts['sem_prazo'], 0, ',', '.')" icon="ri-subtract-line" disabled
            title="Sem data de início da contagem (ex.: ADS tácita ainda não entregue, D5 de 2º ciclo)" />
    @endif
</section>
