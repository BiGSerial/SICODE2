@php
    use App\Custom\Notestatus;
    use App\Support\Ops\Tone;

    $hasCriteria = $this->hasListFilters() || filled($search) || filled($note_type) || !empty($multiSearch);
    $statusFilter = $this->filterValues('status');
    $totalOpen = array_sum($statusCounts);
    $contractUser = (bool) auth()->user()?->contract;
@endphp

{{-- LISTA DE CONTROLE (acompanha o que já foi despachado). Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md §10.
     Não confundir com a lista operacional (Lista para Publicação), onde se despacha. --}}
<div class="closure-dash my-panel ops-list ops-control" x-data="opsSelection()">

    <x-ops.hero
        class="ops-hero--control"
        :eyebrow="'Controle · ' . $service->service"
        :title="'Controle de ' . mb_strtolower($service->service)"
        subtitle="Acompanhamento do que já foi despachado: quem está com cada nota, há quantos dias e como está o prazo."
        :updated-at="null">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            <span class="ops-mode-pill" title="Esta é uma lista de controle: aqui não se despacha, só se acompanha e se corrige."><i class="ri-radar-line" aria-hidden="true"></i> Lista de controle</span>
            <a class="btn btn-light btn-sm btn-dash" href="{{ $mainRoute }}"><i class="ri-arrow-left-right-line" aria-hidden="true"></i> Ir para a Lista para {{ $service->service }}</a>
        </div>
    </x-ops.hero>

    {{-- Painel de situação (discreto): os cartões de status são filtros. --}}
    <section class="ops-stats" aria-label="Situação do controle">
        <x-ops.stat tone="teal" label="Em controle" :value="number_format($totalOpen, 0, ',', '.')" icon="ri-stack-line" :active="false" disabled />
        @foreach ([1, 2, 4, 5] as $st)
            <x-ops.stat :tone="Tone::forProductionStatus($st)" :label="Notestatus::status($st)->status" :value="number_format($statusCounts[$st] ?? 0, 0, ',', '.')"
                :icon="Notestatus::status($st)->icon" :active="in_array((string) $st, $statusFilter, true)" wire:click.prevent="toggleStatus({{ $st }})" wire:key="stat-{{ $st }}"
                :title="'Filtrar por ' . Notestatus::status($st)->status" />
        @endforeach
    </section>

    <section class="ops-toolbar" aria-label="Filtros do controle">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar nota, material, rubrica…" label="Buscar no controle">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#buscar_multi" title="Buscar várias notas de uma vez" aria-label="Buscar várias notas de uma vez">
                    <i class="ri-list-check-2" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="controlNoteType" label="Tipo de nota" wire:model.live="note_type" :options="['1' => 'Nota', '2' => 'OV', '' => 'Ambos']" />

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>

        @if ($this->hasListFilters())
            <div class="ops-toolbar-row">
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Controle de {{ $service->service }}">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Controle de {{ mb_strtolower($service->service) }}</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'registro' : 'registros' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="mp-pill" wire:loading.delay>Atualizando…</span>
                @include('livewire.dispatchs.publication.partials.stack-mass-actions')
                <button type="button" class="btn btn-sm btn-outline-primary btn-dash" wire:click.prevent="export_excel" wire:loading.attr="disabled" wire:target="export_excel">
                    <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
                </button>
            </div>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="9" />

        @if ($rows->isEmpty())
            <div class="mp-panel-body">
                <x-closure.empty-state
                    :title="$hasCriteria ? 'Nenhum registro para os filtros escolhidos' : 'Nada em controle no momento'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais registros.' : 'Quando uma nota for despachada, ela passa a ser acompanhada aqui.'"
                    icon="ri-radar-line" />
                @if ($hasCriteria)
                    <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                @endif
            </div>
        @else
            <div class="ops-table-wrap" wire:loading.delay.class="d-none">
                <table class="table ops-table">
                    <colgroup>
                        @foreach ([38, 64, 176, 64, 112, 130, 104, 140, 120, 96, 96, 104, 120, 52] as $w)
                            <col style="width: {{ $w }}px">
                        @endforeach
                    </colgroup>
                    <thead>
                        <tr>
                            <th><input class="form-check-input" type="checkbox" wire:model.live="selectAll" wire:click="setSelectAll()" @checked($this->checkAllSelect($lists)) aria-label="Selecionar todas as linhas da página"></th>
                            <th>Tipo</th>
                            <th class="is-left">Nota · rubrica</th>
                            <th>Inf. digitação</th>
                            <th>Ordem</th>
                            <th class="is-left">Material</th>
                            <th>Município</th>
                            <th class="is-left">Empresa</th>
                            <th class="is-left">Responsável</th>
                            <th>Despachado</th>
                            <th>Atribuído</th>
                            <th>Vencimento</th>
                            <th>Status</th>
                            <th><span class="visually-hidden">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="line-{{ $row['id'] }}" @class(['ops-row-priority' => $row['priority'], 'ops-row-' . ($sapByProduction[$row['id']]['state'] ?? '') => isset($sapByProduction[$row['id']])])>
                                <td><input class="form-check-input" type="checkbox" data-ops-row value="{{ $row['id'] }}" wire:model="selected" aria-label="Selecionar {{ $row['note'] }}" @change="recount()"></td>

                                <td>
                                    <x-ops.informe-tag :id="$row['workReportId'] ?? ($canceledByProduction[$row['id']]['id'] ?? null)" :canceled="isset($canceledByProduction[$row['id']])" :scopes="collect($row['scopes'])->map(fn ($sc) => $sc + ['hint' => $sc['publishable'] ? 'Escopo publicável' : 'Escopo do informe final'])->all()" compact />
                                </td>

                                <td>
                                    @if ($row['ri'])
                                        <x-ops.note :note="$row['note']" :sub="$row['rubrica'] ?: null" kind="ri" tone="blue" hint="Retorno Interno – clique para ver"
                                            wire:click.prevent="$dispatchTo('dispatchs.common.reclaim-info', 'getInfoByProduction', [{{ $row['id'] }}])">
                                            @include('livewire.dispatchs.publication.partials.stack-note-tags')
                                        </x-ops.note>
                                    @else
                                        <x-ops.note :note="$row['note']" :sub="$row['rubrica'] ?: null">
                                            @include('livewire.dispatchs.publication.partials.stack-note-tags')
                                            @if (isset($legalNoteIds[$row['noteId']]))
                                                <x-legal.note-demand-tags :note-id="$row['noteId']" :row-key="'dispatchs-publication-' . $row['id']" />
                                            @endif
                                        </x-ops.note>
                                    @endif
                                </td>

                                <td>
                                    @if ($row['ramalOnly'])
                                        <x-ops.badge sm tone="amber" icon="ri-alert-line" label="Só SMC" hint="Há informe de digitação (SMC), mas ainda não há informe final" />
                                    @else
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>

                                <td><div class="ops-cell-stack is-center">@forelse ($row['orders'] as $ordem)<span class="fw-semibold">{{ $ordem }}</span>@empty<span class="ops-empty">—</span>@endforelse</div></td>

                                <td class="is-left"><span class="d-block text-truncate" title="{{ $row['material'] }}">{{ $row['material'] ?: '—' }}</span></td>
                                <td>{{ $row['city'] ?: '—' }}</td>

                                <td class="is-left"><span class="fw-semibold d-block text-truncate" title="{{ $row['company'] }}">{{ $row['company'] ?: '—' }}</span></td>

                                <td class="is-left"><span class="fw-semibold d-block text-truncate"><x-user.status-name :user="$row['user']" /></span></td>

                                <td><x-ops.age :date="$row['dispatchAt']" :days="$row['dispatchDays']" rule="dispatch" /></td>
                                <td><x-ops.age :date="$row['attAt']" :days="$row['attDays']" rule="assigned" /></td>

                                <td><x-ops.date :date="$row['dueAt']" :tone="$row['dueTone']" :sub="\App\Support\Ops\ControlAge::remainingLabel($row['dueDays'])" :hint="\App\Support\Ops\Deadline::remainingText($row['dueDays']) . ' (verde acima de 15 dias, âmbar até 15, vermelho vencido)'" /></td>

                                <td>
                                    @if ($row['inReview'])
                                        <x-ops.badge tone="teal" label="Informe em revisão" hint="O informe foi rejeitado e está em revisão" />
                                    @else
                                        <x-ops.badge class="ops-clickable" :tone="Tone::forProductionStatus($row['status'])" :label="Notestatus::status($row['status'])->status" hint="Clique para ver o histórico de status"
                                            wire:click="$dispatchTo('components.status.show-status', 'showStatus', [{{ $row['id'] }}, {{ $row['status'] }}])" />
                                        <x-ops.sap-control-badge :sap="$sapByProduction[$row['id']] ?? null" class="mt-1" />
                                    @endif
                                </td>

                                <td>
                                    <div class="dropdown ops-row-actions">
                                        <button class="btn btn-outline-secondary btn-sm ops-row-menu dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Ações da linha"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            @if (!$row['block'])
                                                @if (!$row['completed'])
                                                    @if (!$row['priority'])
                                                        <li><a class="dropdown-item" href="#" wire:click.prevent="$dispatch('setPriority', ['{{ $row['id'] }}'])"><i class="ri-alert-fill text-danger align-middle"></i> Priorizar</a></li>
                                                    @else
                                                        <li><a class="dropdown-item" href="#" wire:click.prevent="$dispatch('removePriority', ['{{ $row['id'] }}'])"><i class="ri-alert-line text-success align-middle"></i> Remover prioridade</a></li>
                                                        <li><a class="dropdown-item" href="#" wire:click.prevent="$dispatchTo('components.modal.priority', 'infoPriority', [{{ $row['id'] }}])"><i class="ri-file-info-line text-primary align-middle"></i> Ver prioridade</a></li>
                                                    @endif
                                                @endif
                                                @if ($row['ri'])
                                                    <li><a class="dropdown-item" href="#" wire:click.prevent="$dispatchTo('dispatchs.common.reclaim-info', 'getInfoByProduction', [{{ $row['id'] }}])"><i class="ri-loop-left-line text-primary align-middle"></i> Ver Retorno Interno</a></li>
                                                @endif
                                                @if (!$row['completed'] && $row['hasUser'])
                                                    <li><a class="dropdown-item" href="#" wire:click.prevent="$dispatchTo('production.actions.to-assign', 'toAssign', [{{ $row['id'] }}])"><i class="ri-user-unfollow-line text-danger align-middle"></i> Desatribuir</a></li>
                                                @elseif (!$row['hasUser'])
                                                    <li><a class="dropdown-item" href="#" wire:click.prevent="$dispatchTo('production.actions.to-assign', 'toAssign', [{{ $row['id'] }}])"><i class="ri-user-add-fill text-primary align-middle"></i> Atribuir</a></li>
                                                @else
                                                    <li><a class="dropdown-item" href="#" wire:click.prevent="$dispatchTo('production.actions.to-return', 'toReturn', [{{ $row['id'] }}])"><i class="ri-restart-line text-success align-middle"></i> Retornar</a></li>
                                                @endif
                                                <li><a class="dropdown-item" href="#" wire:click.prevent="$dispatchTo('production.actions.new-production', 'editProduction', [{{ $row['id'] }}])"><i class="ri-edit-2-line align-middle"></i> Editar</a></li>
                                                @unless ($contractUser)
                                                    <li><a class="dropdown-item" href="#" wire:click.prevent="$dispatchTo('production.actions.to-remove', 'toRemove', [{{ $row['id'] }}])"><i class="ri-delete-bin-2-line text-danger align-middle"></i> Remover atividade</a></li>
                                                @endunless
                                            @else
                                                @unless ($contractUser)
                                                    <li><a class="dropdown-item" href="#" wire:click.prevent="$dispatchTo('production.actions.to-remove-transfer', 'toRemoveTransfer', [{{ $row['id'] }}])"><i class="ri-delete-row text-danger align-middle"></i> Remover transferência</a></li>
                                                @endunless
                                            @endif
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <x-ops.pager :paginator="$lists" :per-page="$perPage" />
    </section>

    <div wire:ignore>
        <x-ops.selection-bar>
            @include('livewire.dispatchs.publication.partials.stack-mass-actions', ['drop' => 'dropup', 'btn' => 'btn-light'])
        </x-ops.selection-bar>
    </div>

    {{-- MODAIS --}}
    <div wire:ignore.self class="modal fade ops-modal" id="buscar_multi" tabindex="-1" aria-labelledby="controlBuscarMultiLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <span class="modal-eyebrow">Busca</span>
                    <h5 class="modal-title" id="controlBuscarMultiLabel">Buscar em massa</h5>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <p class="ops-modal-note">Cole as notas ou ordens, uma por linha ou separadas por espaço, vírgula ou ponto e vírgula.</p>
                    <label class="form-label fw-semibold text-uppercase" for="advanceSearch">Notas ou ordens</label>
                    <textarea class="form-control" name="advanceSearch" id="advanceSearch" rows="8" wire:model="advanceSearch" placeholder="Informe uma nota por linha"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary btn-dash" wire:click="buscarMulti"><i class="ri-search-line" aria-hidden="true"></i> Aplicar busca</button>
                </div>
            </div>
        </div>
    </div>

    @livewire('dispatchs.shared.dispatch-modal', ['serviceId' => $service->uuid], key('dispatch-stack-modal-' . $service->uuid))

    @stack('modals')
    @livewire('audits.info')
    @livewire('components.status.show-status', key('show_status_note'))
    @livewire('components.workform.canceled-info', key('publication-stack-canceled-info'))
    @livewire('dispatchs.common.reclaim-info', key('reclaim_info_production_action'))
    @livewire('production.actions.to-assign', key('to_assign_note'))
    @livewire('production.actions.new-production', key('new_production_note'))
    @livewire('production.actions.to-return', key('to_return_note'))
    @livewire('production.actions.to-remove', key('to_remove_note'))
    @livewire('production.actions.to-remove-transfer', key('to_remove_transfer_note'))
</div>
