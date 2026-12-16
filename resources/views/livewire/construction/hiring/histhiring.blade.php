@php
    use App\Services\Hiring\HiringHistoryQuery;

    $situations = HiringHistoryQuery::SITUATIONS;
@endphp

{{-- OBRAS CONTRATADAS (Contratação). Lista de controle: docs/PADRAO_LISTAS_OPERACIONAIS.md §10 — linhas sem cor de situação; a
     situação da viabilidade e a 0010 pendente vivem nos selos. Consulta em App\Services\Hiring\HiringHistoryQuery; linha em
     HiringHistoryRowPresenter; editar abre o modal construction.hiring.actions.edit. --}}
<div class="closure-dash my-panel ops-list ops-control" x-data="opsSelection()">

    <x-ops.hero
        class="ops-hero--control"
        eyebrow="Controle · Contratação"
        title="Obras contratadas"
        subtitle="Obras já contratadas: para quem foram, quando, e se a operação 0010 ainda espera a confirmação no SAP.">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            <span class="ops-mode-pill" title="Aqui se acompanha o que já foi contratado; para contratar, use À contratar."><i class="ri-checkbox-circle-line" aria-hidden="true"></i> Lista de controle</span>
            @if ($service)
                <a class="btn btn-light btn-sm btn-dash" href="{{ route('construction.accompany', ['service' => $service]) }}"><i class="ri-arrow-left-right-line" aria-hidden="true"></i> Ir para À contratar</a>
            @endif
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="exportToExcel" wire:loading.attr="disabled" wire:target="exportToExcel">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Obras contratadas por situação da 0010" data-tour="feitas.situacao">
        <x-ops.stat tone="teal" label="Obras contratadas" :value="number_format($counts['total'], 0, ',', '.')" icon="ri-hammer-line"
            :active="$situation === ''" wire:click.prevent="toggleSituation('')" title="Todas as obras contratadas do recorte" />
        @foreach ($situations as $key => $def)
            <x-ops.stat :tone="$def['tone']" :label="$def['label']" :value="number_format($counts[$key], 0, ',', '.')" :icon="$def['icon']"
                :active="$situation === $key" wire:click.prevent="toggleSituation('{{ $key }}')" wire:key="situation-{{ $key }}"
                :title="$key === 'pending' ? 'Contratadas com ordem aberta cuja operação 0010 ainda não está confirmada (CONF) no SAP' : 'Contratadas sem ordem aberta com a 0010 pendente'" />
        @endforeach
    </section>

    <section class="ops-toolbar" aria-label="Filtros das obras contratadas">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar nota ou ordem" label="Buscar nas obras contratadas">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#hiringHistoryMassSearch" title="Buscar várias notas ou ordens de uma vez" aria-label="Buscar várias notas ou ordens de uma vez">
                    <i class="ri-list-check-2" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="hiringHistoryType" label="Tipo de nota" wire:model.live="type" :options="['1' => 'Nota', '2' => 'OV', '' => 'Ambos']" />

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>

        <div class="ops-toolbar-row" data-tour="feitas.periodo">
            <span class="ops-toolbar-label">Período</span>
            <label class="visually-hidden" for="hiringHistoryDateBy">Tipo de data</label>
            <select id="hiringHistoryDateBy" class="form-select form-select-sm w-auto" wire:model.live="dateBy" title="Qual data o período usa">
                @foreach (HiringHistoryQuery::DATE_TYPES as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <label class="visually-hidden" for="hiringHistoryFrom">De</label>
            <input id="hiringHistoryFrom" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="dateFrom" max="{{ $dateTo }}" title="Data inicial">
            <span class="ops-sub">até</span>
            <label class="visually-hidden" for="hiringHistoryTo">Até</label>
            <input id="hiringHistoryTo" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="dateTo" min="{{ $dateFrom }}" title="Data final (o dia inteiro entra)">
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>

        @if ($this->hasListFilters() || $multiSearch)
            <div class="ops-toolbar-row">
                @if ($multiSearch)
                    <div class="ops-chips" aria-label="Busca em massa">
                        <span class="ops-chip">
                            <span title="{{ implode(', ', $multiSearch) }}"><strong>Busca em massa:</strong> {{ count($multiSearch) }} {{ count($multiSearch) === 1 ? 'código' : 'códigos' }}</span>
                            <button type="button" class="btn-close" aria-label="Remover busca em massa" wire:click="clearMultiSearch"></button>
                        </span>
                    </div>
                @endif
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Obras contratadas">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Obras contratadas</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'obra' : 'obras' }}@if ($hasCriteria) com os filtros atuais @endif · mais recentes primeiro ({{ mb_strtolower(HiringHistoryQuery::DATE_TYPES[$dateBy]) }})</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="11" />

        @if ($rows->isEmpty())
            <div class="mp-panel-body">
                <x-closure.empty-state
                    :title="$hasCriteria ? 'Nenhuma obra contratada para os filtros escolhidos' : 'Nenhuma obra contratada ainda'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais obras.' : 'As obras contratadas em À contratar aparecem aqui.'"
                    icon="ri-hammer-line" />
                @if ($hasCriteria)
                    <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                @endif
            </div>
        @else
            <div class="ops-table-wrap" wire:loading.delay.class="d-none">
                <table class="table mp-table ops-table align-middle mb-0">
                    <colgroup>
                        <col style="width: 44px">
                        <col style="width: 120px">
                        <col style="width: 140px">
                        <col style="width: 80px">
                        <col style="width: 112px">
                        <col style="width: 112px">
                        <col style="width: 170px">
                        <col style="width: 150px">
                        <col style="width: 90px">
                        <col style="width: 170px">
                        <col style="width: 170px">
                        <col style="width: 64px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>
                                <input class="form-check-input" type="checkbox" :checked="pageChecked()" @change="togglePage($event.target.checked)" aria-label="Marcar todas as obras da página">
                            </th>
                            <th>Nota/OV</th>
                            <th title="Ordens abertas (fora de ENT, ENC e CANCE); o selo 0010 marca a operação ainda não confirmada no SAP">Ordens</th>
                            <th>Arquivos</th>
                            <th>Recebido</th>
                            <th>Contratado</th>
                            <th class="is-left">Empreiteira</th>
                            <th class="is-left">Responsável</th>
                            <th>Rubrica</th>
                            <th class="is-left">Região · Município</th>
                            <th>Status</th>
                            <th><span class="visually-hidden">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="hiring-history-{{ $row['id'] }}">
                                <td>
                                    <input class="form-check-input" type="checkbox" data-ops-row value="{{ $row['id'] }}" wire:model="selected"
                                        @change="recount()" aria-label="Selecionar a nota {{ $row['note'] }}">
                                </td>

                                <td>
                                    <x-ops.note :note="$row['note'] ?: '—'">
                                        @if ($row['rehired'])
                                            <x-ops.badge sm tone="blue" label="Recontratada" hint="Viabilidade criada por recontratação" />
                                        @endif
                                    </x-ops.note>
                                </td>

                                <td>
                                    <div class="ops-cell-stack is-center">
                                        @forelse ($row['orders'] as $order)
                                            <span class="d-inline-flex align-items-center gap-1">
                                                <x-ops.copy :value="$order['number']" label="ordem" /><span class="fw-semibold">{{ $order['number'] }}</span>
                                                @if ($order['pending'])
                                                    <x-ops.badge sm mono tone="amber" label="0010" hint="Operação 0010 ainda não confirmada (CONF) no SAP" />
                                                @endif
                                            </span>
                                        @empty
                                            <span class="ops-empty" title="Sem ordem aberta">—</span>
                                        @endforelse
                                    </div>
                                </td>

                                <td>
                                    @if ($row['files']->isNotEmpty())
                                        <x-files.select-download-list :files="$row['files']" :tacit-file-ids="$tacitFileIds" />
                                    @else
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>

                                <td><x-ops.date :date="$row['sentAt']" hint="Data em que a viabilidade foi enviada (recebida pela parceira)" /></td>
                                <td><x-ops.date :date="$row['hiredAt']" :since="true" hint="Data da contratação; embaixo, há quanto tempo" /></td>

                                <td class="is-left"><span class="d-block text-truncate" title="{{ $row['company'] }}">{{ $row['company'] ?: '—' }}</span></td>
                                <td class="is-left"><span class="d-block text-truncate" title="{{ $row['engineer'] }}">{{ $row['engineer'] ?: '—' }}</span></td>
                                <td>{{ $row['rubrica'] ?: '—' }}</td>
                                <td class="is-left">
                                    <span class="d-block text-truncate">{{ $row['city'] ?: '—' }}</span>
                                    <span class="ops-sub text-truncate">{{ $row['region'] ?: '—' }}</span>
                                </td>

                                <td>
                                    <div class="d-flex flex-wrap gap-1 justify-content-center">
                                        <x-ops.badge :tone="$row['status']['tone']" :label="$row['status']['label']" hint="Situação da viabilidade" />
                                        @if ($row['result'])
                                            <x-ops.badge sm :tone="$row['result']['tone']" :label="$row['result']['label']" :hint="$row['result']['hint']" />
                                        @endif
                                    </div>
                                </td>

                                <td>
                                    <div class="dropdown ops-row-actions">
                                        <button class="btn btn-outline-secondary btn-sm ops-row-menu dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Ações da nota {{ $row['note'] }}"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li><button type="button" class="dropdown-item" wire:click.prevent="editOne({{ $row['id'] }})"><i class="ri-edit-2-line align-middle" aria-hidden="true"></i> Editar</button></li>
                                            @if ($row['canDelete'])
                                                <li><button type="button" class="dropdown-item text-danger" wire:click.prevent="deleteViability({{ $row['id'] }})"
                                                    data-confirm="O registro de viabilidade da nota <strong>{{ $row['note'] }}</strong> será excluído. Esta ação não pode ser desfeita."
                                                    data-confirm-title="Excluir registro?" data-confirm-ok="Sim, excluir" data-confirm-icon="warning" data-confirm-danger>
                                                    <i class="ri-delete-bin-6-line align-middle" aria-hidden="true"></i> Excluir</button></li>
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

        <x-ops.pager :paginator="$lists" :per-page="$perPage" :sizes="\App\Http\Livewire\Construction\Hiring\Histhiring::PER_PAGE" />
    </section>

    <div wire:ignore>
        <x-ops.selection-bar>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="editSelected" wire:loading.attr="disabled" wire:target="editSelected">
                <i class="ri-edit-2-line" aria-hidden="true"></i> Editar selecionadas
            </button>
        </x-ops.selection-bar>
    </div>

    {{-- Busca por várias notas ou ordens (cola direto do Excel). --}}
    <div wire:ignore.self class="modal fade ops-modal" id="hiringHistoryMassSearch" tabindex="-1" aria-labelledby="hiringHistoryMassSearchLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Obras contratadas</span>
                        <h5 class="modal-title" id="hiringHistoryMassSearchLabel">Buscar em massa</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label fw-semibold text-uppercase small" for="hiringHistoryMassText">Notas ou ordens</label>
                    <textarea class="form-control" id="hiringHistoryMassText" rows="10" wire:model="massText" placeholder="Cole um código por linha ou separe por espaço, vírgula ou ponto e vírgula."></textarea>
                    <p class="ops-modal-note mt-2 mb-0">A busca compara o número inteiro da nota ou da ordem.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary btn-dash" wire:click="applyMassSearch"><i class="ri-search-line" aria-hidden="true"></i> Aplicar busca</button>
                </div>
            </div>
        </div>
    </div>

    @livewire('construction.hiring.actions.edit', key('hiring-edit'))
</div>
