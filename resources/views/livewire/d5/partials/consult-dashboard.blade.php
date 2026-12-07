{{-- Consulta geral D5 (Relatórios): painel analítico acima da lista. Padrão de dashboards: docs/PADRAO_DASHBOARDS.md; regras em docs/engineers/CONSULTA_GERAL_D5.md. --}}
@php
    $A = \App\Services\Engineers\D5ConsultAnalytics::class;
    $R = \App\Services\D5\D5StageResolver::class;

    $s       = $snapshot['summary'];
    $stages  = $snapshot['stages'];
    $flow    = $snapshot['flow'];
    $buckets = $snapshot['age_buckets'];
    $hasOpen = $s['open'] > 0;
    $days    = fn (?float $d) => $d === null ? '—' : ($d < 1 ? 'hoje' : (int) round($d) . ' ' . ((int) round($d) === 1 ? 'dia' : 'dias'));
    $decimal = fn (?float $d) => $d === null ? '—' : number_format($d, 1, ',', '.') . ' dias';
    $pct     = fn (int $part, int $whole) => $whole > 0 ? number_format($part / $whole * 100, 0) . '%' : '0%';

    $stageValues = array_values(array_map(fn ($x) => $x['total'], $stages));
    $stageLabels = array_values(array_map(fn ($x) => $x['label'], $stages));
    $oldestByStage = array_values(array_map(fn ($x) => $x['oldest'] ?? 0, $stages));

    $tone = fn (int $late, int $total) => $late === 0 ? 'blue' : ($total > 0 && $late / $total >= 0.5 ? 'red' : 'amber');

    $rank = function (array $rows) use ($tone) {
        $max = max(1, collect($rows)->max('total'));

        return collect($rows)->take(10)->map(fn ($r) => [
            'label' => $r['label'],
            'text'  => (string) $r['total'],
            'pct'   => $r['total'] / $max * 100,
            'tone'  => $tone($r['late'], $r['total']),
            'sub'   => $r['late'] . ' atrasada(s) · mais antiga há ' . ($r['oldest'] ?? 0) . ' d',
        ])->all();
    };

    $companyRows = $rank($snapshot['by_company']);
    $reasonRows  = $rank($snapshot['by_reason']);
@endphp

    <p class="mp-period-note">
        Os cartões e gráficos mostram <strong>todas as etapas</strong> nos filtros acima; a etapa escolhida só filtra a lista.
        Dias parada = dias desde a entrada da D5 na etapa atual.
    </p>

    @if ($s['total'] === 0)
        <section class="mp-panel mb-3">
            <x-closure.empty-state icon="ri-file-search-line" title="Nenhuma D5 nos filtros atuais" text="Ajuste a busca, o período ou os filtros adicionais para ver as D5." />
        </section>
    @endif

    <div wire:loading.class="is-loading-soft" wire:target="search,type,passiveMode,periodColumn,periodFrom,periodTo,buscarMulti,clearSearch,clearAllCriteria,applyListFilters,removeListFilter,clearListFilters">

        <h2 class="mp-section-title">Painel executivo</h2>

        <div class="row g-3 mb-3">
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card tone="blue" icon="ri-file-list-3-line" label="D5 em andamento" :value="$s['open']"
                    :note="$stages[$R::SUPPLIER]['total'] . ' fornecedor · ' . $stages[$R::FISCALIZATION]['total'] . ' fiscalização · ' . $stages[$R::PAYMENT]['total'] . ' medição'"
                    :values="$stageValues" :labels="$stageLabels" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card tone="red" icon="ri-alarm-warning-line" label="Atrasadas" :value="$s['late']"
                    :note="$pct($s['late'], $s['open']) . ' das em andamento · mais de ' . $A::LATE_DAYS . ' dias na etapa · ' . $s['warn'] . ' em atenção'"
                    :values="$buckets['values']" :labels="$buckets['labels']" :ticks="4" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card tone="amber" icon="ri-timer-line" label="Mais antiga parada" :value="$days($s['oldest'])"
                    :note="'Média de ' . $decimal($s['average']) . ' na etapa atual'"
                    :values="$oldestByStage" :labels="$stageLabels" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card tone="green" icon="ri-reply-line" label="Retorno da empreiteira" :value="$decimal($s['return_days'])"
                    :note="'Tempo médio do despacho ao retorno' . ($hideFinalized ? '' : ' · ' . $s['finalized'] . ' ' . ($s['finalized'] === 1 ? 'finalizada' : 'finalizadas'))"
                    :values="$flow['returned']" :labels="$flow['labels']" />
            </div>
        </div>

        <h2 class="mp-section-title">Onde estão as D5</h2>

        <div class="row g-3 mb-3">
            <div class="col-12 col-xl-4">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Por etapa</h3><div class="mp-panel-sub">Distribuição das D5 nos filtros atuais</div></div></div>
                    <div class="mp-chart-wrap">
                        <div class="mp-chart mp-chart-donut" wire:ignore>
                            <canvas data-my-panel-chart="stage" data-config="{{ json_encode($charts['stage']) }}" role="img" aria-label="Rosca: D5 por etapa"></canvas>
                        </div>
                        @if ($s['total'] === 0)
                            <div class="mp-chart-empty">Nenhuma D5 nos filtros</div>
                        @endif
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-8">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Tempo parado em cada etapa</h3><div class="mp-panel-sub">Dias desde a entrada da D5 na etapa; atrasada = mais de {{ $A::LATE_DAYS }} dias</div></div></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 mp-table">
                            <caption class="visually-hidden">D5 em andamento por etapa, com atrasadas, mais antiga e tempo médio</caption>
                            <colgroup>
                                <col class="col-pct-20"><col class="col-pct-10"><col class="col-pct-12"><col class="col-pct-12"><col class="col-pct-12"><col class="col-pct-12"><col>
                            </colgroup>
                            <thead>
                                <tr>
                                    <th scope="col">Etapa</th>
                                    <th scope="col" class="text-end">D5</th>
                                    <th scope="col" class="text-end">Em atenção</th>
                                    <th scope="col" class="text-end">Atrasadas</th>
                                    <th scope="col" class="text-end">% atrasadas</th>
                                    <th scope="col" class="text-end">Mais antiga</th>
                                    <th scope="col" class="text-end">Média</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($stages as $x)
                                    <tr>
                                        <th scope="row" class="fw-semibold">{{ $x['label'] }}</th>
                                        <td class="text-end fw-bold">{{ $x['total'] }}</td>
                                        <td class="text-end">{{ $x['warn'] }}</td>
                                        <td class="text-end">@if ($x['late'] > 0)<x-ops.badge sm tone="red" :label="$x['late']" :hint="'Atrasadas: mais de ' . $A::LATE_DAYS . ' dias na etapa'" />@else 0 @endif</td>
                                        <td class="text-end">{{ $pct($x['late'], $x['total']) }}</td>
                                        <td class="text-end">{{ $days($x['oldest']) }}</td>
                                        <td class="text-end">{{ $decimal($x['average']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>

        <h2 class="mp-section-title">Quem está segurando</h2>

        <div class="row g-3 mb-3">
            <div class="col-12 col-xl-6">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Por empreiteira</h3><div class="mp-panel-sub">Top 10 com D5 em andamento; o detalhe traz as atrasadas e a mais antiga</div></div></div>
                    <div class="mp-panel-body">
                        <x-home.bar-list :rows="$companyRows" caption="D5 em andamento por empreiteira" :headers="['Empreiteira', 'D5', 'Detalhe']" empty="Nenhuma D5 em andamento" />
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-6">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Por motivo</h3><div class="mp-panel-sub">Top 10 motivos das D5 em andamento</div></div></div>
                    <div class="mp-panel-body">
                        <x-home.bar-list :rows="$reasonRows" caption="D5 em andamento por motivo" :headers="['Motivo', 'D5', 'Detalhe']" empty="Nenhuma D5 em andamento" />
                    </div>
                </section>
            </div>
        </div>

        <h2 class="mp-section-title">Fluxo e envelhecimento</h2>

        <div class="row g-3 mb-3">
            <div class="col-12 col-xl-8">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Despachadas x retornadas por mês</h3><div class="mp-panel-sub">Últimos {{ $A::FLOW_MONTHS }} meses, nos filtros atuais</div></div><span class="mp-pill">{{ array_sum($flow['sent']) }} despachadas · {{ array_sum($flow['returned']) }} retornadas</span></div>
                    <div class="mp-chart-wrap">
                        <div class="mp-chart" wire:ignore>
                            <canvas data-my-panel-chart="flow" data-config="{{ json_encode($charts['flow']) }}" role="img" aria-label="Gráfico de linhas: D5 despachadas e retornadas pela empreiteira por mês"></canvas>
                        </div>
                        @if (array_sum($flow['sent']) === 0 && array_sum($flow['returned']) === 0)
                            <div class="mp-chart-empty">Nada despachado nem retornado neste período</div>
                        @endif
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-4">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Há quantos dias estão paradas?</h3><div class="mp-panel-sub">D5 em andamento por faixa de dias na etapa atual</div></div></div>
                    <div class="mp-chart-wrap">
                        <div class="mp-chart" wire:ignore>
                            <canvas data-my-panel-chart="age" data-config="{{ json_encode($charts['age']) }}" role="img" aria-label="Gráfico de barras: D5 em andamento por faixa de dias parada na etapa"></canvas>
                        </div>
                        @if (!$hasOpen)
                            <div class="mp-chart-empty">Nenhuma D5 em andamento</div>
                        @endif
                    </div>
                </section>
            </div>
        </div>
    </div>

@once
    @push('script')
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    @endpush
@endonce
