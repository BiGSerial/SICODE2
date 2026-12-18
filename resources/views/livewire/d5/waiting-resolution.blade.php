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
        :subtitle="'Onde cada D5 está (fornecedor, fiscalização ou medição), há quantos dias espera e quem a está segurando.' . ($isEngineer ? '' : ' Só as D5 das suas empresas.')">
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
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar D5, nota, motivo, codificação ou empreiteira" label="Buscar D5">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#d5MultiSearchModal" title="Busca em massa: cole vários números de D5 ou de nota" aria-label="Busca em massa">
                    <i class="ri-list-check-2" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="d5TypeNote" label="Tipo de nota" wire:model.live="type" :options="['' => 'Ambos', '1' => 'Nota', '2' => 'OV']" />

            @if ($profile->canFilterPassive())
                <x-ops.segmented name="d5PassiveMode" label="Meta ou passivo" wire:model.live="passiveMode" :options="['' => 'Meta + Passivo', 'meta' => 'Meta', 'passive' => 'Passivo']" />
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
                <select class="form-select form-select-sm w-auto" wire:model.live="periodColumn" aria-label="Período pela data de">
                    <option value="dispatch">Despacho</option>
                    <option value="completed">Conclusão</option>
                    <option value="both">Despacho ou conclusão</option>
                </select>
            @endif
            <input type="date" class="form-control form-control-sm ops-date-input" wire:model.lazy="periodFrom" aria-label="Período a partir de" title="A partir de">
            <input type="date" class="form-control form-control-sm ops-date-input" wire:model.lazy="periodTo" aria-label="Período até" title="Até">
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
                {{-- O título da tela já está no topo: aqui só a quantidade e a ordem. --}}
                <h2 class="mp-panel-title">{{ number_format($lists->total(), 0, ',', '.') }} D5{{ $profile->showsDashboard() ? ' nos filtros atuais' : '' }}</h2>
                <div class="mp-panel-sub">
                    {{ $tracking ? 'retorno da empreiteira mais antigo primeiro (sem retorno por último)' : 'despacho mais antigo primeiro' }}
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
                {{-- Gramática da linha (docs/PADRAO_LISTAS_OPERACIONAIS.md §4.1, decisão em docs/decisoes/LISTA_GRAMATICA_DA_LINHA.md): no máximo
                     duas linhas por célula, pares que se leem juntos na mesma coluna, um selo forte por célula, nada repetido. O Excel não muda. --}}
                <table class="table ops-table">
                    <colgroup>
                        <col style="width: 40px">
                        <col style="width: 170px">
                        @if ($tracking)
                            <col style="width: 130px">
                            <col style="width: 130px">
                        @endif
                        <col style="width: {{ $tracking ? 230 : 360 }}px">
                        <col style="width: {{ $tracking ? 140 : 150 }}px">
                        @if ($tracking)
                            <col style="width: 190px">
                            <col style="width: 180px">
                        @endif
                        <col style="width: 104px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th><input class="form-check-input" type="checkbox" :checked="pageChecked()" @change="togglePage($event.target.checked)" aria-label="Marcar todas as D5 da página"></th>
                            <th class="is-left">D5 · Nota</th>
                            @if ($tracking)
                                <th class="is-left">Informe</th>
                                <th class="is-left">Ordens</th>
                            @endif
                            <th class="is-left">Empreiteira · Motivo</th>
                            <th class="is-left">{{ $tracking ? 'Despacho · Retorno' : 'Despacho' }}</th>
                            @if ($tracking)
                            <th class="is-left" title="Etapa da D5 e o tempo nela: com a parceira, desde o despacho; devolvida, desde a devolução, com a data prevista ({{ $forecastRule }}; previsão, não prazo regulatório)">Etapa · Tempo</th>
                            <th class="is-left">Responsável</th>
                            @endif
                            <th><span class="visually-hidden">Ação</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php
                                $informes = collect($row['informes'] ?? []);
                                $orders   = $informes->pluck('orders')->flatten()->filter()->unique()->values();
                                $informed = optional($informes->firstWhere('showDate', true))['informedAt'] ?? null;
                                $time     = ! $tracking || $row['finalized'] ? null : ($row['forecast']
                                    ? ['days' => $row['forecast']['elapsed'], 'tone' => $row['forecast']['tone'], 'text' => 'prev. ' . \Carbon\Carbon::parse($row['forecast']['at'])->format('d/m/Y'), 'hint' => $row['forecast']['hint']]
                                    : ['days' => $row['sinceDays'], 'tone' => $row['withPartner'] ? $row['sinceTone'] : 'muted', 'text' => $row['withPartner'] ? 'desde o despacho' : 'sem previsão',
                                       'hint' => $row['withPartner'] ? 'Com a parceira desde o despacho; a previsão começa quando ela devolver a D5.' : 'Sem data de devolução: não há como prever a resolução.']);
                                $assignee = $row['assignee'];
                            @endphp
                            <tr wire:key="d5-{{ $row['id'] }}">
                                <td><input class="form-check-input" type="checkbox" data-ops-row value="{{ $row['id'] }}" wire:model="selected" @change="recount()" aria-label="Selecionar a D5 {{ $row['d5'] }}"></td>

                                {{-- D5 em cima (o tom diz o ciclo), a nota embaixo com a rubrica. --}}
                                <td class="is-left">
                                    <div class="ops-cell">
                                        <span class="ops-cell-main ops-note-line">
                                            <x-ops.copy :value="$row['d5']" label="D5" />
                                            <x-ops.badge class="ops-note-badge" :tone="$row['d5Tone']" :hint="$row['d5Hint']"><strong>D5</strong> {{ $row['d5'] }}</x-ops.badge>
                                            @if ($row['passive'])
                                                <x-ops.badge sm tone="amber" label="Passivo" hint="Registro passivo: não conta como meta atual" />
                                            @endif
                                            @if (! $tracking && $row['supervised'])
                                                <x-ops.badge sm tone="green" label="Fiscalizada" hint="A fiscalização já aprovou esta D5" />
                                            @endif
                                        </span>
                                        <span class="ops-cell-sub ops-note-line" title="Nota {{ $row['note'] }}{{ $row['rubrica'] ? ' · ' . $row['rubrica'] : '' }}">
                                            <x-ops.copy :value="$row['note']" label="Nota/OV" />
                                            <strong class="ops-cell-strong">{{ $row['note'] ?? '—' }}</strong>{{ $row['rubrica'] ? ' · ' . $row['rubrica'] : '' }}
                                        </span>
                                    </div>
                                </td>

                                @if ($tracking)
                                {{-- Etiqueta do informe e a data de entrega; as ordens têm coluna própria (carimbo não se mistura com ordem). --}}
                                <td class="is-left">
                                    @if ($informes->isEmpty())
                                        <x-ops.cell muted />
                                    @else
                                        <x-ops.cell :sub="$informed ? \Carbon\Carbon::parse($informed)->format('d/m/Y H:i') : null">
                                            @foreach ($informes as $informe)
                                                <x-ops.informe-tag :id="$informe['report']" :scopes="[$informe['scope']]" compact inline />
                                            @endforeach
                                        </x-ops.cell>
                                    @endif
                                </td>

                                {{-- Primeira ordem em cima, as demais embaixo (todas no title). --}}
                                <td class="is-left">
                                    <x-ops.cell :title="$orders->implode(', ')" :sub="$orders->count() > 1 ? $orders->slice(1)->implode(', ') : null" :muted="$orders->isEmpty()">{{ $orders->first() }}</x-ops.cell>
                                </td>
                                @endif

                                <td class="is-left">
                                    <x-ops.cell :title="$row['company']" :muted="! $row['company']"
                                        :sub="trim(($row['reason'] ?: '—') . ($row['codify'] ? ' · ' . $row['codify'] : ''))">{{ $row['company'] }}</x-ops.cell>
                                </td>

                                @if ($tracking)
                                {{-- Duas datas com rótulo curto; a hora fica no title. --}}
                                <td class="is-left">
                                    <div class="ops-cell ops-dates">
                                        <span class="ops-cell-main" @if ($row['dispatchAt']) title="Despachada para a empreiteira em {{ \Carbon\Carbon::parse($row['dispatchAt'])->format('d/m/Y H:i') }}" @endif>
                                            <small>Desp.</small> {{ $row['dispatchAt'] ? \Carbon\Carbon::parse($row['dispatchAt'])->format('d/m/Y') : '—' }}
                                        </span>
                                        <span class="ops-cell-sub" @if ($row['completedAt']) title="Concluída pela empreiteira em {{ \Carbon\Carbon::parse($row['completedAt'])->format('d/m/Y H:i') }}" @endif>
                                            <small>Ret.</small> {{ $row['completedAt'] ? \Carbon\Carbon::parse($row['completedAt'])->format('d/m/Y') : '—' }}
                                        </span>
                                    </div>
                                </td>
                                @else
                                    <td class="is-left"><x-ops.date :date="$row['dispatchAt']" :tone="$row['sinceTone']" :since="$row['sinceDays']" :hint="$row['sinceHint']" /></td>
                                @endif

                                @if ($tracking)
                                {{-- Etapa (selo) e, embaixo, há quanto tempo está nela, na cor do prazo. O status só quando diz algo além da etapa. --}}
                                <td class="is-left">
                                    <div class="ops-cell">
                                        <span class="ops-cell-main is-row">
                                            <x-ops.badge :tone="$row['finalized'] ? 'green' : $row['stageTone']" :label="$row['finalized'] ? 'Finalizada' : $row['stageLabel']" :hint="'Etapa da D5. Status: ' . $row['status']" />
                                            @if ($row['statusNote'])
                                                <span class="ops-cell-note" title="Status atual (o mesmo da consulta do informe)">{{ $row['statusNote'] }}</span>
                                            @endif
                                        </span>
                                        @if ($time)
                                            <span class="ops-cell-sub" title="{{ $time['hint'] }}">
                                                <x-ops.state :tone="$time['tone']"><strong>{{ $time['days'] === null ? '—' : \App\Support\Ops\DateLabel::since((int) $time['days']) }}</strong> · {{ $time['text'] }}</x-ops.state>
                                            </span>
                                        @endif
                                    </div>
                                </td>

                                <td class="is-left">
                                    @if ($assignee['has'])
                                        <x-ops.cell :title="$assignee['name'] . ($assignee['company'] ? ' · ' . $assignee['company'] : '')">
                                            {{ $assignee['name'] }}
                                            <x-slot:sub>@include('livewire.d5.partials.assignee-state', ['assignee' => $assignee]){{ $assignee['company'] ? ' · ' . $assignee['company'] : '' }}</x-slot:sub>
                                        </x-ops.cell>
                                    @else
                                        <x-ops.cell>@include('livewire.d5.partials.assignee-state', ['assignee' => $assignee])</x-ops.cell>
                                    @endif
                                </td>
                                @endif

                                <td class="is-right">
                                    <button type="button" class="btn btn-primary btn-sm ops-action" wire:click="$dispatchTo('components.d5.d5details', 'openD5Details', [{{ $row['noteId'] }}, {{ $row['id'] }}])" title="Ver os detalhes e as evidências desta D5">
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
                    <textarea class="form-control" id="d5AdvanceSearch" rows="10" wire:model="advanceSearch" placeholder="Cole aqui as D5 ou notas"></textarea>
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
