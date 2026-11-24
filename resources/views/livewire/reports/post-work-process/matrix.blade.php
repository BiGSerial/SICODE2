{{-- Acumulador: Final + Parcial + D5 mesclados. Linha = etapa atual · coluna = dias (úteis ou corridos, parâmetro) desde o informe;
     com prazo total longo as colunas viram faixas (ver PostWorkProcessReportService::matrixColumns). --}}
@php
    $grouped = collect($matrix['columns'])->contains(fn ($c) => $c['to'] !== null && $c['to'] > $c['from']);
@endphp
<div class="ppr-card p-3 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
        <div>
            <h5 class="mb-0">Informes por etapa e idade</h5>
            <small class="text-muted">
                Colunas = {{ $dayUnit }} desde a data do informe{{ $grouped ? ', agrupados em faixas' : '' }} (concluídos: duração total).
                A cor vem dos informes da célula; o tracejado marca onde termina o prazo da etapa. Clique numa célula para listar os informes.
            </small>
        </div>
        @if ($cell_stage)
            <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="clearCell"><i class="ri-close-line"></i> Limpar seleção</button>
        @endif
    </div>

    <div class="table-responsive">
        <table class="ppr-matrix">
            <thead>
                <tr>
                    <th class="stage">Etapa atual</th>
                    @foreach ($matrix['columns'] as $column)
                        <th>{{ $column['label'] }}</th>
                    @endforeach
                    <th class="total">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($matrix['rows'] as $stageKey => $stageRow)
                    <tr>
                        <th class="stage">
                            {{ $stageRow['label'] }}
                            <small class="text-muted d-block fw-normal">prazo até {{ $stageRow['limit'] }}d</small>
                        </th>
                        @foreach ($matrix['columns'] as $column)
                            @php
                                $cell = $stageRow['cells'][$column['from']];
                                $edge = $cell['limit_edge'] ? 'limit-edge' : '';
                            @endphp
                            @if ($cell['count'] === 0)
                                <td class="empty {{ $edge }}">·</td>
                            @else
                                @php
                                    $zones = collect(['ok' => 'no prazo', 'limit' => 'no último dia', 'late' => 'além do prazo'])
                                        ->filter(fn ($label, $zone) => $cell['by_zone'][$zone] > 0)
                                        ->map(fn ($label, $zone) => $cell['by_zone'][$zone] . ' ' . $label)
                                        ->implode(' · ');
                                    $types = collect($cell['by_type'])->map(fn ($n, $t) => "$t: $n")->implode(' · ');
                                @endphp
                                <td class="cell {{ $cell['status'] }} {{ $edge }} {{ $cell_stage === $stageKey && $cell_day === $column['from'] ? 'selected' : '' }}"
                                    wire:click="pickCell('{{ $stageKey }}', {{ $column['from'] }})"
                                    title="{{ $column['label'] }} {{ $dayUnit }} · {{ $types }}{{ $zones ? ' — Informe Final: ' . $zones : '' }}">
                                    {{ $cell['count'] }}
                                </td>
                            @endif
                        @endforeach
                        <td class="total">{{ $stageRow['total'] }}</td>
                    </tr>
                @endforeach
                <tr class="grand">
                    <th class="stage">Total geral</th>
                    @foreach ($matrix['columns'] as $column)
                        <td>{{ $matrix['col_totals'][$column['from']] ?: '' }}</td>
                    @endforeach
                    <td>{{ $matrix['total'] }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="ppr-legend mt-3">
        <span><i class="is-cell-ok"></i>Dentro do prazo da etapa</span>
        <span><i class="is-cell-limit"></i>No último dia do prazo</span>
        <span><i class="is-cell-late"></i>Algum Informe Final além do prazo</span>
        <span><i class="is-cell-edge"></i>Fim do prazo da etapa</span>
    </div>
</div>
