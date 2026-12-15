@php
    use App\Services\Quality\QualityDashboardAnalytics as Overview;
    use App\Services\Quality\Report\{QualityReportAnalytics as Data, QualityReportCharts as Charts};

    $s        = $snapshot['summary'];
    $f        = $snapshot['filters'];
    $hasData  = ($s['dispatched'] + $s['deliveries'] + $s['n1_decided'] + $s['n2_decided'] + $s['returns'] + $s['completed']) > 0;
    $period   = $f['from']->format('d/m/Y') . ' a ' . $f['to']->format('d/m/Y');
    $int      = fn ($n) => number_format((int) $n, 0, ',', '.');
    $pct      = fn ($v) => $v === null ? '—' : number_format((float) $v, 1, ',', '.') . '%';
    $dur      = fn ($h) => Overview::duration($h === null ? null : (float) $h);
    $days     = fn ($d) => $d === null ? '—' : number_format((float) $d, 1, ',', '.') . ' d';
    $labels   = array_map(fn ($r) => \Carbon\Carbon::parse($r['day'])->format('d/m'), $snapshot['timeline']);
    $spark    = fn (string ...$k) => ['values' => array_map(fn ($r) => array_sum(array_map(fn ($key) => $r[$key], $k)), $snapshot['timeline']), 'labels' => $labels];
    $sDisp    = $spark('dispatched');
    $sAppr    = $spark('approved');
    $sRet     = $spark('returns_n1', 'returns_n2');
    $sDone    = $spark('completed');
    $target   = 'periodFrom,periodTo,cycle,setPreset,clearFilters,applyListFilters,removeListFilter,clearListFilters';
    $activePreset = $this->activePreset();
    $cycleNote = $f['cycle'] === 'all' ? '' : ' Só o ' . Data::cycleLabel($f['cycle']) . ' nas etapas, decisões, devoluções e checklist.';
@endphp

{{-- Relatório gerencial da Qualidade. Padrão: docs/PADRAO_DASHBOARDS.md; regras: docs/quality/relatorio-gerencial.md. --}}
<div class="closure-dash my-panel ops-list">

    <header class="mp-hero">
        <div class="mp-hero-text">
            <div class="mp-eyebrow">Qualidade · Relatório gerencial</div>
            <h1 class="mp-hero-title">Relatório da Qualidade</h1>
            <p class="mp-hero-sub">Quanto entra e sai, quanto volta em cada ciclo, por quê (N1 e N2), de quem, em quanto tempo e onde está parado.</p>
        </div>
        <div class="mp-hero-actions">
            <span class="mp-hero-sub me-2" title="Os números são calculados na hora e guardados por até 2 minutos">Atualizado em {{ $snapshot['updated_at']->format('d/m/Y H:i') }}</span>
            <a class="btn btn-outline-light btn-sm btn-dash" href="{{ route('quality.dashboard') }}"><i class="ri-dashboard-3-line" aria-hidden="true"></i> Visão geral</a>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="exportToExcel" wire:loading.attr="disabled" wire:target="exportToExcel" title="Excel com uma aba por bloco e o detalhe das devoluções e das obras, nos filtros atuais">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </header>

    <section class="mp-filters filter-bar" aria-label="Filtros do relatório">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-xl">
                <span class="form-label small d-block mb-1">Período</span>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="mp-presets" role="group" aria-label="Períodos rápidos">
                        @foreach (\App\Http\Livewire\Quality\Report::PRESETS as $key => $label)
                            <button type="button" class="mp-preset {{ $activePreset === $key ? 'is-active' : '' }}" wire:click="setPreset('{{ $key }}')" aria-pressed="{{ $activePreset === $key ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    <input type="date" class="form-control form-control-sm w-auto" wire:model.lazy="periodFrom" aria-label="A partir de">
                    <span class="small text-muted">até</span>
                    <input type="date" class="form-control form-control-sm w-auto" wire:model.lazy="periodTo" aria-label="Até">
                </div>
            </div>
            <div class="col-12 col-md-auto">
                <span class="form-label small d-block mb-1">Ciclo</span>
                <x-ops.segmented name="qrCycle" label="Ciclo da Qualidade" wire:model.live="cycle" :options="Data::CYCLE_FILTERS" />
            </div>
            @if ($this->hasCustomFilters())
                <div class="col-12 col-md-auto">
                    <button type="button" class="btn btn-outline-secondary btn-sm btn-dash" wire:click="clearFilters"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
                </div>
            @endif
        </div>

        <div class="ops-toolbar-row mt-3">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>
        @if ($this->hasListFilters())
            <div class="ops-toolbar-row" wire:key="qr-chips">
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif

        <div class="mp-period-note" wire:loading.class="is-loading-soft" wire:key="qr-period-note">
            Movimento de <strong>{{ $period }}</strong>: cada número conta pela própria data (despacho ao N1, entrega do usuário, decisão do N1/N2, devolução, conclusão).{{ $cycleNote }} O estoque é o de agora.
        </div>
    </section>

    @unless ($hasData)
        <section class="mp-panel mb-3" wire:key="qr-empty">
            <x-closure.empty-state icon="ri-inbox-line" title="Nenhum movimento da Qualidade neste período"
                text="Amplie o período (ex.: Últimos 90 dias ou Ano) ou limpe os filtros de ciclo, empresa, N1 e usuário." />
        </section>
    @endunless

    <div wire:key="qr-panels" wire:loading.class="is-loading-soft" wire:target="{{ $target }}">
        <h2 class="mp-section-title">Painel executivo</h2>
        <div class="row g-3 mb-3">
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="blue" icon="ri-send-plane-2-line" label="Despachadas ao N1" :value="$int($s['dispatched'])"
                    :note="$int($s['deliveries']) . ' entregas dos usuários no período'" :values="$sDisp['values']" :labels="$sDisp['labels']" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="green" icon="ri-checkbox-circle-line" label="Ciclos aprovados pelo N2" :value="$int($s['cycles_approved'])"
                    :note="'1º ciclo ' . $int($s['cycles_by_type']['PROJECT']) . ' · 2º ciclo ' . $int($s['cycles_by_type']['BUDGET'])" :values="$sAppr['values']" :labels="$sAppr['labels']" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="amber" icon="ri-medal-line" label="Aprovação de primeira" :value="$pct($s['first_pass_pct'])"
                    :note="$int($s['cycles_first']) . ' de ' . $int($s['cycles_approved']) . ' ciclos sem devolução · ' . ($s['avg_rounds'] === null ? '—' : number_format($s['avg_rounds'], 2, ',', '.')) . ' rodadas/ciclo'" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="red" icon="ri-arrow-go-back-line" label="Devoluções" :value="$int($s['returns'])"
                    :note="'N1 ' . $int($s['returns_n1']) . ' · N2 ' . $int($s['returns_n2']) . ' · ' . $int($s['reasons']) . ' motivos'" :values="$sRet['values']" :labels="$sRet['labels']" />
            </div>
        </div>
        <div class="row g-3 mb-4">
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="green" icon="ri-flag-2-line" label="Obras concluídas" :value="$int($s['completed'])"
                    :note="'Prazo médio do despacho à conclusão: ' . $days($s['lead_days'])" :values="$sDone['values']" :labels="$sDone['labels']" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="red" icon="ri-file-search-line" label="Devolução na análise do N1" :value="$pct($s['n1_return_pct'])"
                    :note="$int($s['n1_rejected']) . ' de ' . $int($s['n1_decided']) . ' análises · 1ª rodada aprovada ' . $pct($s['n1_first_pct'])" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="amber" icon="ri-user-star-line" label="Devolução na decisão do N2" :value="$pct($s['n2_return_pct'])"
                    :note="$int($s['n2_rejected']) . ' de ' . $int($s['n2_decided']) . ' decisões voltaram ao N1'" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="blue" icon="ri-time-line" label="Em andamento agora" :value="$int($s['active'])"
                    :note="$int($s['stalled']) . ' paradas há mais de ' . Data::STALLED_DAYS . ' dias'" />
            </div>
        </div>

        <h2 class="mp-section-title">Fluxo no período</h2>
        <div class="row g-3 mb-3">
            <div class="col-12 col-xl-8">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head">
                        <div>
                            <h3 class="mp-panel-title">Entradas, aprovações e devoluções</h3>
                            <div class="mp-panel-sub">Devoluções em barras; despachadas, ciclos aprovados e concluídas em linhas{{ (int) $f['from']->diffInDays($f['to'], true) + 1 > Data::DAILY_MAX_DAYS ? ', agrupadas por mês' : ', por dia' }}</div>
                        </div>
                    </div>
                    <div class="mp-chart-wrap">
                        <div class="mp-chart" wire:ignore>
                            <canvas data-my-panel-chart="timeline" data-config="{{ json_encode($charts['timeline']) }}" role="img" aria-label="Barras empilhadas de devoluções do N1 e do N2 e linhas de obras despachadas, ciclos aprovados e obras concluídas, ao longo do período"></canvas>
                        </div>
                        @if ($snapshot['timeline'] === [])<div class="mp-chart-empty">Nenhum movimento no período</div>@endif
                    </div>
                    @if ($snapshot['timeline'] !== [])
                        <details class="mp-table-toggle mp-panel-body pt-0">
                            <summary>Ver por dia</summary>
                            <div class="table-responsive mt-2">
                                <table class="table table-sm align-middle mb-0 mp-table">
                                    <colgroup><col class="col-pct-20"><col class="col-pct-16"><col class="col-pct-16"><col class="col-pct-16"><col class="col-pct-16"><col></colgroup>
                                    <thead><tr><th scope="col">Dia</th><th scope="col" class="text-end">Despachadas</th><th scope="col" class="text-end">Devol. N1</th><th scope="col" class="text-end">Devol. N2</th><th scope="col" class="text-end">Ciclos aprov.</th><th scope="col" class="text-end">Concluídas</th></tr></thead>
                                    <tbody>
                                        @foreach ($snapshot['timeline'] as $row)
                                            <tr wire:key="qr-day-{{ $row['day'] }}">
                                                <td>{{ \Carbon\Carbon::parse($row['day'])->format('d/m/Y') }}</td>
                                                <td class="text-end">{{ $int($row['dispatched']) }}</td>
                                                <td class="text-end">{{ $int($row['returns_n1']) }}</td>
                                                <td class="text-end">{{ $int($row['returns_n2']) }}</td>
                                                <td class="text-end">{{ $int($row['approved']) }}</td>
                                                <td class="text-end">{{ $int($row['completed']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @endif
                </section>
            </div>
            <div class="col-12 col-xl-4">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Decisões do N1 e do N2</h3><div class="mp-panel-sub">Análises decididas no período</div></div></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 mp-table">
                            <colgroup><col><col class="col-pct-25"><col class="col-pct-25"></colgroup>
                            <thead><tr><th scope="col">Indicador</th><th scope="col" class="text-end">N1</th><th scope="col" class="text-end">N2</th></tr></thead>
                            <tbody>
                                <tr><th scope="row" class="fw-semibold">Decididas</th><td class="text-end">{{ $int($s['n1_decided']) }}</td><td class="text-end">{{ $int($s['n2_decided']) }}</td></tr>
                                <tr><th scope="row" class="fw-semibold">Aprovadas</th><td class="text-end">{{ $int($s['n1_approved']) }}</td><td class="text-end">{{ $int($s['n2_approved']) }}</td></tr>
                                <tr><th scope="row" class="fw-semibold" title="N1 devolve ao usuário; N2 devolve ao N1">Devolvidas</th><td class="text-end">{{ $int($s['n1_rejected']) }}</td><td class="text-end">{{ $int($s['n2_rejected']) }}</td></tr>
                                <tr><th scope="row" class="fw-semibold">% de devolução</th><td class="text-end"><strong>{{ $pct($s['n1_return_pct']) }}</strong></td><td class="text-end"><strong>{{ $pct($s['n2_return_pct']) }}</strong></td></tr>
                                <tr><th scope="row" class="fw-semibold" title="Análises da 1ª rodada do ciclo (sem devolução anterior) que o N1 aprovou">Aprovada na 1ª rodada</th><td class="text-end">{{ $pct($s['n1_first_pct']) }}</td><td class="text-end text-muted">—</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
        <div class="row g-3 mb-4">
            <div class="col-12 col-xl-6">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Tempo médio por etapa</h3><div class="mp-panel-sub">Horas corridas da abertura à conclusão da etapa (etapas concluídas no período)</div></div></div>
                    <div class="mp-chart-wrap">
                        <div class="mp-chart" wire:ignore>
                            <canvas data-my-panel-chart="steps" data-config="{{ json_encode($charts['steps']) }}" role="img" aria-label="Barras horizontais do tempo médio em horas de cada etapa, no 1º e no 2º ciclo"></canvas>
                        </div>
                        @if (array_sum(array_map(fn ($r) => $r['total']['count'], $snapshot['steps'])) === 0)<div class="mp-chart-empty">Nenhuma etapa concluída no período</div>@endif
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-6">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Tempos do fluxo</h3><div class="mp-panel-sub">Média e quantidade de etapas concluídas, por ciclo</div></div></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 mp-table">
                            <colgroup><col><col class="col-pct-18"><col class="col-pct-18"><col class="col-pct-18"></colgroup>
                            <thead><tr><th scope="col">Etapa</th><th scope="col" class="text-end">1º ciclo</th><th scope="col" class="text-end">2º ciclo</th><th scope="col" class="text-end">Total</th></tr></thead>
                            <tbody>
                                @foreach ($snapshot['steps'] as $row)
                                    <tr wire:key="qr-step-{{ $row['key'] }}">
                                        <th scope="row" class="fw-semibold">{{ $row['label'] }}</th>
                                        @foreach (['PROJECT', 'BUDGET', 'total'] as $k)
                                            <td class="text-end" title="{{ $int($row[$k]['count']) }} etapas">{{ $dur($row[$k]['hours']) }} <span class="text-muted small">({{ $int($row[$k]['count']) }})</span></td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>

        <h2 class="mp-section-title">Devoluções por ciclo</h2>
        <div class="row g-3 mb-4">
            <div class="col-12 col-xl-4">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Quem devolveu, em cada ciclo</h3><div class="mp-panel-sub">N1 devolve ao usuário; N2 devolve ao N1</div></div></div>
                    <div class="mp-chart-wrap">
                        <div class="mp-chart" wire:ignore>
                            <canvas data-my-panel-chart="returns" data-config="{{ json_encode($charts['returns']) }}" role="img" aria-label="Barras empilhadas de devoluções do N1 e do N2 no 1º e no 2º ciclo"></canvas>
                        </div>
                        @if ($s['returns'] === 0)<div class="mp-chart-empty">Nenhuma devolução no período</div>@endif
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-4">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Ciclo × nível</h3><div class="mp-panel-sub">Devoluções e motivos apontados</div></div></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 mp-table">
                            <colgroup><col><col class="col-pct-16"><col class="col-pct-16"><col class="col-pct-16"><col class="col-pct-18"></colgroup>
                            <thead><tr><th scope="col">Ciclo</th><th scope="col" class="text-end">N1</th><th scope="col" class="text-end">N2</th><th scope="col" class="text-end">Total</th><th scope="col" class="text-end">Motivos</th></tr></thead>
                            <tbody>
                                @foreach ($snapshot['returns'] as $row)
                                    <tr wire:key="qr-ret-{{ $row['key'] }}" @class(['fw-semibold' => $row['key'] === 'total'])>
                                        <th scope="row" class="fw-semibold">{{ $row['label'] }}</th>
                                        <td class="text-end">{{ $int($row['N1']) }}</td>
                                        <td class="text-end">{{ $int($row['N2']) }}</td>
                                        <td class="text-end">{{ $int($row['total']) }}</td>
                                        <td class="text-end">{{ $int($row['reasons']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-4">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Em que rodada volta</h3><div class="mp-panel-sub">Rodada do ciclo em que a devolução aconteceu</div></div></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 mp-table">
                            <colgroup><col><col class="col-pct-18"><col class="col-pct-18"><col class="col-pct-18"></colgroup>
                            <thead><tr><th scope="col">Rodada</th><th scope="col" class="text-end">N1</th><th scope="col" class="text-end">N2</th><th scope="col" class="text-end">Total</th></tr></thead>
                            <tbody>
                                @foreach ($snapshot['rounds'] as $row)
                                    <tr wire:key="qr-round-{{ $loop->index }}">
                                        <th scope="row" class="fw-semibold">{{ $row['label'] }}</th>
                                        <td class="text-end">{{ $int($row['N1']) }}</td>
                                        <td class="text-end">{{ $int($row['N2']) }}</td>
                                        <td class="text-end">{{ $int($row['total']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>

        <h2 class="mp-section-title">Motivos das devoluções</h2>
        <div class="row g-3 mb-3">
            <div class="col-12 col-xl-4">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Motivos do N1</h3><div class="mp-panel-sub">Categorias apontadas ao devolver ao usuário</div></div></div>
                    <div class="mp-panel-body">
                        <x-home.bar-list :rows="Charts::bars($snapshot['categories']['N1'], 'red', 'motivos')" caption="Motivos do N1 por categoria" :headers="['Categoria', 'Motivos', 'Participação']" empty="Nenhuma devolução do N1 no período." />
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-4">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Motivos do N2</h3><div class="mp-panel-sub">Categorias apontadas ao devolver ao N1</div></div></div>
                    <div class="mp-panel-body">
                        <x-home.bar-list :rows="Charts::bars($snapshot['categories']['N2'], 'amber', 'motivos')" caption="Motivos do N2 por categoria" :headers="['Categoria', 'Motivos', 'Participação']" empty="Nenhuma devolução do N2 no período." />
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-4">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Participação das categorias</h3><div class="mp-panel-sub">N1 e N2 juntos ({{ Data::SHARE_LIMIT }} maiores + Outros)</div></div></div>
                    <div class="mp-chart-wrap">
                        <div class="mp-chart mp-chart-donut" wire:ignore>
                            <canvas data-my-panel-chart="reasons" data-config="{{ json_encode($charts['reasons']) }}" role="img" aria-label="Rosca: motivos de devolução por categoria"></canvas>
                        </div>
                        @if ($snapshot['categories']['all'] === [])<div class="mp-chart-empty">Nenhum motivo apontado</div>@endif
                    </div>
                </section>
            </div>
        </div>
        <div class="row g-3 mb-4">
            <div class="col-12">
                <section class="mp-panel">
                    <div class="mp-panel-head">
                        <div><h3 class="mp-panel-title">Motivo por ciclo e nível</h3><div class="mp-panel-sub">Categoria e subcategoria de cada motivo apontado, separado por ciclo e por quem devolveu. Os 20 mais apontados; o Excel traz todos.</div></div>
                        <span class="mp-pill">{{ $int(min(20, count($snapshot['reasons']))) }} de {{ $int(count($snapshot['reasons'])) }}</span>
                    </div>
                    @if ($snapshot['reasons'] === [])
                        <div class="mp-panel-body"><x-closure.empty-state icon="ri-checkbox-circle-line" title="Nenhum motivo apontado no período" /></div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 mp-table">
                                <colgroup><col class="col-pct-22"><col><col class="col-pct-9"><col class="col-pct-9"><col class="col-pct-9"><col class="col-pct-9"><col class="col-pct-9"></colgroup>
                                <thead>
                                    <tr><th scope="colgroup" colspan="2"></th><th scope="colgroup" colspan="2" class="text-center">1º ciclo</th><th scope="colgroup" colspan="2" class="text-center">2º ciclo</th><th scope="col"></th></tr>
                                    <tr><th scope="col">Categoria</th><th scope="col">Subcategoria</th><th scope="col" class="text-end">N1</th><th scope="col" class="text-end">N2</th><th scope="col" class="text-end">N1</th><th scope="col" class="text-end">N2</th><th scope="col" class="text-end">Total</th></tr>
                                </thead>
                                <tbody>
                                    @foreach (array_slice($snapshot['reasons'], 0, 20) as $row)
                                        <tr wire:key="qr-reason-{{ md5($row['category'] . '|' . $row['subcategory']) }}">
                                            <td class="text-truncate fw-semibold" title="{{ $row['category'] }}">{{ $row['category'] }}</td>
                                            <td class="text-truncate" title="{{ $row['subcategory'] }}">{{ $row['subcategory'] }}</td>
                                            @foreach (['PROJECT_N1', 'PROJECT_N2', 'BUDGET_N1', 'BUDGET_N2'] as $k)
                                                <td @class(['text-end', 'text-muted' => $row[$k] === 0])>{{ $int($row[$k]) }}</td>
                                            @endforeach
                                            <td class="text-end"><strong>{{ $int($row['total']) }}</strong></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>
        </div>

        <h2 class="mp-section-title">Checklist EDP</h2>
        <div class="row g-3 mb-4">
            <div class="col-12 col-xl-5">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Não conformidades por seção</h3><div class="mp-panel-sub">{{ $int($s['checklist_issues']) }} itens apontados em {{ $int($s['checklist_runs']) }} checklists enviados ao usuário</div></div></div>
                    <div class="mp-panel-body">
                        <x-home.bar-list :rows="Charts::bars($snapshot['checklist']['sections'], 'violet', 'itens')" caption="Não conformidades do checklist por seção" :headers="['Seção', 'Itens', 'Participação']" empty="Nenhum item do checklist apontado no período." />
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-7">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head">
                        <div><h3 class="mp-panel-title">Itens mais apontados</h3><div class="mp-panel-sub">Os 15 primeiros; o Excel traz todos</div></div>
                        <span class="mp-pill">{{ $int(min(15, count($snapshot['checklist']['items']))) }} de {{ $int(count($snapshot['checklist']['items'])) }}</span>
                    </div>
                    @if ($snapshot['checklist']['items'] === [])
                        <div class="mp-panel-body"><x-closure.empty-state icon="ri-list-check-2" title="Nenhum item do checklist apontado no período" /></div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 mp-table">
                                <colgroup><col class="col-pct-12"><col><col class="col-pct-14"><col class="col-pct-10"></colgroup>
                                <thead><tr><th scope="col">Item</th><th scope="col">Pergunta</th><th scope="col">Gravidade</th><th scope="col" class="text-end">Vezes</th></tr></thead>
                                <tbody>
                                    @foreach (array_slice($snapshot['checklist']['items'], 0, 15) as $row)
                                        <tr wire:key="qr-chk-{{ $row['code'] }}-{{ md5($row['question']) }}">
                                            <td class="fw-semibold">{{ $row['code'] }}</td>
                                            <td class="text-truncate" title="{{ $row['section'] }} · {{ $row['question'] }}">{{ $row['question'] }}</td>
                                            <td><x-ops.badge :tone="$row['severity'] === 'Grave' ? 'red' : 'amber'" :label="$row['severity']" /></td>
                                            <td class="text-end">{{ $int($row['total']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>
        </div>

        <h2 class="mp-section-title">Equipe</h2>
        <div class="row g-3 mb-3">
            @foreach (['N1' => ['Analistas N1', 'Análises decididas no período. "Voltou do N2" = devoluções do N2 nas obras em que ele é o N1.'], 'N2' => ['Analistas N2', 'Decisões no período (aprovar ou devolver ao N1)']] as $level => [$title, $sub])
                <div class="col-12 col-xl-6">
                    <section class="mp-panel h-100">
                        <div class="mp-panel-head"><div><h3 class="mp-panel-title">{{ $title }}</h3><div class="mp-panel-sub">{{ $sub }}</div></div></div>
                        @if ($snapshot['reviewers'][$level] === [])
                            <div class="mp-panel-body"><x-closure.empty-state icon="ri-user-line" title="Nenhuma decisão do {{ $level }} no período" /></div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0 mp-table">
                                    <colgroup><col><col class="col-pct-12"><col class="col-pct-12"><col class="col-pct-12"><col class="col-pct-12"><col class="col-pct-14"></colgroup>
                                    <thead><tr><th scope="col">{{ $level }}</th><th scope="col" class="text-end">Decididas</th><th scope="col" class="text-end">Devolvidas</th><th scope="col" class="text-end">% devol.</th><th scope="col" class="text-end">{{ $level === 'N1' ? 'Voltou do N2' : 'Aprovadas' }}</th><th scope="col" class="text-end">Tempo médio</th></tr></thead>
                                    <tbody>
                                        @foreach ($snapshot['reviewers'][$level] as $row)
                                            <tr wire:key="qr-rev-{{ $level }}-{{ md5($row['user']) }}">
                                                <th scope="row" class="fw-semibold text-truncate" title="{{ $row['user'] }}">{{ $row['user'] }}</th>
                                                <td class="text-end">{{ $int($row['decided']) }}</td>
                                                <td class="text-end">{{ $int($row['rejected']) }}</td>
                                                <td class="text-end"><strong>{{ $pct($row['return_pct']) }}</strong></td>
                                                <td class="text-end">{{ $int($level === 'N1' ? $row['overruled'] : $row['approved']) }}</td>
                                                <td class="text-end">{{ $dur($row['hours']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </section>
                </div>
            @endforeach
        </div>
        <div class="row g-3 mb-4">
            <div class="col-12">
                <section class="mp-panel">
                    <div class="mp-panel-head">
                        <div><h3 class="mp-panel-title">Usuários (quem executa)</h3><div class="mp-panel-sub">Entregas ao N1 e devoluções recebidas no período; % devol. = devoluções do N1 ÷ entregas. Os 15 com mais devoluções; o Excel traz todos.</div></div>
                        <span class="mp-pill">{{ $int(min(15, count($snapshot['designers']))) }} de {{ $int(count($snapshot['designers'])) }}</span>
                    </div>
                    @if ($snapshot['designers'] === [])
                        <div class="mp-panel-body"><x-closure.empty-state icon="ri-user-line" title="Nenhuma entrega ou devolução no período" /></div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 mp-table">
                                <colgroup><col class="col-pct-22"><col class="col-pct-9"><col class="col-pct-9"><col class="col-pct-9"><col class="col-pct-9"><col class="col-pct-12"><col></colgroup>
                                <thead><tr><th scope="col">Usuário</th><th scope="col" class="text-end">Entregas</th><th scope="col" class="text-end">Devol. N1</th><th scope="col" class="text-end">Devol. N2</th><th scope="col" class="text-end">% devol.</th><th scope="col" class="text-end">Tempo de execução</th><th scope="col">Principal motivo</th></tr></thead>
                                <tbody>
                                    @foreach (array_slice($snapshot['designers'], 0, 15) as $row)
                                        <tr wire:key="qr-user-{{ md5($row['user']) }}">
                                            <th scope="row" class="fw-semibold text-truncate" title="{{ $row['user'] }}">{{ $row['user'] }}</th>
                                            <td class="text-end">{{ $int($row['deliveries']) }}</td>
                                            <td class="text-end">{{ $int($row['returns_n1']) }}</td>
                                            <td class="text-end">{{ $int($row['returns_n2']) }}</td>
                                            <td class="text-end"><strong>{{ $pct($row['return_pct']) }}</strong></td>
                                            <td class="text-end">{{ $dur($row['exec_hours']) }}</td>
                                            <td class="text-truncate" title="{{ $row['main_reason'] }}">{{ $row['main_reason'] ?? '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>
        </div>

        <h2 class="mp-section-title">Empresas</h2>
        <div class="row g-3 mb-4">
            <div class="col-12">
                <section class="mp-panel">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Desempenho por empresa</h3><div class="mp-panel-sub">Movimento no período e estoque de agora. % devol. N1 = devoluções do N1 ÷ análises do N1; aprovação de 1ª = ciclos aprovados pelo N2 sem devolução.</div></div></div>
                    @if ($snapshot['companies'] === [])
                        <div class="mp-panel-body"><x-closure.empty-state icon="ri-building-line" title="Nenhuma empresa com movimento" /></div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 mp-table table-min-lg">
                                <colgroup><col class="col-pct-18"><col class="col-pct-8"><col class="col-pct-8"><col class="col-pct-8"><col class="col-pct-8"><col class="col-pct-8"><col class="col-pct-8"><col class="col-pct-8"><col class="col-pct-9"><col class="col-pct-8"><col></colgroup>
                                <thead>
                                    <tr><th scope="colgroup"></th><th scope="colgroup" colspan="8" class="text-center">No período</th><th scope="colgroup" colspan="2" class="text-center">Agora</th></tr>
                                    <tr><th scope="col">Empresa</th><th scope="col" class="text-end">Despachadas</th><th scope="col" class="text-end">Concluídas</th><th scope="col" class="text-end">Entregas</th><th scope="col" class="text-end">Devol. N1</th><th scope="col" class="text-end">Devol. N2</th><th scope="col" class="text-end">% devol. N1</th><th scope="col" class="text-end">Aprov. de 1ª</th><th scope="col" class="text-end">Prazo médio</th><th scope="col" class="text-end">Em andamento</th><th scope="col" class="text-end">Paradas</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($snapshot['companies'] as $row)
                                        <tr wire:key="qr-company-{{ md5($row['company']) }}">
                                            <th scope="row" class="fw-semibold text-truncate" title="{{ $row['company'] }}">{{ $row['company'] }}</th>
                                            <td class="text-end">{{ $int($row['dispatched']) }}</td>
                                            <td class="text-end">{{ $int($row['completed']) }}</td>
                                            <td class="text-end">{{ $int($row['deliveries']) }}</td>
                                            <td class="text-end">{{ $int($row['returns_n1']) }}</td>
                                            <td class="text-end">{{ $int($row['returns_n2']) }}</td>
                                            <td class="text-end"><strong>{{ $pct($row['n1_return_pct']) }}</strong></td>
                                            <td class="text-end">{{ $pct($row['first_pass_pct']) }}</td>
                                            <td class="text-end">{{ $days($row['lead_days']) }}</td>
                                            <td class="text-end">{{ $int($row['active']) }}</td>
                                            <td @class(['text-end', 'text-danger fw-semibold' => $row['stalled'] > 0])>{{ $int($row['stalled']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>
        </div>

        <h2 class="mp-section-title">Estoque agora</h2>
        <div class="row g-3 mb-4">
            <div class="col-12 col-xl-5">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Onde estão as obras</h3><div class="mp-panel-sub">Obras em andamento por situação (independe do período)</div></div></div>
                    <div class="mp-chart-wrap">
                        <div class="mp-chart mp-chart-donut" wire:ignore>
                            <canvas data-my-panel-chart="stock" data-config="{{ json_encode($charts['stock']) }}" role="img" aria-label="Rosca: obras em andamento por situação"></canvas>
                        </div>
                        @if ($s['active'] === 0)<div class="mp-chart-empty">Nenhuma obra em andamento</div>@endif
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-7">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Situação × ciclo</h3><div class="mp-panel-sub">Paradas = na mesma etapa há mais de {{ Data::STALLED_DAYS }} dias</div></div></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 mp-table">
                            <colgroup><col><col class="col-pct-14"><col class="col-pct-14"><col class="col-pct-14"><col class="col-pct-14"></colgroup>
                            <thead><tr><th scope="col">Situação</th><th scope="col" class="text-end">1º ciclo</th><th scope="col" class="text-end">2º ciclo</th><th scope="col" class="text-end">Total</th><th scope="col" class="text-end">Paradas</th></tr></thead>
                            <tbody>
                                @foreach ($snapshot['stock'] as $row)
                                    <tr wire:key="qr-stock-{{ $row['state'] }}">
                                        <th scope="row" class="fw-semibold">{{ $row['label'] }}</th>
                                        <td class="text-end">{{ $int($row['PROJECT']) }}</td>
                                        <td class="text-end">{{ $int($row['BUDGET']) }}</td>
                                        <td class="text-end"><strong>{{ $int($row['total']) }}</strong></td>
                                        <td @class(['text-end', 'text-danger fw-semibold' => $row['stalled'] > 0])>{{ $int($row['stalled']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </div>
</div>

@once
    @push('script')
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    @endpush
@endonce
