{{-- À CONTRATAR (Contratação): lista operacional. Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md. Consulta única em
     App\Services\Hiring\HiringToContractQuery (a mesma do contador do menu); a linha vem do HiringToContractRowPresenter.
     Marque as obras aptas (viabilidade aprovada) e contrate em lote pela barra de seleção; "Editar" abre o modal de edição. --}}
<div class="closure-dash my-panel ops-list" x-data="opsSelection()">

    <x-ops.hero eyebrow="Contratação · À contratar" title="Obras à contratar"
        subtitle="Obras com viabilidade ainda não concluída nem contratada. Marque as que tiveram a viabilidade aprovada e contrate em lote; edite a parceira e o responsável pela linha." />

    <section class="ops-toolbar" aria-label="Filtros da lista">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar por nota/OV ou ordem…" label="Buscar por nota/OV ou ordem">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#hiringToContractMulti" title="Buscar várias notas ou ordens de uma vez" aria-label="Buscar várias notas ou ordens">
                    <i class="ri-file-copy-line" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="hiringToContractType" label="Tipo de nota" wire:model.live="typeNote" :options="['1' => 'Nota', '2' => 'OV', '' => 'Ambos']" />

            <x-ops.toggle data-tour="acontr.aptas" :on="$onlyReady" label="Aptas a contratar" icon="ri-checkbox-circle-line" :count="$readyCount" wire:click="toggleReady"
                title="Só as obras com viabilidade aprovada (e não rejeitada), que podem ser contratadas" />

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
            @if ($multiSearch)
                <button type="button" class="ops-chip" wire:click="clearMultiSearch" title="Remover a busca por várias notas">
                    {{ count($multiSearch) }} notas/ordens na busca <i class="ri-close-line" aria-hidden="true"></i>
                </button>
            @endif
        </div>

        @if ($this->hasListFilters())
            <div class="ops-toolbar-row">
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Obras à contratar">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Obras à contratar</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'obra' : 'obras' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="12" />

        <div wire:loading.delay.class="d-none">
            @if ($lists->isEmpty())
                <x-closure.empty-state icon="ri-inbox-line"
                    :title="$hasCriteria ? 'Nenhuma obra com esses filtros' : 'Nenhuma obra à contratar'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais obras.' : 'Quando uma obra tiver viabilidade em andamento ou aprovada e ainda não contratada, ela aparece aqui.'" />
                @if ($hasCriteria)
                    <div class="text-center pb-4">
                        <button type="button" class="btn btn-outline-primary btn-sm" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
                    </div>
                @endif
            @else
                <div class="ops-table-wrap">
                    <table class="table mp-table ops-table align-middle mb-0">
                        <colgroup>
                            <col style="width: 44px">
                            <col style="width: 110px">
                            <col style="width: 110px">
                            <col style="width: 70px">
                            <col style="width: 90px">
                            <col style="width: 130px">
                            <col style="width: 100px">
                            <col>
                            <col style="width: 150px">
                            <col style="width: 115px">
                            <col style="width: 125px">
                            <col style="width: 110px">
                            <col style="width: 130px">
                            <col style="width: 110px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>
                                    <input class="form-check-input" type="checkbox" :checked="pageChecked()" @change="togglePage($event.target.checked)" aria-label="Marcar todas as obras aptas da página">
                                </th>
                                <x-ops.sort-th label="Nota/OV" :dir="$this->sortDir('note')" action="sortBy('note')" />
                                <th>Ordens</th>
                                <th class="text-center">Arquivos</th>
                                <th>Rubrica</th>
                                <th class="is-left">Município</th>
                                <th>Centro de trab.</th>
                                <th class="is-left">Empreiteira</th>
                                <th class="is-left">Responsável</th>
                                <x-ops.sort-th label="Envio" :dir="$this->sortDir('sended_at')" action="sortBy('sended_at')" hint="Ordenar pela data de envio (padrão: mais antigo primeiro)" />
                                <th>Retorno esperado</th>
                                <th>Retorno</th>
                                <th>Status</th>
                                <th>Ação</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr wire:key="hiring-to-contract-{{ $row['id'] }}">
                                    <td>
                                        @if ($row['ready'])
                                            <input class="form-check-input" type="checkbox" data-ops-row value="{{ $row['id'] }}" wire:model="selected"
                                                @change="recount()" aria-label="Selecionar a nota {{ $row['note'] }}">
                                        @else
                                            <input class="form-check-input" type="checkbox" disabled title="{{ $row['readyHint'] }}" aria-label="{{ $row['readyHint'] }}">
                                        @endif
                                    </td>
                                    <td><x-ops.note :note="$row['note'] ?? '—'" /></td>
                                    <td>
                                        @forelse ($row['orders'] as $order)
                                            <div>{{ $order }}</div>
                                        @empty
                                            <span class="ops-empty">—</span>
                                        @endforelse
                                    </td>
                                    <td class="text-center">
                                        @if ($row['files']?->isNotEmpty())
                                            <x-files.select-download-list :files="$row['files']" :tacit-file-ids="$tacitFileIds" :allow-tacit="true" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td>{{ $row['rubrica'] ?: '—' }}</td>
                                    <td class="is-left">{{ $row['city'] ?: '—' }}</td>
                                    <td>
                                        @forelse ($row['workCenters'] as $center)
                                            <div>{{ $center }}</div>
                                        @empty
                                            <span class="ops-empty">—</span>
                                        @endforelse
                                    </td>
                                    <td class="is-left">{{ $row['company'] ?? '—' }}</td>
                                    <td class="is-left">{{ $row['responsible'] ?? '—' }}</td>
                                    <td><x-ops.date :date="$row['sendedAt']" since hint="Data em que a obra foi enviada para a viabilidade; embaixo, há quanto tempo" /></td>
                                    <td><x-ops.date :date="$row['due']['date']" :tone="$row['due']['tone']" :due="$row['due']['tone'] !== 'muted'" :hint="$row['due']['hint']" /></td>
                                    <td><x-ops.date :date="$row['returnedAt']" hint="Data em que a parceira respondeu a viabilidade" /></td>
                                    <td><x-ops.badge :tone="$row['status']['tone']" :label="$row['status']['label']" hint="Situação da viabilidade" /></td>
                                    <td>
                                        <button type="button" data-tour="acontr.editar" class="btn btn-primary btn-sm ops-action"
                                            wire:click="$dispatchTo('construction.hiring.actions.edit', 'edit_hiring', [{{ $row['id'] }}])"
                                            title="Trocar a parceira e o responsável, ou recontratar">
                                            <i class="ri-pencil-line" aria-hidden="true"></i> Editar
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-ops.pager :paginator="$lists" :per-page="$perPage" :sizes="[25, 50, 100, 250, 500]" />
            @endif
        </div>
    </section>

    <div wire:ignore>
        <x-ops.selection-bar>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="copySelected" wire:loading.attr="disabled" wire:target="copySelected"
                title="Copia ordem e nota das obras marcadas para colar no Excel">
                <i class="ri-file-copy-line" aria-hidden="true"></i> Copiar para Excel
            </button>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="contractSelected" wire:loading.attr="disabled" wire:target="contractSelected"
                data-confirm="As obras marcadas ficam contratadas e concluídas, e saem desta lista." data-confirm-title="Contratar as obras marcadas?" data-confirm-ok="Sim, contratar">
                <i class="ri-checkbox-circle-line" aria-hidden="true"></i> Contratar selecionadas
            </button>
        </x-ops.selection-bar>
    </div>

    {{-- Busca por várias notas ou ordens (cola direto do Excel). --}}
    <div wire:ignore.self class="modal fade ops-modal" id="hiringToContractMulti" tabindex="-1" aria-labelledby="hiringToContractMultiTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Busca em massa</span>
                        <h5 class="modal-title" id="hiringToContractMultiTitle">Várias notas ou ordens</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <p class="ops-modal-note">Informe um valor por linha, ou separe por vírgula ou ponto e vírgula. Colar direto do Excel também funciona.</p>
                    <label class="form-label fw-semibold text-uppercase small" for="hiringToContractMultiText">Notas ou ordens</label>
                    <textarea class="form-control" id="hiringToContractMultiText" rows="10" wire:model="advanceSearch"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary btn-dash" wire:click="buscarMulti"><i class="ri-search-line" aria-hidden="true"></i> Buscar</button>
                </div>
            </div>
        </div>
    </div>

    @livewire('construction.hiring.actions.edit', key('hiring-edit'))
</div>
