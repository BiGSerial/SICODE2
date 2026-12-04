@php
    use App\Services\Reports\OvStatus\OvStatusAgingAnalytics as Data;

    $s       = $report['summary'];
    $rules   = $report['rules'];
    $labels  = $report['labels'];
    $columns = $report['columns'];
    $int     = fn ($v) => number_format((int) $v, 0, ',', '.');
    $pct     = fn ($v) => number_format((float) $v, 1, ',', '.') . '%';
    $days    = fn (int $n) => $n . ' ' . ($n === 1 ? 'dia' : 'dias');
    $hasData = $s['total'] > 0;
    $fast    = implode(' e ', $rules['fast_statuses']);
    $limits  = 'Status ' . $fast . ': atenção a partir de ' . $days($rules['fast']['warn']) . ', agarrada a partir de ' . $days($rules['fast']['danger'])
             . '. Demais status: atenção a partir de ' . $days($rules['default']['warn']) . ', agarrada a partir de ' . $days($rules['default']['danger']) . '.';
    $bucketLabels = array_map(fn ($l) => $l . ' dias', $labels);

    $cards = [
        Data::ZONE_OK   => ['tone' => 'green', 'icon' => 'ri-checkbox-circle-line', 'note' => 'Dentro do tempo esperado para o status'],
        Data::ZONE_WARN => ['tone' => 'amber', 'icon' => 'ri-error-warning-line', 'note' => 'Perto do limite: vale olhar'],
        Data::ZONE_LATE => ['tone' => 'red', 'icon' => 'ri-alarm-warning-line', 'note' => $s['late_statuses'] . ' ' . ($s['late_statuses'] === 1 ? 'status com OV agarrada' : 'status com OV agarrada') . ($s['oldest_days'] !== null ? ' · mais antiga há ' . $int($s['oldest_days']) . ' dias' : '')],
    ];

    // Onde estão as agarradas: os 10 status com mais OVs na zona vermelha.
    $lateRanking = collect($report['rows'])->filter(fn ($r) => $r['by_zone'][Data::ZONE_LATE] > 0)->sortByDesc(fn ($r) => $r['by_zone'][Data::ZONE_LATE])->take(10)->values();
    $lateMax     = max(1, (int) ($lateRanking->first()['by_zone'][Data::ZONE_LATE] ?? 1));
    $lateRows    = $lateRanking->map(fn ($r) => [
        'label' => $r['status'] . ' · ' . ($r['name'] ?? 'Sem nome'),
        'text'  => $int($r['by_zone'][Data::ZONE_LATE]),
        'pct'   => $r['by_zone'][Data::ZONE_LATE] / $lateMax * 100,
        'tone'  => 'red',
        'sub'   => $pct($r['late_pct']) . ' das ' . $int($r['total']) . ' OVs do status',
    ])->all();
@endphp

{{-- Tela analítica com lista ao clicar: padrão em docs/PADRAO_DASHBOARDS.md (mapa, cartões, gráfico) e docs/PADRAO_LISTAS_OPERACIONAIS.md (lista). Regras: docs/reports/STATUS_DAS_OVS.md --}}
<div class="closure-dash my-panel ops-list">

    <header class="mp-hero">
        <div class="mp-hero-text">
            <div class="mp-eyebrow">Relatórios · Gestão · situação de agora</div>
            <h1 class="mp-hero-title">Status das OVs</h1>
            <p class="mp-hero-sub">Há quantos dias cada OV aberta está no status atual do SAP. Use o mapa para achar OV agarrada e clique para ver quais são.</p>
        </div>
        <div class="mp-hero-actions d-flex flex-wrap gap-2">
            <a href="{{ route('reports.general_sicode') }}" class="btn btn-light btn-sm btn-dash" title="Consolidação de produção e valores por atividade">
                <i class="ri-file-chart-line" aria-hidden="true"></i> Relatório geral
            </a>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="exportToExcel" wire:loading.attr="disabled" wire:target="exportToExcel" title="Excel com o mapa, o resumo e a lista da seleção atual (ou de todo o panorama)">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </header>

    <section class="ops-toolbar" aria-label="Filtros do mapa">
        <div class="ops-toolbar-row">
            <x-ops.toggle label="Só prazo regulatório" icon="ri-scales-3-line" :on="$rubricScope === 'regulated'" wire:click="toggleRegulated"
                :title="'Ligado: tira as rubricas em que normalmente não contamos prazo regulatório (' . implode(', ', $rules['unregulated_rubrics']) . '). OV sem rubrica continua.'" />
            <x-filters.multi-dropdown label="Status" model="statuses" :options="$options['statuses']" :selected="$statuses" key-prefix="ovs-status" />
            <x-filters.multi-dropdown label="Rubrica" model="rubrics" :options="$options['rubrics']" :selected="$rubrics" key-prefix="ovs-rubrica" />
            <button type="button" class="btn btn-primary btn-sm" wire:click.prevent="applyFilters"><i class="ri-filter-fill me-1" aria-hidden="true"></i>Aplicar</button>

            <span class="ops-toolbar-spacer"></span>

            @if ($hasFilters)
                <button type="button" class="ops-chips-clear" wire:click="clearFilters"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>
        <div class="mp-period-note">
            OVs (tipo 2) fora dos status {{ implode(' e ', $rules['excluded_statuses']) }}, em dias corridos desde a entrada no status atual.
            @if ($rubricScope === 'regulated') Sem as rubricas {{ implode(', ', $rules['unregulated_rubrics']) }}. @else Todas as rubricas. @endif
            @if ($statuses) Só os status {{ implode(', ', $statuses) }}. @endif
            @if ($rubrics) Só as rubricas {{ implode(', ', $rubrics) }}. @endif
            Atualizado às <strong>{{ $report['generated_at']->format('H:i') }}</strong>.
        </div>
    </section>

    @if (!$hasData)
        <section class="mp-panel mb-3">
            <div class="mp-panel-body">
                <x-closure.empty-state icon="ri-inbox-line" title="Nenhuma OV aberta nos filtros atuais" text="Desligue “Só prazo regulatório” ou limpe os filtros de status e rubrica." />
            </div>
        </section>
    @endif

    <div wire:loading.class="is-loading-soft" wire:target="toggleRegulated,applyFilters,clearFilters">

        <h2 class="mp-section-title">Painel executivo</h2>

        <div class="row g-3 mb-3">
            <div class="col-12 col-md-6 col-xl-3">
                <button type="button" @class(['mp-card-button', 'is-active' => $this->zone === Data::ALL && $this->status === null && $this->bucket === null]) wire:click="selectZone('{{ Data::ALL }}')" title="Listar todas as OVs do panorama" aria-pressed="{{ $this->zone === Data::ALL ? 'true' : 'false' }}">
                    <x-home.hero-card tone="blue" icon="ri-file-list-3-line" label="OVs abertas" :value="$int($s['total'])"
                        :note="$int($s['statuses']) . ' status · mais antiga há ' . ($s['oldest_days'] !== null ? $int($s['oldest_days']) . ' dias' : '—')"
                        :values="array_values($columns)" :labels="$bucketLabels" />
                </button>
            </div>
            @foreach ($cards as $cardZone => $card)
                <div class="col-12 col-md-6 col-xl-3">
                    <button type="button" @class(['mp-card-button', 'is-active' => $cardZone === $this->zone && $this->status === null && $this->bucket === null]) wire:click="selectZone('{{ $cardZone }}')"
                        title="Ver as OVs {{ mb_strtolower(Data::ZONES[$cardZone]) }} na lista" aria-pressed="{{ $cardZone === $this->zone ? 'true' : 'false' }}">
                        <x-home.hero-card :tone="$card['tone']" :icon="$card['icon']" :label="Data::ZONES[$cardZone] . ' · ' . $pct($s['pct'][$cardZone])" :value="$int($s[$cardZone])"
                            :note="$card['note']" :values="array_values($report['by_zone'][$cardZone])" :labels="$bucketLabels" />
                    </button>
                </div>
            @endforeach
        </div>

        <h2 class="mp-section-title">Mapa de calor</h2>

        <section class="mp-panel mb-3" aria-labelledby="ovs-heat-title">
            <div class="mp-panel-head">
                <div>
                    <h3 id="ovs-heat-title" class="mp-panel-title">OVs por status e dias no status</h3>
                    <div class="mp-panel-sub">A cor e a intensidade dizem quantas OVs há; as colunas, há quantos dias estão no status. Clique numa célula, num status ou no total de uma faixa para listar as OVs.</div>
                </div>
                <div class="mp-presets" role="group" aria-label="Ordem das linhas">
                    @foreach (Data::SORTS as $key => $sortLabel)
                        <button type="button" class="mp-preset {{ $sort === $key ? 'is-active' : '' }}" wire:click="setSort('{{ $key }}')" aria-pressed="{{ $sort === $key ? 'true' : 'false' }}">{{ $sortLabel }}</button>
                    @endforeach
                </div>
            </div>

            @if ($hasData)
                <div class="mp-heat-wrap">
                    <table class="mp-heat">
                        <caption class="visually-hidden">Quantidade de OVs por status SAP (linhas) e faixa de dias no status (colunas)</caption>
                        <colgroup>
                            <col style="width: 290px">
                            @foreach ($labels as $label)
                                <col>
                            @endforeach
                            <col style="width: 96px">
                            <col style="width: 96px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col" class="mp-heat-corner">Status · dias no status →</th>
                                @foreach ($labels as $label)
                                    <th scope="col">{{ $label }}</th>
                                @endforeach
                                <th scope="col">Total</th>
                                <th scope="col">Agarradas</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php
                                    $rowActive = $this->status === $row['status'] && $this->bucket === null && $this->zone === null;
                                    $rowHint   = 'Status ' . $row['status'] . ($row['name'] ? ' · ' . $row['name'] : '') . ': atenção a partir de ' . $days($row['limits']['warn']) . ', agarrada a partir de ' . $days($row['limits']['danger']) . '.';
                                @endphp
                                <tr wire:key="heat-{{ $row['status'] }}">
                                    <th scope="row">
                                        <button type="button" @class(['mp-heat-row-head', 'is-active' => $rowActive]) wire:click="select('{{ $row['status'] }}', null)" title="{{ $rowHint }} Clique para listar todas as OVs do status.">
                                            <span class="mp-heat-code">{{ $row['status'] }}</span>
                                            <span class="text-truncate">
                                                <span class="mp-heat-name">{{ $row['name'] ?? 'Sem nome no SAP' }}</span>
                                                <span class="mp-heat-sub">
                                                    @if ($row['fast'])<span class="mp-heat-fast">limite de {{ $days($row['limits']['warn']) }}</span> · @endif
                                                    mais antiga há {{ $row['oldest_days'] !== null ? $int($row['oldest_days']) . ' dias' : '—' }}
                                                </span>
                                            </span>
                                        </button>
                                    </th>
                                    @foreach ($row['cells'] as $b => $n)
                                        @php($active = $this->status === $row['status'] && $this->bucket === $b)
                                        <td>
                                            @if ($n > 0)
                                                <button type="button" @class(['mp-heat-cell', 'heat-' . $row['level'][$b], 'is-active' => $active])
                                                    wire:click="select('{{ $row['status'] }}', {{ $b }})"
                                                    title="{{ $int($n) }} OV(s) no status {{ $row['status'] }} há {{ Data::bucketText($b) }} · {{ Data::ZONES[$row['zones'][$b]] }}"
                                                    aria-label="{{ $int($n) }} OVs no status {{ $row['status'] }} há {{ Data::bucketText($b) }}, {{ Data::ZONES[$row['zones'][$b]] }}">{{ $int($n) }}</button>
                                            @else
                                                <button type="button" class="mp-heat-cell is-empty" disabled aria-label="Nenhuma OV no status {{ $row['status'] }} há {{ Data::bucketText($b) }}">·</button>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td>
                                        <button type="button" @class(['mp-heat-cell', 'is-total', 'is-active' => $rowActive]) wire:click="select('{{ $row['status'] }}', null)" title="Todas as {{ $int($row['total']) }} OVs do status {{ $row['status'] }}">{{ $int($row['total']) }}</button>
                                    </td>
                                    <td>
                                        <span class="mp-heat-cell is-total" title="{{ $int($row['by_zone'][Data::ZONE_LATE]) }} OV(s) agarradas no status">{{ $pct($row['late_pct']) }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row" class="mp-heat-corner">Total por faixa</th>
                                @foreach ($columns as $b => $n)
                                    @php($active = $this->status === null && $this->bucket === $b && $this->zone === null)
                                    <td>
                                        <button type="button" @class(['mp-heat-cell', 'is-total', 'is-active' => $active]) wire:click="select(null, {{ $b }})" @disabled($n === 0)
                                            title="Todas as OVs há {{ Data::bucketText($b) }} no status">{{ $int($n) }}</button>
                                    </td>
                                @endforeach
                                <td>
                                    <button type="button" class="mp-heat-cell is-total" wire:click="selectZone('{{ Data::ALL }}')" title="Todas as OVs do panorama">{{ $int($s['total']) }}</button>
                                </td>
                                <td>
                                    <span class="mp-heat-cell is-total">{{ $pct($s['pct'][Data::ZONE_LATE]) }}</span>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="mp-panel-body pt-0">
                    <div class="mp-legend">
                        <span class="fw-bold">OVs por célula:</span>
                        @foreach ($report['scale'] as $step)
                            <span><i class="mp-heat-swatch heat-{{ $step['level'] }}" aria-hidden="true"></i> {{ $step['from'] === $step['to'] ? $int($step['from']) : $int($step['from']) . ' a ' . $int($step['to']) }}</span>
                        @endforeach
                    </div>
                    <div class="mp-legend mt-1">
                        <span>Cor mais forte = mais OVs (escala logarítmica). Passe o mouse na célula para ver a situação. Situação nos cartões, no gráfico e na lista: {{ $limits }}</span>
                    </div>
                </div>
            @else
                <div class="mp-panel-body">
                    <x-closure.empty-state icon="ri-grid-line" title="Mapa vazio" text="Nenhuma OV aberta nos filtros atuais." />
                </div>
            @endif
        </section>

        <h2 class="mp-section-title">Onde estão as agarradas</h2>

        <div class="row g-3 mb-3">
            <div class="col-12 col-xl-7">
                <section class="mp-panel h-100" aria-labelledby="ovs-buckets-title">
                    <div class="mp-panel-head">
                        <div>
                            <h3 id="ovs-buckets-title" class="mp-panel-title">OVs por faixa de dias no status</h3>
                            <div class="mp-panel-sub">Cada barra dividida pela cor do status (os status {{ $fast }} ficam vermelhos mais cedo). Clique numa parte da barra para listar.</div>
                        </div>
                        <span class="mp-pill">{{ $int($s['total']) }} OVs</span>
                    </div>
                    <div class="mp-chart-wrap">
                        <div class="mp-chart mp-chart-tall" wire:ignore>
                            <canvas data-my-panel-chart="ov_buckets" data-my-panel-click="chartClick" data-config="{{ json_encode($charts['ov_buckets']) }}" role="img"
                                aria-label="Barras empilhadas: quantidade de OVs por faixa de dias no status, divididas em no ritmo, atenção e agarradas"></canvas>
                        </div>
                        @if (!$hasData)
                            <div class="mp-chart-empty">Nenhuma OV aberta</div>
                        @endif
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-5">
                <section class="mp-panel h-100" aria-labelledby="ovs-late-title">
                    <div class="mp-panel-head">
                        <div>
                            <h3 id="ovs-late-title" class="mp-panel-title">Status com mais OVs agarradas</h3>
                            <div class="mp-panel-sub">Os 10 status com mais OVs na zona vermelha; o detalhe diz quanto isso pesa no status.</div>
                        </div>
                    </div>
                    <div class="mp-panel-body">
                        <x-home.bar-list :rows="$lateRows" caption="Status com mais OVs agarradas" :headers="['Status', 'Agarradas', 'Peso no status']" empty="Nenhuma OV agarrada" />
                    </div>
                </section>
            </div>
        </div>
    </div>

    <h2 class="mp-section-title" data-my-panel-anchor="ov-status-list">OVs da seleção</h2>

    <section class="mp-panel mb-3" aria-labelledby="ovs-list-title">
        <div class="mp-panel-head">
            <div>
                <h3 id="ovs-list-title" class="mp-panel-title">{{ $hasSelect ? $selectLabel : 'Escolha no mapa o que listar' }}</h3>
                <div class="mp-panel-sub">
                    @if ($notes)
                        {{ $int($notes->total()) }} {{ $notes->total() === 1 ? 'OV' : 'OVs' }}, da mais antiga no status para a mais nova.
                    @else
                        Clique numa célula do mapa, num status, numa faixa, num cartão ou numa barra do gráfico. Ou busque uma OV.
                    @endif
                </div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <div class="mp-panel-body pb-0">
            <div class="ops-toolbar-row">
                <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar OV no panorama" label="Buscar OV no panorama" inputmode="numeric" />
                @if ($search !== '' && strlen($search) < \App\Http\Livewire\Reports\OvStatusAging::SEARCH_MIN)
                    <span class="mp-panel-sub">Digite ao menos {{ \App\Http\Livewire\Reports\OvStatusAging::SEARCH_MIN }} dígitos da OV.</span>
                @endif
                <span class="ops-toolbar-spacer"></span>
                @if ($hasSelect)
                    <button type="button" class="ops-chips-clear" wire:click="clearSelection"><i class="ri-close-circle-line" aria-hidden="true"></i> Limpar seleção</button>
                @endif
            </div>
        </div>

        @if (!$notes)
            <div class="mp-panel-body">
                <x-closure.empty-state icon="ri-cursor-line" title="Nenhuma seleção" text="O mapa acima mostra onde estão as OVs; clique para ver quais são." />
            </div>
        @elseif ($notes->isEmpty())
            <div class="mp-panel-body">
                <x-closure.empty-state icon="ri-inbox-line" title="Nenhuma OV nesta seleção" text="Escolha outra célula do mapa ou limpe a seleção." />
                <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearSelection">Limpar seleção</button></div>
            </div>
        @else
            <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $notes->count()))" :cols="8" />

            <div class="ops-table-wrap" wire:loading.delay.class="d-none">
                <table class="table ops-table">
                    <colgroup>
                        <col style="width: 124px">
                        <col style="width: 220px">
                        <col style="width: 130px">
                        <col style="width: 220px">
                        <col style="width: 220px">
                        <col style="width: 112px">
                        <col style="width: 124px">
                        <col style="width: 104px">
                        <col style="width: 124px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>OV</th>
                            <th class="is-left">Status</th>
                            <th>Rubrica</th>
                            <th class="is-left">Descrição</th>
                            <th class="is-left">Cliente</th>
                            <th>Criada em</th>
                            <th>No status desde</th>
                            <th>Faixa</th>
                            <th><span class="visually-hidden">Ação</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($notes as $n)
                            <tr wire:key="ov-{{ $n->id }}">
                                <td><x-ops.note :note="$n->note" /></td>
                                <td class="is-left">
                                    <div class="ops-cell-stack">
                                        <span><x-ops.badge tone="muted" mono sm :hint="'Status SAP ' . $n->status">{{ $n->status }}</x-ops.badge> {{ $n->status_name ?: '—' }}</span>
                                    </div>
                                </td>
                                <td>
                                    @if ($n->rubrica)
                                        <x-ops.badge tone="teal" sm :label="$n->rubrica" hint="Rubrica da OV" />
                                    @else
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>
                                <td class="is-left">{{ $n->material ?? '—' }}</td>
                                <td class="is-left">{{ $n->client ?? '—' }}</td>
                                <td><x-ops.date :date="$n->created_at" /></td>
                                <td><x-ops.date :date="$n->status_at" :tone="$n->tone" :since="$n->days" :hint="$n->hint" /></td>
                                <td><x-ops.badge :tone="$n->tone" sm :label="$labels[$n->bucket] . ' dias'" :hint="Data::ZONES[$n->zone] . '. ' . $n->hint" /></td>
                                <td>
                                    <a href="{{ route('reports.search', ['s' => $n->note]) }}" target="_blank" rel="noopener" class="btn btn-primary btn-sm ops-action" title="Abrir a ficha da OV em outra aba">
                                        <i class="ri-file-search-line" aria-hidden="true"></i> Ver ficha
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-ops.pager :paginator="$notes" :per-page="$perPage" :sizes="\App\Http\Livewire\Reports\OvStatusAging::PER_PAGE" />
        @endif
    </section>
</div>

@once
    @push('script')
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    @endpush
@endonce
