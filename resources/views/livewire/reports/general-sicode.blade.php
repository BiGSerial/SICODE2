@php
    use App\Http\Livewire\Reports\GeneralSicode as Screen;
    use App\Services\Reports\GeneralSicodeCharts;

    $int   = fn ($v) => number_format((int) $v, 0, ',', '.');
    $money = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
    $pct   = fn ($v) => number_format((float) $v, 1, ',', '.') . '%';

    if ($report) {
        $rows     = collect($report['rows']);
        $byKey    = $rows->keyBy('key');
        $totals   = $report['totals'];
        $quality  = $report['quality'];
        $hasData  = $totals['quantity'] > 0 || $totals['value'] > 0;
        $valued   = $rows->where('has_value', true);
        $fisc     = $byKey['fiscalization'];
        $meas     = $byKey['measurement'];
        $names    = $rows->pluck('description')->all();
        $vNames   = $valued->pluck('description')->values()->all();
        $topRow   = $rows->sortByDesc('quantity')->first();
        $company  = $company_id ? optional($companies->firstWhere('id', $company_id))->name : null;
    }
@endphp

{{-- Tela analítica: padrão em docs/PADRAO_DASHBOARDS.md. Regras de cálculo: docs/reports/RELATORIO_GERAL_SICODE.md --}}
<div class="closure-dash my-panel" @if (!$ready) wire:init="load" @endif>

    <header class="mp-hero">
        <div class="mp-hero-text">
            <div class="mp-eyebrow">Relatórios · Gestão{{ $report ? ' · ' . $report['application'] : '' }}</div>
            <h1 class="mp-hero-title">Relatório geral SICODE</h1>
            <p class="mp-hero-sub">Quanto cada atividade produziu e quanto isso vale no período, numa só visão (sem separar ES/SP).</p>
        </div>
        <div class="mp-hero-actions d-flex flex-wrap gap-2">
            <a href="{{ route('reports.ov_status') }}" class="btn btn-light btn-sm btn-dash" title="Mapa de calor das OVs abertas por status e dias no status">
                <i class="ri-grid-line" aria-hidden="true"></i> Status das OVs
            </a>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="exportReport" wire:loading.attr="disabled" wire:target="exportReport" title="Excel com o consolidado, a qualidade da medição e os critérios, nos filtros atuais">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </header>

    <section class="mp-filters filter-bar" aria-label="Filtros do relatório">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-md-6 col-xl-3">
                <label class="form-label small mb-1" for="gs-company">Empresa parceira</label>
                <select id="gs-company" class="form-select form-select-sm" wire:model.live="company_id">
                    <option value="">Todas as empresas</option>
                    @foreach ($companies as $item)
                        <option value="{{ $item->id }}">{{ $item->name }}</option>
                    @endforeach
                </select>
                @if ($hasFilters)
                    <button type="button" class="btn btn-link btn-sm p-0 mt-1" wire:click="clearFilters"><i class="ri-close-circle-line" aria-hidden="true"></i> Limpar filtros</button>
                @endif
            </div>
            <div class="col-12 col-xl-5">
                <span class="form-label small d-block mb-1">Período</span>
                <div class="mp-presets" role="group" aria-label="Períodos rápidos">
                    @foreach (Screen::PRESETS as $key => $label)
                        <button type="button" class="mp-preset {{ $preset === $key ? 'is-active' : '' }}" wire:click="setPreset('{{ $key }}')" aria-pressed="{{ $preset === $key ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label small mb-1" for="gs-from">De</label>
                <input id="gs-from" type="date" class="form-control form-control-sm" wire:model.lazy="date_from" max="{{ now()->toDateString() }}">
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label small mb-1" for="gs-to">Até</label>
                <input id="gs-to" type="date" class="form-control form-control-sm" wire:model.lazy="date_to" max="{{ now()->toDateString() }}">
            </div>
        </div>
        <div class="mp-period-note">
            Período exibido: <strong>{{ $period }}</strong> ({{ $days }} {{ $days === 1 ? 'dia' : 'dias' }}). Cada atividade usa a própria data de referência (ver "Critério" na tabela).
            {!! $report ? 'Atualizado às <strong>' . e($report['generated_at']->format('H:i')) . '</strong>.' : '' !!}
        </div>
    </section>

    @if (!$report)
        {{-- Esqueleto: a tela abre na hora e os números chegam logo depois. --}}
        <h2 class="mp-section-title">Painel executivo</h2>
        <div class="row g-3 mb-3" aria-busy="true" aria-label="Carregando o relatório">
            @for ($i = 0; $i < 4; $i++)
                <div class="col-12 col-md-6 col-xl-3"><div class="tp-skel tp-skel-hero"></div></div>
            @endfor
        </div>
        <div class="row g-3 mb-3">
            <div class="col-12 col-xl-7"><div class="tp-skel tp-skel-chart"></div></div>
            <div class="col-12 col-xl-5"><div class="tp-skel tp-skel-chart"></div></div>
        </div>
        <div class="tp-skel tp-skel-chart mb-3"></div>
    @else
        @if (!$hasData)
            <section class="mp-panel mb-3">
                <div class="mp-panel-body">
                    <x-closure.empty-state icon="ri-inbox-line" title="Nenhuma produção no período" text="Amplie o período ou escolha outra empresa." />
                </div>
            </section>
        @endif

        <div wire:loading.class="is-loading-soft" wire:target="company_id,setPreset,date_from,date_to,clearFilters">

            <h2 class="mp-section-title">Painel executivo</h2>

            <div class="row g-3 mb-3">
                <div class="col-12 col-md-6 col-xl-3">
                    <x-home.hero-card tone="blue" icon="ri-stack-line" label="Quantidade no período" :value="$int($totals['quantity'])"
                        :note="$topRow && $topRow['quantity'] > 0 ? 'Maior volume: ' . $topRow['description'] . ' (' . $int($topRow['quantity']) . ')' : 'Sem produção no período'"
                        :values="$rows->pluck('quantity')->all()" :labels="$names" :ticks="2" />
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <x-home.hero-card tone="green" icon="ri-money-dollar-circle-line" label="Valor no período" :value="GeneralSicodeCharts::shortMoney($totals['value'])"
                        :note="$money($totals['value']) . ' · ' . $valued->count() . ' atividades com valor'"
                        :values="$valued->pluck('value')->map(fn ($v) => round($v))->all()" :labels="$vNames" :ticks="2" />
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <x-home.hero-card tone="amber" icon="ri-hand-coin-line" label="Medição/Pagamento" :value="GeneralSicodeCharts::shortMoney($meas['value'])"
                        :note="$int($meas['quantity']) . ' medições · ' . $int($quality['partial_quantity']) . ' parciais e ' . $int($quality['final_quantity']) . ' finais'"
                        :values="[$quality['partial_value'], $quality['final_value']]" :labels="['Parciais', 'Finais']" />
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <x-home.hero-card tone="blue" icon="ri-shield-check-line" label="Fiscalização" :value="$int($fisc['quantity'])"
                        :note="'fiscalizadas · ' . $money($fisc['value'])"
                        :values="[$fisc['quantity'], $meas['quantity']]" :labels="['Fiscalizadas', 'Medidas']" />
                </div>
            </div>

            <h2 class="mp-section-title">Por atividade</h2>

            <div class="row g-3 mb-3">
                <div class="col-12 col-xl-7">
                    <section class="mp-panel h-100" aria-labelledby="gs-qty-title">
                        <div class="mp-panel-head">
                            <div>
                                <h3 id="gs-qty-title" class="mp-panel-title">Quantidade por atividade</h3>
                                <div class="mp-panel-sub">Notas deduplicadas por atividade; informes e viabilidades contam um a um.</div>
                            </div>
                            <span class="mp-pill">{{ $int($totals['quantity']) }}</span>
                        </div>
                        <div class="mp-chart-wrap">
                            <div class="mp-chart mp-chart-tall" wire:ignore>
                                <canvas data-my-panel-chart="gs_quantity" data-config="{{ json_encode($charts['gs_quantity']) }}" role="img" aria-label="Barras horizontais: quantidade de cada atividade no período"></canvas>
                            </div>
                            @if ($totals['quantity'] === 0)
                                <div class="mp-chart-empty">Sem produção no período</div>
                            @endif
                        </div>
                    </section>
                </div>
                <div class="col-12 col-xl-5">
                    <section class="mp-panel h-100" aria-labelledby="gs-value-title">
                        <div class="mp-panel-head">
                            <div>
                                <h3 id="gs-value-title" class="mp-panel-title">Valor por atividade</h3>
                                <div class="mp-panel-sub">Só as atividades que têm valor; o total fica no centro.</div>
                            </div>
                            <span class="mp-pill">{{ $money($totals['value']) }}</span>
                        </div>
                        <div class="mp-chart-wrap">
                            <div class="mp-chart" wire:ignore>
                                <canvas data-my-panel-chart="gs_value" data-config="{{ json_encode($charts['gs_value']) }}" role="img" aria-label="Rosca: participação de cada atividade no valor do período"></canvas>
                            </div>
                            @if ($totals['value'] <= 0)
                                <div class="mp-chart-empty">Sem valor no período</div>
                            @endif
                        </div>
                    </section>
                </div>
            </div>

            <section class="mp-panel mb-3" aria-labelledby="gs-table-title">
                <div class="mp-panel-head">
                    <div>
                        <h3 id="gs-table-title" class="mp-panel-title">Consolidado por atividade</h3>
                        <div class="mp-panel-sub">{{ $period }}{{ $company ? ' · ' . $company : ' · todas as empresas' }}. O critério diz o que é contado e de qual data.</div>
                    </div>
                    <span class="mp-pill">{{ count($report['rows']) }} atividades</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 mp-table">
                        <caption class="visually-hidden">Quantidade e valor por atividade no período</caption>
                        <colgroup>
                            <col class="col-pct-34"><col class="col-pct-12"><col class="col-pct-10"><col class="col-pct-16"><col class="col-pct-10"><col>
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col">Atividade</th>
                                <th scope="col" class="text-end">Quantidade</th>
                                <th scope="col" class="text-end">% qtd.</th>
                                <th scope="col" class="text-end">Valor</th>
                                <th scope="col" class="text-end">% valor</th>
                                <th scope="col">Fonte</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($report['rows'] as $row)
                                <tr wire:key="gs-{{ $row['key'] }}">
                                    <td>
                                        <div class="fw-bold"><i class="{{ $row['icon'] }} me-1 text-muted" aria-hidden="true"></i>{{ $row['description'] }}</div>
                                        <div class="small text-muted">Critério: {{ $row['resolution'] }}</div>
                                    </td>
                                    <td class="text-end fw-bold">{{ $int($row['quantity']) }}</td>
                                    <td class="text-end">{{ $pct($row['quantity_share']) }}</td>
                                    <td class="text-end fw-bold">{{ $row['has_value'] ? $money($row['value']) : '—' }}</td>
                                    <td class="text-end">{{ $row['has_value'] ? $pct($row['value_share']) : '—' }}</td>
                                    <td><span class="mp-pill">{{ $row['source'] }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row">Total</th>
                                <th class="text-end">{{ $int($totals['quantity']) }}</th>
                                <th class="text-end">100,0%</th>
                                <th class="text-end">{{ $money($totals['value']) }}</th>
                                <th class="text-end">{{ $totals['value'] > 0 ? '100,0%' : '—' }}</th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            <h2 class="mp-section-title">Qualidade da medição/pagamento</h2>

            <section class="mp-panel mb-3" aria-labelledby="gs-quality-title">
                <div class="mp-panel-head">
                    <div>
                        <h3 id="gs-quality-title" class="mp-panel-title">De onde vem o valor medido</h3>
                        <div class="mp-panel-sub">Informes finais com a associação nova (fluxo do informe ou vínculo de produção) têm o valor das ordens; os demais caem no caminho legado.</div>
                    </div>
                    <span class="mp-pill">associações novas podem estar incompletas</span>
                </div>
                <div class="mp-stat-grid">
                    <div class="mp-stat">
                        <span>Parciais pagas</span>
                        <strong>{{ $int($quality['partial_quantity']) }}</strong>
                        <small>{{ $money($quality['partial_value']) }}</small>
                    </div>
                    <div class="mp-stat">
                        <span>Finais medidos</span>
                        <strong>{{ $int($quality['final_quantity']) }}</strong>
                        <small>{{ $money($quality['final_value']) }}</small>
                    </div>
                    <div @class(['mp-stat', 'is-good' => $quality['final_quantity'] > 0 && $quality['final_with_fallback'] === 0])>
                        <span>Finais com associação nova</span>
                        <strong>{{ $int($quality['final_with_new_association']) }}</strong>
                        <small>{{ $quality['final_quantity'] > 0 ? $pct($quality['final_with_new_association'] / $quality['final_quantity'] * 100) . ' dos finais' : '—' }}</small>
                    </div>
                    <div @class(['mp-stat', 'is-warn' => $quality['final_with_fallback'] + $quality['final_without_value'] > 0])>
                        <span>Finais pelo legado / sem valor</span>
                        <strong>{{ $int($quality['final_with_fallback']) }} / {{ $int($quality['final_without_value']) }}</strong>
                        <small>sem valor = nem ordem nem valor na nota</small>
                    </div>
                </div>
            </section>
        </div>
    @endif
</div>

@once
    @push('script')
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    @endpush
@endonce
