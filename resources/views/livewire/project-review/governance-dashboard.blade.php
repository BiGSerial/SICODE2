@php
    use App\Services\ProjectReview\Governance\{GovernanceAnalytics as Data, GovernanceCharts as Charts};

    $s       = $snapshot['summary'];
    $c       = $snapshot['costs'];
    $f       = $snapshot['filters'];
    $hasData = $s['total_productions'] > 0;
    $period  = $f['from']->format('d/m/Y') . ' a ' . $f['to']->format('d/m/Y');
    $int     = fn ($n) => number_format((int) $n, 0, ',', '.');
    $money   = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
    $pct     = fn ($v) => number_format((float) $v, 1, ',', '.') . '%';
    $hours   = fn ($h) => number_format((float) $h, 1, ',', '.') . ' h';
    $days    = fn ($h) => '≈ ' . number_format((float) $h / 24, 1, ',', '.') . ' dias';
    $spark   = fn (string $k) => ['values' => array_column($snapshot['timeline'], $k), 'labels' => array_map(fn ($r) => \Carbon\Carbon::parse($r['day'])->format('d/m'), $snapshot['timeline'])];
    $delta   = fn (float $v) => $v > 0 ? 'red' : ($v < 0 ? 'green' : 'muted');
    $sent    = $spark('submitted');
    $rejSpark = $spark('rejected');
    $target  = 'periodFrom,periodTo,finalStatus,rejection,finalizedFrom,finalizedTo,approvedFrom,approvedTo,rejectedFrom,rejectedTo,setPreset,clearFilters,clearDecisionDates,applyListFilters,removeListFilter,clearListFilters';
    $activePreset = $this->activePreset();
@endphp

{{-- Dashboard de Governança da Análise de Projeto. Padrão: docs/PADRAO_DASHBOARDS.md; regras: docs/dashboards/GOVERNANCA_ANALISE_PROJETO.md. --}}
<div class="closure-dash my-panel ops-list">

    <header class="mp-hero">
        <div class="mp-hero-text">
            <div class="mp-eyebrow">Análise de projeto · Governança</div>
            <h1 class="mp-hero-title">Governança da análise de projeto</h1>
            <p class="mp-hero-sub">Quanto os projetos voltam, por quê, de quem, em quanto tempo e quanto o valor mudou depois da análise.</p>
        </div>
        <div class="mp-hero-actions">
            <span class="mp-hero-sub me-2" title="Os números são calculados na hora e guardados por até 2 minutos">Atualizado em {{ $snapshot['updated_at']->format('d/m/Y H:i') }}</span>
            <a class="btn btn-outline-light btn-sm btn-dash" href="{{ route('project_review.list') }}"><i class="ri-list-check-2" aria-hidden="true"></i> Lista para analisar</a>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="exportToExcel" wire:loading.attr="disabled" wire:target="exportToExcel" title="Excel com uma aba por bloco e o detalhe por produção, nos filtros atuais">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </header>

    <section class="mp-filters filter-bar" aria-label="Filtros do dashboard">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-xl">
                <span class="form-label small d-block mb-1">Período de envio para análise</span>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="mp-presets" role="group" aria-label="Períodos rápidos">
                        @foreach (\App\Http\Livewire\ProjectReview\GovernanceDashboard::PRESETS as $key => $label)
                            <button type="button" class="mp-preset {{ $activePreset === $key ? 'is-active' : '' }}" wire:click="setPreset('{{ $key }}')" aria-pressed="{{ $activePreset === $key ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    <input type="date" class="form-control form-control-sm w-auto" wire:model.lazy="periodFrom" aria-label="Enviado a partir de">
                    <span class="small text-muted">até</span>
                    <input type="date" class="form-control form-control-sm w-auto" wire:model.lazy="periodTo" aria-label="Enviado até">
                </div>
            </div>
            <div class="col-12 col-md-auto">
                <span class="form-label small d-block mb-1">Reprovação</span>
                <x-ops.segmented name="govRejection" label="Produções com ou sem reprovação" wire:model.live="rejection" :options="Data::REJECTION_FILTERS" />
            </div>
            <div class="col-12 col-md-auto">
                <label class="form-label small d-block mb-1" for="govStatus">Situação final</label>
                <select id="govStatus" class="form-select form-select-sm" wire:model.live="finalStatus">
                    <option value="">Todas</option>
                    @foreach (Data::statusOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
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
            <div class="ops-toolbar-row" wire:key="gov-chips">
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif

        <details class="mp-table-toggle mt-3" @if ($this->hasDecisionDates()) open @endif wire:key="gov-decision-dates">
            <summary>Recortar por data de finalização, aprovação ou reprovação{{ $this->hasDecisionDates() ? ' (em uso)' : '' }}</summary>
            <div class="row g-3 mt-1">
                @foreach (['finalized' => 'Finalizada (produção)', 'approved' => 'Aprovada (rodada)', 'rejected' => 'Reprovada (rodada)'] as $key => $label)
                    <div class="col-12 col-lg-4">
                        <span class="form-label small d-block mb-1">{{ $label }}</span>
                        <div class="d-flex align-items-center gap-2">
                            <input type="date" class="form-control form-control-sm" wire:model.lazy="{{ $key }}From" aria-label="{{ $label }} a partir de">
                            <span class="small text-muted">até</span>
                            <input type="date" class="form-control form-control-sm" wire:model.lazy="{{ $key }}To" aria-label="{{ $label }} até">
                        </div>
                    </div>
                @endforeach
            </div>
            @if ($this->hasDecisionDates())
                <button type="button" class="btn btn-link btn-sm px-0 mt-2" wire:click="clearDecisionDates">Limpar estas datas</button>
            @endif
        </details>

        <div class="mp-period-note" wire:loading.class="is-loading-soft" wire:key="gov-period-note">
            Produções com projeto <strong>enviado para análise de {{ $period }}</strong>. Rodadas, decisões e tempos contam as rodadas enviadas no período; apontamentos, reprovações por produção e custos olham todas as rodadas dessas produções.
        </div>
    </section>

    @unless ($hasData)
        <section class="mp-panel mb-3" wire:key="gov-empty">
            <x-closure.empty-state icon="ri-inbox-line" title="Nenhuma produção enviada para análise com estes filtros"
                text="Amplie o período de envio (ex.: Últimos 90 dias ou Ano) ou limpe os filtros de empresa, desenhista e datas." />
        </section>
    @endunless

    <div wire:key="gov-panels" wire:loading.class="is-loading-soft" wire:target="{{ $target }}">
        <h2 class="mp-section-title">Painel executivo</h2>
        <div class="row g-3 mb-4">
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="blue" icon="ri-draft-line" label="Produções analisadas" :value="$int($s['total_productions'])"
                    :note="$int($s['with_rejection']) . ' com reprovação · ' . $int($s['without_rejection']) . ' sem'" :values="$sent['values']" :labels="$sent['labels']" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="green" icon="ri-checkbox-circle-line" label="Aprovação de primeira" :value="$pct($s['first_pass_pct'])"
                    :note="$int($s['first_pass_approved']) . ' de ' . $int($s['first_pass_decided']) . ' decididas na 1ª rodada'" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="amber" icon="ri-hourglass-line" label="Aguardando análise" :value="$int($s['waiting'])"
                    :note="$int($s['submitted']) . ' rodadas enviadas no período'" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="red" icon="ri-close-circle-line" label="Rodadas reprovadas" :value="$int($s['rejected'])"
                    :note="$int($s['approved']) . ' aprovadas · ' . $int($s['approved_with_remarks']) . ' com ressalvas'" :values="$rejSpark['values']" :labels="$rejSpark['labels']" />
            </div>
        </div>

        <h2 class="mp-section-title">Decisões e tempos</h2>
        <div class="row g-3 mb-4">
            <div class="col-12 col-xl-8">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head">
                        <div>
                            <h3 class="mp-panel-title">Decisões no período</h3>
                            <div class="mp-panel-sub">Enviadas (linha) por dia de envio; reprovadas e aprovadas por dia de decisão{{ (int) $f['from']->diffInDays($f['to'], true) + 1 > Data::DAILY_MAX_DAYS ? ', agrupadas por mês' : '' }}</div>
                        </div>
                    </div>
                    <div class="mp-chart-wrap">
                        <div class="mp-chart" wire:ignore>
                            <canvas data-my-panel-chart="decisions" data-config="{{ json_encode($charts['decisions']) }}" role="img" aria-label="Barras empilhadas de rodadas reprovadas e aprovadas e linha de rodadas enviadas, ao longo do período"></canvas>
                        </div>
                        @if ($snapshot['timeline'] === [])<div class="mp-chart-empty">Nenhuma rodada enviada no período</div>@endif
                    </div>
                    @if ($snapshot['timeline'] !== [])
                        <details class="mp-table-toggle mp-panel-body pt-0">
                            <summary>Ver por dia</summary>
                            <div class="table-responsive mt-2">
                                <table class="table table-sm align-middle mb-0 mp-table">
                                    <colgroup><col class="col-pct-20"><col class="col-pct-20"><col class="col-pct-20"><col class="col-pct-20"><col></colgroup>
                                    <thead><tr><th scope="col">Dia</th><th scope="col" class="text-end">Enviadas</th><th scope="col" class="text-end">Reprovadas</th><th scope="col" class="text-end">Aprov. c/ ressalvas</th><th scope="col" class="text-end">Aprov. s/ ressalvas</th></tr></thead>
                                    <tbody>
                                        @foreach ($snapshot['timeline'] as $row)
                                            <tr wire:key="gov-day-{{ $row['day'] }}">
                                                <td>{{ \Carbon\Carbon::parse($row['day'])->format('d/m/Y') }}</td>
                                                <td class="text-end">{{ $row['submitted'] }}</td>
                                                <td class="text-end">{{ $row['rejected'] }}</td>
                                                <td class="text-end">{{ $row['approved_with_remarks'] }}</td>
                                                <td class="text-end">{{ $row['approved_without_remarks'] }}</td>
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
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Tempos do ciclo</h3><div class="mp-panel-sub">Médias em horas corridas</div></div></div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 mp-table">
                            <colgroup><col><col class="col-pct-25"><col class="col-pct-25"></colgroup>
                            <thead><tr><th scope="col">Etapa</th><th scope="col" class="text-end">Média</th><th scope="col" class="text-end">Em dias</th></tr></thead>
                            <tbody>
                                <tr>
                                    <th scope="row" class="fw-semibold" title="Do envio da rodada até a decisão do analista (rodadas enviadas no período)">Envio → decisão</th>
                                    <td class="text-end">{{ $hours($s['avg_send_to_decision_hours']) }}</td>
                                    <td class="text-end text-muted">{{ $days($s['avg_send_to_decision_hours']) }}</td>
                                </tr>
                                <tr>
                                    <th scope="row" class="fw-semibold" title="Da reprovação até o desenhista reenviar a rodada seguinte">Reprovação → reenvio</th>
                                    <td class="text-end">{{ $hours($s['avg_reject_to_resubmit_hours']) }}</td>
                                    <td class="text-end text-muted">{{ $days($s['avg_reject_to_resubmit_hours']) }}</td>
                                </tr>
                                <tr>
                                    <th scope="row" class="fw-semibold" title="Do primeiro envio da produção até a decisão de cada rodada aprovada">1º envio → aprovação</th>
                                    <td class="text-end">{{ $hours($s['avg_until_approval_hours']) }}</td>
                                    <td class="text-end text-muted">{{ $days($s['avg_until_approval_hours']) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>

        <h2 class="mp-section-title">Custo revisado</h2>
        <div class="row g-3 mb-4">
            <div class="col-12 col-xl-7">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head">
                        <div><h3 class="mp-panel-title">Planejado × revisado</h3><div class="mp-panel-sub">Valor das ordens na 1ª rodada (planejado) e na última (revisado)</div></div>
                        <x-ops.badge :tone="$delta($c['net'])" :icon="$c['net'] > 0 ? 'ri-arrow-up-line' : ($c['net'] < 0 ? 'ri-arrow-down-line' : null)" :label="($c['net'] > 0 ? 'Aumento ' : ($c['net'] < 0 ? 'Economia ' : 'Sem variação ')) . $pct($c['net_pct'])" hint="Diferença líquida sobre o valor planejado" />
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 mp-table">
                            <colgroup><col class="col-pct-16"><col class="col-pct-28"><col class="col-pct-28"><col></colgroup>
                            <thead><tr><th scope="col">Custo</th><th scope="col" class="text-end">Planejado</th><th scope="col" class="text-end">Revisado</th><th scope="col" class="text-end">Diferença</th></tr></thead>
                            <tbody>
                                @foreach ([['Total', 'planned', 'revised', 'net'], ['Empresa', 'planned_company', 'revised_company', 'net_company'], ['Cliente', 'planned_client', 'revised_client', 'net_client']] as [$label, $planned, $revised, $net])
                                    <tr>
                                        <th scope="row" class="fw-semibold">{{ $label }}</th>
                                        <td class="text-end"><x-ops.money :value="$c[$planned]" /></td>
                                        <td class="text-end"><x-ops.money :value="$c[$revised]" /></td>
                                        <td class="text-end"><x-ops.money :value="$c[$net]" signed /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mp-panel-body d-flex flex-wrap gap-2">
                        <x-ops.badge tone="red" icon="ri-arrow-up-line" hint="Soma dos aumentos de valor entre a 1ª e a última rodada">Acréscimos <x-ops.money :value="$c['increase']" /></x-ops.badge>
                        <x-ops.badge tone="green" icon="ri-arrow-down-line" hint="Soma das reduções de valor entre a 1ª e a última rodada">Reduções <x-ops.money :value="$c['economy']" /></x-ops.badge>
                        <x-ops.badge tone="muted" icon="ri-equal-line" :label="$int($c['maintained']) . ' ordens sem alteração'" hint="Ordens reenviadas sem mudança de valor" />
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-5">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Planejado e revisado por quem paga</h3><div class="mp-panel-sub">Total, parte da empresa e parte do cliente</div></div></div>
                    <div class="mp-chart-wrap">
                        <div class="mp-chart" wire:ignore>
                            <canvas data-my-panel-chart="costs" data-config="{{ json_encode($charts['costs']) }}" role="img" aria-label="Barras de valor planejado e revisado: total, empresa e cliente"></canvas>
                        </div>
                        @if ($c['planned'] == 0 && $c['revised'] == 0)<div class="mp-chart-empty">Nenhuma ordem nas produções do recorte</div>@endif
                    </div>
                </section>
            </div>
        </div>

        <h2 class="mp-section-title">O que mais volta</h2>
        <div class="row g-3 mb-3">
            <div class="col-12 col-xl-4">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Por categoria</h3><div class="mp-panel-sub">Apontamentos nas rodadas das produções</div></div></div>
                    <div class="mp-panel-body">
                        <x-home.bar-list :rows="Charts::bars($snapshot['categories'], 'red', 'apont.')" caption="Apontamentos por categoria" :headers="['Categoria', 'Apontamentos', 'Participação']" empty="Nenhum apontamento no recorte." />
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-4">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Por subcategoria</h3><div class="mp-panel-sub">As 10 mais apontadas</div></div></div>
                    <div class="mp-panel-body">
                        <x-home.bar-list :rows="Charts::bars($snapshot['subcategories'], 'amber', 'apont.')" caption="Apontamentos por subcategoria" :headers="['Subcategoria', 'Apontamentos', 'Participação']" empty="Nenhum apontamento no recorte." />
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-4">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Origem do erro</h3><div class="mp-panel-sub">Itens apontados (pela quantidade)</div></div></div>
                    <div class="mp-chart-wrap">
                        <div class="mp-chart mp-chart-donut" wire:ignore>
                            <canvas data-my-panel-chart="origins" data-config="{{ json_encode($charts['origins']) }}" role="img" aria-label="Rosca: itens errados por origem (projeto, levantamento, ambos)"></canvas>
                        </div>
                        @if ($snapshot['origins'] === [])<div class="mp-chart-empty">Nenhum item apontado</div>@endif
                    </div>
                </section>
            </div>
        </div>
        <div class="row g-3 mb-4">
            <div class="col-12 col-xl-7">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head">
                        <div><h3 class="mp-panel-title">Itens mais apontados</h3><div class="mp-panel-sub">Os 15 primeiros; o Excel traz todos</div></div>
                        <span class="mp-pill">{{ $int(min(15, count($snapshot['items']))) }} de {{ $int(count($snapshot['items'])) }}</span>
                    </div>
                    @if ($snapshot['items'] === [])
                        <div class="mp-panel-body"><x-closure.empty-state icon="ri-checkbox-circle-line" title="Nenhum item apontado no recorte" /></div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 mp-table">
                                <colgroup><col class="col-pct-28"><col class="col-pct-28"><col><col class="col-pct-12"></colgroup>
                                <thead><tr><th scope="col">Categoria</th><th scope="col">Subcategoria</th><th scope="col">Item</th><th scope="col" class="text-end">Vezes</th></tr></thead>
                                <tbody>
                                    @foreach (array_slice($snapshot['items'], 0, 15) as $row)
                                        <tr wire:key="gov-item-{{ md5($row['category'] . $row['subcategory'] . $row['item']) }}">
                                            <td class="text-truncate" title="{{ $row['category'] }}">{{ $row['category'] }}</td>
                                            <td class="text-truncate" title="{{ $row['subcategory'] }}">{{ $row['subcategory'] }}</td>
                                            <td class="text-truncate fw-semibold" title="{{ $row['item'] }}">{{ $row['item'] }}</td>
                                            <td class="text-end">{{ $int($row['total']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>
            <div class="col-12 col-xl-5">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Obras com mais itens errados</h3><div class="mp-panel-sub">Itens nas rodadas reprovadas (15 primeiras)</div></div></div>
                    <div class="mp-panel-body">
                        <x-home.bar-list :rows="Charts::bars($snapshot['works'], 'red', 'itens', 15)" caption="Itens errados por obra" :headers="['Nota/OV', 'Itens', 'Participação']" empty="Nenhuma rodada reprovada com itens." />
                    </div>
                </section>
            </div>
        </div>

        <h2 class="mp-section-title">Desenhistas e empresas</h2>
        <div class="row g-3 mb-3">
            <div class="col-12 col-xl-7">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Desenhistas com mais itens errados</h3><div class="mp-panel-sub">Itens apontados (pela quantidade), os 10 primeiros</div></div></div>
                    <div class="mp-panel-body">
                        <x-home.bar-list :rows="Charts::bars($snapshot['user_errors'], 'blue', 'itens')" caption="Itens errados por desenhista" :headers="['Desenhista', 'Itens', 'Participação']" empty="Nenhum item apontado no recorte." />
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-5">
                <section class="mp-panel h-100">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Representatividade</h3><div class="mp-panel-sub">% dos itens errados por desenhista ({{ Data::SHARE_LIMIT }} primeiros + Outros)</div></div></div>
                    <div class="mp-chart-wrap">
                        <div class="mp-chart mp-chart-donut" wire:ignore>
                            <canvas data-my-panel-chart="share" data-config="{{ json_encode($charts['share']) }}" role="img" aria-label="Rosca: percentual dos itens errados por desenhista"></canvas>
                        </div>
                        @if ($snapshot['user_share'] === [])<div class="mp-chart-empty">Nenhum item apontado</div>@endif
                    </div>
                </section>
            </div>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-12">
                <section class="mp-panel">
                    <div class="mp-panel-head">
                        <div><h3 class="mp-panel-title">Percentual de erro por desenhista</h3><div class="mp-panel-sub">Rodadas enviadas no período; % de erro = reprovadas ÷ analisadas. Os 15 com maior % de erro; o Excel traz todos.</div></div>
                        <span class="mp-pill">{{ $int(min(15, count($snapshot['users']))) }} de {{ $int(count($snapshot['users'])) }}</span>
                    </div>
                    @if ($snapshot['users'] === [])
                        <div class="mp-panel-body"><x-closure.empty-state icon="ri-user-line" title="Nenhum desenhista no recorte" /></div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 mp-table">
                                <colgroup><col class="col-pct-22"><col class="col-pct-9"><col class="col-pct-9"><col class="col-pct-9"><col class="col-pct-9"><col></colgroup>
                                <thead><tr><th scope="col">Desenhista</th><th scope="col" class="text-end">Enviadas</th><th scope="col" class="text-end">Analisadas</th><th scope="col" class="text-end">Reprovadas</th><th scope="col" class="text-end">% erro</th><th scope="col">Principal erro</th></tr></thead>
                                <tbody>
                                    @foreach (array_slice($snapshot['users'], 0, 15) as $row)
                                        <tr wire:key="gov-user-{{ md5($row['user']) }}">
                                            <th scope="row" class="fw-semibold text-truncate" title="{{ $row['user'] }}">{{ $row['user'] }}</th>
                                            <td class="text-end">{{ $int($row['submitted']) }}</td>
                                            <td class="text-end">{{ $int($row['analyzed']) }}</td>
                                            <td class="text-end">{{ $int($row['rejected']) }}</td>
                                            <td class="text-end"><strong>{{ $pct($row['error_pct']) }}</strong></td>
                                            <td class="text-truncate" title="{{ $row['main_error'] }}">{{ $row['main_error'] ?? '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>
        </div>
        <div class="row g-3 mb-4">
            <div class="col-12">
                <section class="mp-panel">
                    <div class="mp-panel-head"><div><h3 class="mp-panel-title">Empresas: erros × análises</h3><div class="mp-panel-sub">Itens errados (todas as rodadas) e análises decididas no período (aprovadas e reprovadas)</div></div></div>
                    @if ($snapshot['companies'] === [])
                        <div class="mp-panel-body"><x-closure.empty-state icon="ri-building-line" title="Nenhum apontamento por empresa no recorte" /></div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 mp-table">
                                <colgroup><col class="col-pct-22"><col class="col-pct-10"><col class="col-pct-10"><col class="col-pct-12"><col></colgroup>
                                <thead><tr><th scope="col">Empresa</th><th scope="col" class="text-end">Itens errados</th><th scope="col" class="text-end">Análises</th><th scope="col" class="text-end">Itens por análise</th><th scope="col">Principal erro</th></tr></thead>
                                <tbody>
                                    @foreach ($snapshot['companies'] as $row)
                                        <tr wire:key="gov-company-{{ md5($row['company']) }}">
                                            <th scope="row" class="fw-semibold text-truncate" title="{{ $row['company'] }}">{{ $row['company'] }}</th>
                                            <td class="text-end">{{ $int($row['errors']) }}</td>
                                            <td class="text-end">{{ $int($row['analyses']) }}</td>
                                            <td class="text-end">{{ number_format($row['errors_per_analysis'], 2, ',', '.') }}</td>
                                            <td class="text-truncate" title="{{ $row['main_error'] }}">{{ $row['main_error'] ?? '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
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
