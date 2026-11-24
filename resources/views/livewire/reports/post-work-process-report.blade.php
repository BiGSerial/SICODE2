@php
    $fmt = fn ($d) => $d ? $d->format('d/m/Y H:i') : '—';
    $stageDefs = collect($stageLabels)->map(fn ($label, $key) => [$label, $limits[$key]])->all();
    $typeChips = ['all' => 'Todos', 'final' => 'Informe Final', 'partial' => 'Informe Parcial', 'd5' => 'Informe D5'];
@endphp

<div class="ppr-page">
    <x-show-loading />

    <div class="container-fluid">
        <div class="ppr-header d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
            <div>
                <h2 class="mb-1">PROCESSO DE MEDIÇÃO – PÓS OBRA</h2>
                <div class="text-light opacity-75">
                    Prazos por etapa em {{ $dayUnit }} · {{ collect($stageDefs)->map(fn ($d) => $d[0] . ' ' . $d[1])->implode(' · ') }}
                </div>
                <div class="text-light opacity-75 small">
                    Contagem inicia na {{ $startBasis === 'ads_delivery' ? 'data de entrega da ADS (Informe Final)' : 'data do informe' }}.
                    Somente o Informe Final segue o prazo regulatório (encerra na medição do ciclo 1); Parcial e D5 são só acompanhamento.
                </div>
                <div class="text-light opacity-75 small">
                    O Total inclui o despacho da medição (entre o fim da fiscalização e o despacho da medição), que não tem prazo próprio.
                    @if ($syncedAt)
                        · Informes finais: dados sincronizados em {{ $syncedAt->format('d/m/Y H:i') }}
                    @endif
                </div>
            </div>
            <div class="d-flex gap-2">
            @can('management')
                <button type="button" class="btn btn-outline-light btn-sm" wire:click="$toggle('showParams')">
                    <i class="ri-settings-3-line me-1"></i> Parâmetros
                </button>
            @endcan
            <button class="btn btn-light btn-sm text-dark" wire:click="exportReport" wire:loading.attr="disabled" wire:target="exportReport">
                <span wire:loading.remove wire:target="exportReport"><i class="ri-file-excel-2-line me-1"></i> Exportar Excel</span>
                <span wire:loading wire:target="exportReport">Gerando...</span>
            </button>
            </div>
        </div>

        @if ($showParams)
            <div class="ppr-card p-3 mb-3">
                <h6 class="mb-1">Parâmetros do relatório</h6>
                <p class="small text-muted mb-3">Valem para este ambiente (cada região tem seus prazos) e também para a exportação.</p>
                @php($paramUnit = (string) ($params['business_days'] ?? '1') === '0' ? 'dias corridos' : 'dias úteis')
                <div class="row g-2 align-items-end">
                    @foreach (['fiscal_dispatch', 'fiscalization', 'measurement', 'total'] as $stageKey)
                        <div class="col-6 col-md">
                            <label class="form-label small mb-1">{{ $stageLabels[$stageKey] }} ({{ $paramUnit }})</label>
                            <input type="number" min="1" class="form-control form-control-sm @error('params.' . $stageKey) is-invalid @enderror" wire:model.defer="params.{{ $stageKey }}">
                        </div>
                    @endforeach
                    <div class="col-6 col-md">
                        <label class="form-label small mb-1">Contagem dos dias</label>
                        <select class="form-select form-select-sm @error('params.business_days') is-invalid @enderror" wire:model="params.business_days">
                            <option value="1">Dias úteis</option>
                            <option value="0">Dias corridos</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label small mb-1">Início da contagem</label>
                        <select class="form-select form-select-sm" wire:model.defer="params.start_basis">
                            <option value="inform">Data do informe</option>
                            <option value="ads_delivery">Data de entrega da ADS (tácita ou não)</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-auto">
                        <button type="button" class="btn btn-success btn-sm w-100" wire:click="saveParams">Salvar</button>
                    </div>
                </div>
                <div class="small text-muted mt-2">O início pela ADS vale para o Informe Final; Parcial e D5 seguem a data do próprio informe. Dias úteis não contam sábado, domingo e feriado do estado. A contagem vale também para o vencimento da Lista para Fiscalização.</div>
            </div>
        @endif

        {{-- Filtros --}}
        <div class="ppr-card p-3 mb-3">
            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach ($typeChips as $value => $label)
                    <button type="button" wire:click="$set('type', '{{ $value }}')" class="ppr-chip {{ $type === $value ? 'active' : '' }}">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
            <div class="row g-2 align-items-end">
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">Data do informe (de)</label>
                    <input type="date" class="form-control form-control-sm" wire:model.lazy="from">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">Data do informe (até)</label>
                    <input type="date" class="form-control form-control-sm" wire:model.lazy="to">
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small mb-1">Empresa do informe</label>
                    <select class="form-select form-select-sm" wire:model="company_id">
                        <option value="">Todas</option>
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}">{{ $company->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small mb-1">Nota</label>
                    <input type="text" class="form-control form-control-sm" placeholder="Número da nota" wire:model.debounce.500ms="search">
                </div>
                <div class="col-12 col-md-2">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="ppr_only_late" wire:model="only_late">
                        <label class="form-check-label small" for="ppr_only_late">Somente estourados</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="ppr_only_open" wire:model="only_open">
                        <label class="form-check-label small" for="ppr_only_open">Somente em aberto</label>
                    </div>
                </div>
            </div>
        </div>

        {{-- Indicadores --}}
        <div class="row g-3 mb-3">
            <div class="col-6 col-lg">
                <div class="ppr-card ppr-kpi ppr-kpi-total">
                    <div class="label">Informes no período</div>
                    <div class="value">{{ $summary['total'] }}</div>
                    <div class="hint">
                        Final {{ $summary['by_type']['final'] ?? 0 }} · Parcial {{ $summary['by_type']['partial'] ?? 0 }} · D5 {{ $summary['by_type']['d5'] ?? 0 }}
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="ppr-card ppr-kpi ppr-kpi-ok">
                    <div class="label">Concluídos no prazo</div>
                    <div class="value text-success">{{ $summary['done_on_time'] }}</div>
                    <div class="hint">medição/pagamento finalizado, sem etapa estourada</div>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="ppr-card ppr-kpi ppr-kpi-late">
                    <div class="label">Concluídos fora do prazo</div>
                    <div class="value text-danger">{{ $summary['done_late'] }}</div>
                    <div class="hint">
                        taxa de estouro: {{ $summary['late_rate_done'] !== null ? $summary['late_rate_done'] . '%' : '—' }}
                        dos {{ $summary['done'] }} concluídos
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="ppr-card ppr-kpi ppr-kpi-open">
                    <div class="label">Em aberto</div>
                    <div class="value">{{ $summary['open'] }}</div>
                    <div class="hint">{{ $summary['open_late'] }} já estourados · {{ $summary['open_on_time'] }} no prazo</div>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="ppr-card ppr-kpi ppr-kpi-issues">
                    <div class="label">Dados inconsistentes</div>
                    <div class="value">{{ $summary['with_issues'] }}</div>
                    <div class="hint">prazos desses informes podem não ser confiáveis (ver ⚠ na lista)</div>
                </div>
            </div>
        </div>

        {{-- Abas de visualização --}}
        <ul class="nav ppr-tabs mb-3">
            @foreach (['table' => ['ri-table-line', 'Tabela'], 'gantt' => ['ri-bar-chart-horizontal-line', 'Gantt por informe'], 'matrix' => ['ri-grid-line', 'Matriz de etapas']] as $tab => [$icon, $label])
                <li class="nav-item">
                    <button type="button" wire:click="$set('view', '{{ $tab }}')" class="ppr-tab {{ $view === $tab ? 'active' : '' }}">
                        <i class="{{ $icon }} me-1"></i>{{ $label }}
                    </button>
                </li>
            @endforeach
        </ul>

        @if ($view === 'matrix')
            @include('livewire.reports.post-work-process.matrix')
        @endif

        @if ($view === 'gantt')
            @include('livewire.reports.post-work-process.gantt')
        @endif

        @if ($view === 'table' || ($view === 'matrix' && $cell_stage))
            @include('livewire.reports.post-work-process.table')
        @endif

        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
            <div class="ppr-legend">
                <span><i class="is-ok"></i>No prazo</span>
                <span><i class="is-late"></i>Concluída fora do prazo</span>
                <span><i class="is-open-late"></i>Em aberto e estourada</span>
                <span><i class="is-open"></i>Em aberto no prazo</span>
                <span><i class="is-none"></i>Sem dados (data ausente)</span>
            </div>
            <div>{{ $rows->links() }}</div>
        </div>
    </div>
</div>
