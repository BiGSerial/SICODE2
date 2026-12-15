{{-- OBRAS INFORMADAS (Consultas → Informes). Lista de controle: docs/PADRAO_LISTAS_OPERACIONAIS.md §10. Consulta: WorkReportsReportQuery. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero class="ops-hero--control" eyebrow="Relatórios · Informes de conclusão" title="Obras informadas"
        subtitle="Todos os informes de conclusão ativos das empreiteiras, com o andamento de cada um.">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="exportReport" wire:loading.attr="disabled" wire:target="exportReport"
                title="Gera o Excel com a busca, o período e os filtros da tela; você é notificado quando ficar pronto">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </x-ops.hero>

    <section class="ops-toolbar" aria-label="Filtros dos informes">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Nota, OV ou ordem (início do número)…" label="Buscar informe">
                <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#workreportsMultiSearch" title="Buscar vários registros de uma vez" aria-label="Buscar vários registros">
                    <i class="ri-file-copy-line" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <label class="ops-toolbar-label" for="workreportsDateBy">Período por</label>
            <select id="workreportsDateBy" class="form-select form-select-sm w-auto" wire:model.live="dateBy">
                @foreach ($dateColumns as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <label class="ops-toolbar-label" for="workreportsDateIn">De</label>
            <input type="date" id="workreportsDateIn" class="form-control form-control-sm w-auto" wire:model.lazy="date_in" max="{{ $date_out ?: now()->format('Y-m-d') }}">
            <label class="ops-toolbar-label" for="workreportsDateOut">Até</label>
            <input type="date" id="workreportsDateOut" class="form-control form-control-sm w-auto" wire:model.lazy="date_out" min="{{ $date_in }}">

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>

        @if ($shortSearch)
            <div class="ops-toolbar-row">
                <x-ops.badge tone="amber" icon="ri-information-line" label="Digite pelo menos {{ $minSearch }} dígitos por número para buscar" hint="A busca é pelo começo do número da nota/OV ou da ordem; termos mais curtos são ignorados" />
            </div>
        @endif

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>

        @if ($this->hasListFilters() || $multiSearch)
            <div class="ops-toolbar-row">
                @if ($multiSearch)
                    <div class="ops-chips">
                        <span class="ops-chip">
                            <span><strong>Busca em massa:</strong> {{ count($multiSearch) }} {{ count($multiSearch) === 1 ? 'registro' : 'registros' }}</span>
                            <button type="button" class="btn-close" aria-label="Remover busca em massa" wire:click="clearMultiSearch"></button>
                        </span>
                    </div>
                @endif
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Informes">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Informes de conclusão</h2>
                <div class="mp-panel-sub">
                    {{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'informe' : 'informes' }}@if ($hasCriteria) com os filtros atuais @endif
                </div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="10" />

        <div wire:loading.delay.class="d-none">
            @if ($lists->isEmpty())
                <div class="mp-panel-body">
                    <x-closure.empty-state icon="ri-file-list-3-line"
                        :title="$hasCriteria ? 'Nenhum informe com esses filtros' : 'Nenhum informe encontrado'"
                        :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais informes.' : 'Quando uma empreiteira informar uma obra concluída, ela aparece aqui.'" />
                    @if ($hasCriteria)
                        <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                    @endif
                </div>
            @else
                <div class="ops-table-wrap">
                    <table class="table mp-table ops-table align-middle mb-0">
                        <colgroup>
                            <col style="width: 130px">
                            <col style="width: 130px">
                            <col style="width: 170px">
                            <col style="width: 220px">
                            <col style="width: 110px">
                            <col style="width: 80px">
                            <col style="width: 90px">
                            <col style="width: 80px">
                            <col style="width: 115px">
                            <col style="width: 115px">
                            <col style="width: 120px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Nota/OV · rubrica</th>
                                <th>Ordens</th>
                                <th>Status atual</th>
                                <th class="is-left">Responsável / Empreiteira</th>
                                <th>Equipe WPA</th>
                                <th>Arquivos</th>
                                <th>Equipamentos</th>
                                <th>Alteração</th>
                                <th>Execução</th>
                                <th>Informado em</th>
                                <th><span class="visually-hidden">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lists as $list)
                                <tr wire:key="workreport-{{ $list->id }}">
                                    <td><x-ops.note :note="$list->Note?->note" :sub="$list->Note?->rubrica ?: null" /></td>
                                    <td>
                                        @forelse ($list->Orders as $order)
                                            <div>{{ $order->ordem }}</div>
                                        @empty
                                            <span class="ops-empty">—</span>
                                        @endforelse
                                    </td>
                                    <td>
                                        @if ($list->current_status_label)
                                            <x-ops.badge :tone="$this->classTone($list->current_status_class)" :label="$list->current_status_label" hint="Onde o informe está agora no fluxo" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td class="is-left">
                                        <div class="ops-person-name">{{ $list->responsible ?: '—' }}</div>
                                        <div class="ops-person-sub">{{ $list->Company?->name ?: 'Empreiteira não informada' }}</div>
                                    </td>
                                    <td>{!! $list->team ? e($list->team) : '<span class="ops-empty">—</span>' !!}</td>
                                    <td>
                                        @if ($list->Note?->Files?->isNotEmpty())
                                            <x-files.select-download-list :files="$list->Note->Files" :tacit-file-ids="$tacitFiles" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($list->equipment_count)
                                            <x-ops.badge tone="teal" sm :label="(string) $list->equipment_count" icon="ri-tools-line" hint="Equipamentos declarados no informe" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($list->changes)
                                            <x-ops.badge tone="amber" sm label="Sim" hint="A obra foi executada com alteração do projeto" />
                                        @else
                                            <x-ops.badge tone="muted" sm label="Não" hint="Sem alteração do projeto" />
                                        @endif
                                    </td>
                                    <td><x-ops.date :date="$list->date" hint="Data em que a obra foi concluída (informada pela empreiteira)" /></td>
                                    <td><x-ops.date :date="$list->informed_at ?? $list->created_at" :time="true" hint="Quando o informe foi enviado" /></td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click="$dispatchTo('partner.show.show-work-form', 'show_form', [{{ $list->id }}])"><i class="ri-eye-line" aria-hidden="true"></i> Detalhes</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-ops.pager :paginator="$lists" :per-page="$perPage" />
            @endif
        </div>
    </section>

    @livewire('partner.show.show-work-form', key('FormModdalShow'))

    <div class="modal fade ops-modal" id="workreportsMultiSearch" tabindex="-1" aria-labelledby="workreportsMultiSearchTitle" aria-hidden="true" wire:ignore.self>
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Busca em massa</span>
                        <h5 class="modal-title" id="workreportsMultiSearchTitle">Buscar vários registros</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <p class="ops-modal-note">Cole uma nota, OV ou ordem por linha (ou separe por vírgula, ponto e vírgula ou espaço). A busca é pelo número exato.</p>
                    <label for="workreportsMultiSearchText" class="form-label text-uppercase">Notas, OVs ou ordens</label>
                    <textarea id="workreportsMultiSearchText" class="form-control" rows="8" wire:model="advanceSearch"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary btn-dash" wire:click.prevent="applyMultiSearch" data-bs-dismiss="modal"><i class="ri-search-line" aria-hidden="true"></i> Buscar</button>
                </div>
            </div>
        </div>
    </div>
</div>
