@php
    $isEngineer = $profile->isEngineer();
    $tracking   = $profile->showsTracking();
    $stageLabels = \App\Services\Engineers\D5ConsultAnalytics::STAGE_LABELS;
    $title       = $profile->showsDashboard() ? 'Consulta geral D5' : 'D5 aguardando resolução';
    $forecastRule = app(\App\Services\D5\WaitingResolution\D5ResolutionForecast::class)->ruleText();
@endphp

{{-- NOTAS D5 AGUARDANDO RESOLUÇÃO — Responsável (perfil `responsible`) e Engenharia (perfil `engineer`; na Consulta geral D5, com o painel).
     Lista operacional: docs/PADRAO_LISTAS_OPERACIONAIS.md. O que cada perfil vê/faz vem de App\Services\D5\WaitingResolution\D5ResolutionProfile. --}}
<div class="closure-dash my-panel ops-list" x-data="opsSelection()">

    <x-ops.hero
        :eyebrow="$isEngineer ? ($profile->showsDashboard() ? 'Engenharia · Acompanhamento de D5' : 'Engenharia · Notas D5') : 'Responsável · Notas D5'"
        :title="$title"
        :subtitle="$isEngineer
            ? 'Onde cada D5 está (fornecedor, fiscalização ou medição), há quantos dias espera e quem a está segurando.'
            : 'D5 que a empreiteira ainda não concluiu, das mais antigas para as mais novas. A cor mostra há quantos dias cada uma foi despachada.'">
        <div class="d-flex flex-wrap gap-2 justify-content-end">
            @if ($profile->showsDashboard())
                <a href="#d5-lista" class="btn btn-light btn-sm btn-dash"><i class="ri-list-check-2" aria-hidden="true"></i> Ir para a lista</a>
            @elseif ($isEngineer)
                <a href="{{ route('reports.consulta_d5') }}" class="btn btn-light btn-sm btn-dash" title="Cartões e gráficos de todas as D5, também as finalizadas">
                    <i class="ri-bar-chart-box-line" aria-hidden="true"></i> Painel de D5
                </a>
            @endif
            @if ($profile->canExport())
                <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="exportToExcel" wire:loading.attr="disabled" wire:target="exportToExcel" title="Excel da lista, nos filtros atuais">
                    <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
                </button>
            @endif
        </div>
    </x-ops.hero>

    <section class="ops-toolbar" aria-label="Busca e filtros das D5">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.debounce.500ms="search" placeholder="Buscar D5, nota, motivo, codificação ou empreiteira" label="Buscar D5">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#d5MultiSearchModal" title="Busca em massa: cole vários números de D5 ou de nota" aria-label="Busca em massa">
                    <i class="ri-list-check-2" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="d5TypeNote" label="Tipo de nota" wire:model="type" :options="['' => 'Ambos', '1' => 'Nota', '2' => 'OV']" />

            @if ($profile->canFilterPassive())
                <x-ops.segmented name="d5PassiveMode" label="Meta ou passivo" wire:model="passiveMode" :options="['' => 'Meta + Passivo', 'meta' => 'Meta', 'passive' => 'Passivo']" />
            @endif

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar tudo</button>
            @endif
        </div>

        @if ($profile->stages())
            <div class="ops-toolbar-row">
                <span class="ops-toolbar-label">Etapa</span>
                <div class="ops-segmented flex-wrap" role="group" aria-label="Etapa da D5">
                    @foreach (['' => 'Todas'] + array_intersect_key($stageLabels, array_flip($profile->stages())) as $stageKey => $stageLabel)
                        <button type="button" wire:key="stage-{{ $stageKey ?: 'all' }}" class="ops-segmented-item {{ (string) $statusFilter === (string) $stageKey ? 'is-active' : '' }}"
                            wire:click="setStage('{{ $stageKey }}')" aria-pressed="{{ (string) $statusFilter === (string) $stageKey ? 'true' : 'false' }}">
                            {{ $stageLabel }} <span class="ops-segmented-count">{{ number_format($stageCounts[$stageKey] ?? 0, 0, ',', '.') }}</span>
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Período</span>
            @if ($profile->canChoosePeriodColumn())
                <select class="form-select form-select-sm w-auto" wire:model="periodColumn" aria-label="Período pela data de">
                    <option value="dispatch">Despacho</option>
                    <option value="completed">Conclusão</option>
                    <option value="both">Despacho ou conclusão</option>
                </select>
            @endif
            <input type="date" class="form-control form-control-sm ops-date-input" wire:model.lazy="periodFrom" aria-label="{{ $isEngineer ? 'Período a partir de' : 'Despachada a partir de' }}" title="{{ $isEngineer ? 'A partir de' : 'Despachada a partir de' }}">
            <input type="date" class="form-control form-control-sm ops-date-input" wire:model.lazy="periodTo" aria-label="{{ $isEngineer ? 'Período até' : 'Despachada até' }}" title="{{ $isEngineer ? 'Até' : 'Despachada até' }}">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>

        @if ($this->hasListFilters() || $multiSearch)
            <div class="ops-toolbar-row">
                @if ($multiSearch)
                    <span class="ops-chip" wire:key="chip-multi">
                        <span><strong>Busca em massa:</strong> {{ count($multiSearch) }} {{ count($multiSearch) === 1 ? 'termo' : 'termos' }}</span>
                        <button type="button" class="btn-close" aria-label="Remover a busca em massa" wire:click="clearSearch"></button>
                    </span>
                @endif
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif
    </section>

    @if ($profile->showsDashboard())
        @include('livewire.d5.partials.consult-dashboard')
        <h2 class="mp-section-title" id="d5-lista">Lista de D5</h2>
    @endif

    <section class="mp-panel" aria-label="{{ $title }}">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">{{ $profile->showsDashboard() ? 'D5 nos filtros atuais' : $title }}</h2>
                <div class="mp-panel-sub">
                    {{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'registro' : 'registros' }}
                    · {{ $tracking ? 'retorno da empreiteira mais antigo primeiro (sem retorno por último). "Tempo": dias desde a devolução da D5 e a data prevista de resolução (' . $forecastRule . ' contados da devolução; previsão, não prazo regulatório)' : 'despacho mais antigo primeiro' }}
                </div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="$tracking ? 12 : 7" />

        @if ($rows->isEmpty())
            <div class="mp-panel-body" wire:loading.delay.class="d-none">
                <x-closure.empty-state icon="ri-inbox-line"
                    :title="$hasCriteria || $statusFilter !== '' ? 'Nenhuma D5 para os filtros escolhidos' : 'Nenhuma D5 aguardando resolução'"
                    :text="$hasCriteria || $statusFilter !== '' ? 'Ajuste ou limpe os filtros (ou troque a etapa) para ver mais D5.' : 'Quando uma D5 for despachada para a empreiteira, ela aparece aqui.'" />
                @if ($hasCriteria)
                    <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                @endif
            </div>
        @else
            <div class="ops-table-wrap" wire:loading.delay.class="d-none">
                <table class="table ops-table">
                    @if ($tracking)
                        <colgroup>
                            <col style="width: 38px">
                            <col style="width: 120px">
                            <col style="width: 116px">
                            <col style="width: 110px">
                            <col style="width: 100px">
                            <col style="width: 130px">
                            <col style="width: 150px">
                            <col style="width: 96px">
                            <col style="width: 96px">
                            <col style="width: 100px">
                            <col style="width: 150px">
                            <col style="width: 150px">
                            <col style="width: 96px">
                        </colgroup>
                    @else
                        <colgroup>
                            <col style="width: 38px">
                            <col style="width: 140px">
                            <col style="width: 140px">
                            <col style="width: 220px">
                            <col style="width: 320px">
                            <col style="width: 130px">
                            <col style="width: 110px">
                        </colgroup>
                    @endif
                    <thead>
                        <tr>
                            <th><input class="form-check-input" type="checkbox" :checked="pageChecked()" @change="togglePage($event.target.checked)" aria-label="Marcar todas as D5 da página"></th>
                            <th>Nota D5</th>
                            <th>Nota</th>
                            @if ($tracking)
                                <th>Informe</th>
                                <th>Ordens</th>
                            @endif
                            <th class="is-left">Empreiteira</th>
                            <th class="is-left">Motivo</th>
                            <th>Despacho</th>
                            @if ($tracking)
                                <th>Retorno</th>
                                <th title="Tempo decorrido e data prevista de resolução (previsão, não prazo regulatório)">Tempo</th>
                                <th>Etapa</th>
                                <th class="is-left">Responsável</th>
                            @endif
                            <th><span class="visually-hidden">Ação</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="d5-{{ $row['id'] }}">
                                <td>
                                    <input class="form-check-input" type="checkbox" data-ops-row value="{{ $row['id'] }}" wire:model.defer="selected" @change="recount()" aria-label="Selecionar a D5 {{ $row['d5'] }}">
                                </td>

                                <td>
                                    <x-ops.note :note="$row['d5']" kind="d5" :tone="$row['d5Tone']" :hint="$row['d5Hint']">
                                        @if ($row['passive'])
                                            <x-ops.badge sm tone="amber" label="Passivo" hint="Registro passivo: não conta como meta atual" />
                                        @endif
                                        @if (!$tracking && $row['supervised'])
                                            <x-ops.badge sm tone="green" label="Fiscalizada" hint="A fiscalização já aprovou esta D5" />
                                        @endif
                                        @if ($tracking && ($row['cycle'] ?? 1) === 2)
                                            <x-ops.badge sm tone="green" label="Ciclo 2" hint="Retorno de D5: concluída e aprovada pela fiscalização" />
                                        @endif
                                    </x-ops.note>
                                </td>

                                <td><x-ops.note :note="$row['note'] ?? '—'" :sub="$row['rubrica']" /></td>

                                @if ($tracking)
                                    <td>
                                        @forelse ($row['informes'] as $informe)
                                            <div class="ops-cell-stack is-center mb-1">
                                                <x-ops.informe-tag :id="$informe['report']" :scopes="[$informe['scope']]" compact />
                                                @if ($informe['showDate'])
                                                    <x-ops.date :date="$informe['informedAt']" time hint="Data de entrega do informe" />
                                                @endif
                                            </div>
                                        @empty
                                            <span class="ops-empty">—</span>
                                        @endforelse
                                    </td>
                                    <td>
                                        {{-- Ordens do informe, uma linha por etiqueta: cada escopo (Rede/Ligação) só com as suas. --}}
                                        @forelse ($row['informes'] as $informe)
                                            <span class="ops-sub d-block text-break mb-1">{{ $informe['orders'] ? implode(', ', $informe['orders']) : '—' }}</span>
                                        @empty
                                            <span class="ops-empty">—</span>
                                        @endforelse
                                    </td>
                                @endif

                                <td class="is-left">
                                    <span class="fw-semibold d-block text-truncate" title="{{ $row['company'] }}">{{ $row['company'] ?: '—' }}</span>
                                </td>

                                <td class="is-left">
                                    <span class="d-block text-truncate" title="{{ $row['reason'] }}">{{ $row['reason'] ?: '—' }}</span>
                                    <span class="ops-sub d-block text-truncate" title="Codificação {{ $row['codify'] }}">{{ $row['codify'] ? 'Cód. ' . $row['codify'] : '—' }}</span>
                                </td>

                                @if ($tracking)
                                    <td><x-ops.date :date="$row['dispatchAt']" time hint="Quando a D5 foi despachada para a empreiteira" /></td>
                                    <td><x-ops.date :date="$row['completedAt']" time hint="Quando a empreiteira concluiu a D5" /></td>
                                    <td>
                                        @if ($row['finalized'])
                                            <x-ops.badge tone="green" icon="ri-check-line" label="Finalizada" hint="D5 finalizada" />
                                        @elseif ($row['forecast'])
                                            <x-ops.forecast-tag :elapsed="$row['forecast']['elapsed']" :at="$row['forecast']['at']" :tone="$row['forecast']['tone']" :hint="$row['forecast']['hint']" />
                                        @elseif ($row['withPartner'])
                                            <x-ops.forecast-tag :elapsed="$row['sinceDays']" :tone="$row['sinceTone']" note="com a parceira"
                                                :hint="'Com a parceira desde o despacho. A previsão de resolução começa a contar quando a parceira devolver a D5 (' . $forecastRule . ', pelo prazo total do processo pós-obra).'" />
                                        @else
                                            <x-ops.forecast-tag :elapsed="$row['sinceDays']" note="sem previsão" hint="Sem data de devolução da D5 pela parceira: não há como prever a resolução." />
                                        @endif
                                    </td>
                                    <td>
                                        <div class="ops-cell-stack is-center">
                                            <x-ops.badge :tone="$row['stageTone']" :label="$row['stageLabel']" hint="Etapa da D5: fornecedor, fiscalização ou medição" />
                                            <x-ops.badge sm :tone="$row['statusTone']" :label="$row['status']" hint="Status atual (o mesmo da consulta do informe)" />
                                        </div>
                                    </td>
                                    <td class="is-left">
                                        @if ($row['assignee']['has'])
                                            <span class="fw-semibold d-block text-truncate" title="{{ $row['assignee']['name'] }}">{{ $row['assignee']['name'] }}</span>
                                            <span class="ops-sub d-block text-truncate">{{ $row['assignee']['company'] ?: '—' }}</span>
                                        @else
                                            <span class="ops-empty d-block">—</span>
                                        @endif
                                        @if ($row['assignee']['productionId'] ?? null)
                                            <x-ops.badge sm class="ops-clickable" :tone="$row['assignee']['tone']" :label="$row['assignee']['status']"
                                                hint="Clique para ver o histórico de status (quando mudou, quem registrou e o motivo, ex.: da pausa)"
                                                wire:click="$emitTo('components.status.show-status', 'showStatus', {{ $row['assignee']['productionId'] }}, {{ $row['assignee']['productionStatus'] }})" />
                                        @else
                                            <x-ops.badge sm :tone="$row['assignee']['tone']" :label="$row['assignee']['status']" hint="Situação da atividade de quem segura a D5 nesta etapa" />
                                        @endif
                                    </td>
                                @else
                                    <td><x-ops.date :date="$row['dispatchAt']" :tone="$row['sinceTone']" :since="$row['sinceDays']" :hint="$row['sinceHint']" /></td>
                                @endif

                                <td>
                                    <button type="button" class="btn btn-primary btn-sm ops-action" wire:click="$emitTo('components.d5.d5details', 'openD5Details', {{ $row['noteId'] }}, {{ $row['id'] }})" title="Ver os detalhes e as evidências desta D5">
                                        <i class="ri-eye-line" aria-hidden="true"></i> Ver D5
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <x-ops.pager :paginator="$lists" :per-page="$perPage" :sizes="$this->perPageSizes()" />
    </section>

    <div wire:ignore>
        <x-ops.selection-bar>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="copySelected"><i class="ri-file-copy-line" aria-hidden="true"></i> Copiar selecionadas</button>
        </x-ops.selection-bar>
    </div>

    {{-- Busca em massa --}}
    <div wire:ignore.self class="modal fade ops-modal" id="d5MultiSearchModal" tabindex="-1" aria-labelledby="d5MultiSearchTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Busca em massa</span>
                        <h5 class="modal-title" id="d5MultiSearchTitle">Números de D5 ou de nota</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <p class="ops-modal-note">Cole um número por linha, ou separe por vírgula. A busca respeita a etapa e os filtros da lista.</p>
                    <label class="form-label" for="d5AdvanceSearch">Números</label>
                    <textarea class="form-control" id="d5AdvanceSearch" rows="10" wire:model.defer="advanceSearch" placeholder="Cole aqui as D5 ou notas"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary btn-dash" wire:click="buscarMulti" data-bs-dismiss="modal"><i class="ri-search-line" aria-hidden="true"></i> Buscar</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Detalhe da D5 (componente próprio, aberto pelo "Ver D5" de cada linha) --}}
    @livewire('components.d5.d5details', key('d5-resolution-details'))

    {{-- Histórico de status da atividade (selo de status na coluna Responsável) --}}
    @livewire('components.status.show-status', key('d5-resolution-status'))
</div>
