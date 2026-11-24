{{-- Gantt por informe: escala pelos prazos (PostWorkProcessReportService::ganttScale), janela planejada de cada etapa atrás da barra
     realizada (só Informe Final, o único com prazo) e linhas nos prazos acumulados das etapas. --}}
@php
    $axisMax = max(1, $gantt['max']);
    $col = 100 / $axisMax;
    $pos = fn ($v) => min(100, max(0, $v) * $col);
    $segNames = [
        'fiscal_dispatch'      => $stageLabels['fiscal_dispatch'],
        'fiscalization'        => $stageLabels['fiscalization'],
        'measurement_dispatch' => 'Despacho da medição',
        'measurement'          => $stageLabels['measurement'],
    ];
    // Prazos acumulados das etapas (fim de cada janela planejada, menos o total, que tem a linha vermelha).
    $stageEnds = collect($gantt['planned'])->pluck('end')->filter(fn ($d) => $d < $limits['total'])->unique()->values();
    $ticks = collect(range(0, $axisMax, $gantt['step']))->merge($stageEnds)->push($limits['total'])
        ->filter(fn ($d) => $d <= $axisMax)->unique()->sort()->values();
@endphp

<div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mb-2 ppr-gantt-sort">
    <span class="text-muted">Ordenar:</span>
    <button type="button" wire:click="$set('gantt_sort', 'delay')" class="ppr-chip {{ $gantt_sort === 'delay' ? 'active' : '' }}">Mais atrasados primeiro</button>
    <button type="button" wire:click="$set('gantt_sort', 'date')" class="ppr-chip {{ $gantt_sort === 'date' ? 'active' : '' }}">Data do informe</button>
</div>

<div class="ppr-card overflow-hidden mb-2">
    <div class="ppr-gantt-row ppr-gantt-head">
        <div class="small text-uppercase fw-semibold">Informe</div>
        <div class="ppr-gantt-axis">
            {{-- Marcas da régua no passo da escala; os prazos das etapas aparecem em destaque mesmo fora do passo. --}}
            @foreach ($ticks as $d)
                <span class="ppr-gantt-tick {{ $stageEnds->contains($d) || $d === $limits['total'] ? 'is-stage' : '' }}" style="left:{{ $pos($d) }}%">{{ $d }}d</span>
            @endforeach
        </div>
    </div>

    @forelse ($rows as $row)
        @php
            $lastEnd = (int) collect($row['gantt'])->max('end');
            $beyond = $lastEnd > $axisMax;
            $labelAt = $pos($lastEnd);
            $stageName = $stageNames[$row['current_stage']] ?? '';
            $lateDays = $row['deadline_applies'] ? max(0, $row['age_days'] - $limits['total']) : 0;
        @endphp
        <div class="ppr-gantt-row" wire:key="gantt-{{ $row['type'] }}-{{ $row['id'] }}">
            <div>
                <span class="ppr-type ppr-type-{{ $row['type'] }}">{{ $row['type_label'] }}</span>
                <span class="ppr-id">#{{ $row['id'] }}</span>
                @foreach ($row['scopes'] as $scope)
                    <span class="badge {{ $scope['class'] }} ms-1">{{ $scope['label'] }}</span>
                @endforeach
                <div class="ppr-orders">Nota {{ $row['note'] ?? '—' }} · {{ $row['company'] ?? '—' }}</div>
            </div>
            <div class="ppr-gantt-track" style="--ppr-col: {{ $col }}%">
                @if ($row['deadline_applies'])
                    @foreach ($gantt['planned'] as $plan)
                        <div class="ppr-gantt-plan ppr-seg-{{ $plan['key'] }}"
                            style="left:{{ $pos($plan['start']) }}%;width:{{ $pos($plan['end']) - $pos($plan['start']) }}%"
                            title="Planejado · {{ $segNames[$plan['key']] }}: {{ $plan['start'] }}d → {{ $plan['end'] }}d"></div>
                    @endforeach
                @endif

                @foreach ($stageEnds as $end)
                    <span class="ppr-gantt-stage-line" style="left:{{ $pos($end) }}%" title="Fim do prazo da etapa: {{ $end }} {{ $dayUnit }}"></span>
                @endforeach

                @foreach ($row['gantt'] as $seg)
                    @php
                        $len = max($seg['end'] - $seg['start'], 0.35);
                        $over = ($seg['limit_end'] !== null && $seg['end'] > $seg['limit_end'])
                            ? ($seg['end'] - $seg['limit_end']) / $len * 100 : 0;
                    @endphp
                    @if ($seg['start'] < $axisMax)
                        <div class="ppr-gantt-seg ppr-seg-{{ $seg['key'] }} {{ $seg['open'] ? 'open' : '' }}"
                            style="left:{{ $pos($seg['start']) }}%;width:{{ min($len * $col, 100 - $pos($seg['start'])) }}%"
                            title="{{ $segNames[$seg['key']] }}: {{ $seg['start'] }}d → {{ $seg['end'] }}d{{ $seg['open'] ? ' (em aberto)' : '' }}{{ $seg['limit_end'] !== null ? ' · prazo até ' . $seg['limit_end'] . 'd' : '' }}">
                            @if ($over > 0)
                                <span class="over" style="width:{{ min($over, 100) }}%"></span>
                            @endif
                        </div>
                    @endif
                @endforeach

                <span class="ppr-gantt-limit" style="left:{{ $pos($limits['total']) }}%" title="Prazo total: {{ $limits['total'] }} {{ $dayUnit }}"></span>

                @if ($beyond)
                    <span class="ppr-gantt-more" title="Barra cortada no fim da escala ({{ $axisMax }}d)">→ {{ $lastEnd }}d · {{ $stageName }}</span>
                @elseif ($row['gantt'])
                    <span class="ppr-gantt-label {{ $labelAt > 70 ? 'is-end' : '' }}" style="left:{{ $labelAt }}%">
                        {{ $row['age_days'] }}d · {{ $stageName }}@if ($lateDays > 0) · <span class="late">+{{ $lateDays }}d</span>@endif
                    </span>
                @endif
            </div>
        </div>
    @empty
        <div class="text-center text-muted py-5">Nenhum informe encontrado para os filtros.</div>
    @endforelse

    <div class="p-3 border-top">
        <div class="ppr-legend">
            <span><i class="is-seg-fiscal_dispatch"></i>{{ $stageLabels['fiscal_dispatch'] }}</span>
            <span><i class="is-seg-fiscalization"></i>{{ $stageLabels['fiscalization'] }}</span>
            <span><i class="is-seg-measurement_dispatch"></i>Despacho da medição</span>
            <span><i class="is-seg-measurement"></i>{{ $stageLabels['measurement'] }}</span>
            <span><i class="is-planned"></i>Janela planejada da etapa (Informe Final)</span>
            <span><i class="is-late"></i>Tempo além do prazo da etapa</span>
            <span><i class="is-open-seg"></i>Etapa em aberto (até hoje)</span>
            <span><i class="is-stage-line"></i>Fim do prazo de cada etapa ({{ $stageEnds->map(fn ($d) => $d . 'd')->implode(', ') }})</span>
            <span><i class="is-total-line"></i>Prazo total ({{ $limits['total'] }}d)</span>
        </div>
    </div>
</div>
