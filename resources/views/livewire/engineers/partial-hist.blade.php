@php
    $fmt        = fn ($n) => number_format((int) $n, 0, ',', '.');
    $money      = fn (?float $v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
    $dec        = fn (?float $v) => $v === null ? '—' : number_format($v, 1, ',', '.');
    $stageCount = [
        \App\Services\Engineers\PartialHistoryService::STATUS_SUPERVISION => $summary['supervision'],
        \App\Services\Engineers\PartialHistoryService::STATUS_PAYMENT     => $summary['payment'],
        \App\Services\Engineers\PartialHistoryService::STATUS_PAID        => $summary['paid'],
        \App\Services\Engineers\PartialHistoryService::STATUS_REJECTED    => $summary['rejected'],
    ];
    $stageIcons = ['supervision' => 'ri-search-eye-line', 'payment' => 'ri-money-dollar-circle-line', 'paid' => 'ri-checkbox-circle-line', 'rejected' => 'ri-close-circle-line'];
    $statusSel  = $this->filterValues('status');
@endphp

{{-- HISTÓRICO DE INFORMES PARCIAIS (lista de controle, Engenharia e Responsável). Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md §10.
     Perfil e permissões: Engineers\PartialHist::capabilities(); consulta única (tela, cartões e Excel): App\Services\Engineers\PartialHistoryService. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero class="ops-hero--control" :eyebrow="$profile === 'engineer' ? 'Controle · Engenharia · Informes parciais' : 'Controle · Responsável · Informes parciais'"
        title="Histórico de informes parciais"
        subtitle="Parciais já decididas pela Engenharia: em que etapa cada uma está, quanto foi pedido e quem decidiu cada passo.">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            @if ($can['export'])
                <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="exportToExcel" wire:loading.attr="disabled" wire:target="exportToExcel" title="Excel com todas as parciais dos filtros atuais">
                    <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
                </button>
            @endif
            @if ($can['approvalQueue'])
                <a href="{{ route('engineers.info.parcial') }}" class="btn btn-light btn-sm btn-dash"><i class="ri-timer-flash-line" aria-hidden="true"></i> Aguardando aprovação</a>
            @endif
        </div>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Parciais por etapa">
        @foreach ($stages as $key => [$label, $tone, $hint])
            <x-ops.stat :tone="$tone" :label="$label" :value="$fmt($stageCount[$key])" :icon="$stageIcons[$key]" :active="$statusSel === [$key]"
                wire:click.prevent="quickStatus('{{ $key }}')" :title="'Filtrar: ' . $hint" />
        @endforeach
    </section>

    <section class="ops-toolbar" aria-label="Filtros do histórico">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.debounce.500ms="search" placeholder="Nota, OV, ordem ou DR…" label="Buscar parcial">
                <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#partialHistMultiSearch" title="Buscar vários registros de uma vez" aria-label="Buscar vários registros">
                    <i class="ri-file-copy-line" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <label class="ops-toolbar-label" for="partialHistMonth">Mês de envio</label>
            <input type="month" id="partialHistMonth" class="form-control form-control-sm w-auto" wire:model="month" max="{{ now()->format('Y-m') }}">
            <label class="ops-toolbar-label" for="partialHistFrom">De</label>
            <input type="date" id="partialHistFrom" class="form-control form-control-sm w-auto" wire:model.lazy="dt_in">
            <label class="ops-toolbar-label" for="partialHistTo">Até</label>
            <input type="date" id="partialHistTo" class="form-control form-control-sm w-auto" wire:model.lazy="dt_out" min="{{ $dt_in }}">

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>

        @if ($this->hasListFilters() || $bulkSearchCount)
            <div class="ops-toolbar-row">
                @if ($bulkSearchCount)
                    <span class="ops-chip">
                        <span><strong>Busca em lote:</strong> {{ $bulkSearchCount }} {{ $bulkSearchCount === 1 ? 'item' : 'itens' }}</span>
                        <button type="button" class="btn-close" aria-label="Remover a busca em lote" wire:click="clearBulkSearch"></button>
                    </span>
                @endif
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Informes parciais">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Parciais informadas</h2>
                <div class="mp-panel-sub">
                    {{ $fmt($lists->total()) }} {{ $lists->total() === 1 ? 'parcial' : 'parciais' }}@if ($hasCriteria) com os filtros atuais @endif
                    · {{ $money($summary['value']) }} pedidos em ADS · {{ $dec($summary['rejected_rate']) }}% rejeitadas
                    · decisão da Engenharia em {{ $summary['approval_days'] === null ? '—' : $dec($summary['approval_days']) . ' dias' }} em média.
                    Passe o mouse numa etapa para ver a data e quem decidiu.
                </div>
            </div>
            <div class="mp-panel-sub" wire:loading.delay>Atualizando…</div>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="10" />

        <div wire:loading.delay.class="d-none">
            @if ($lists->isEmpty())
                <x-closure.empty-state icon="ri-history-line"
                    :title="$hasCriteria ? 'Nenhuma parcial com esses filtros' : 'Nenhum informe parcial no histórico'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais parciais.' : 'Quando a Engenharia decidir uma parcial, ela aparece aqui.'" />
                @if ($hasCriteria)
                    <div class="text-center pb-3">
                        <button type="button" class="btn btn-outline-secondary btn-sm btn-dash" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
                    </div>
                @endif
            @else
                <div class="ops-table-wrap">
                    <table class="table mp-table ops-table align-middle mb-0">
                        <colgroup>
                            <col style="width: 130px">
                            <col style="width: 80px">
                            <col style="width: 120px">
                            <col style="width: 180px">
                            <col style="width: 120px">
                            <col style="width: 110px">
                            <col style="width: 360px">
                            <col style="width: 150px">
                            <col style="width: 120px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Nota/OV · rubrica</th>
                                <th>Tipo</th>
                                <th>Ordens</th>
                                <th class="is-left">Empreiteira / Local</th>
                                <th>Valor ADS</th>
                                <th>Enviada em</th>
                                <th>Posição</th>
                                <th>Situação</th>
                                <th><span class="visually-hidden">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lists as $list)
                                @php
                                    $st       = $this->partialStatus($list);
                                    $headline = \App\Services\Engineers\PartialProgress::headline($list);
                                @endphp
                                <tr wire:key="hist-{{ $list->id }}">
                                    <td><x-ops.note :note="$list->Note?->note ?? '—'" :sub="$list->Note?->rubrica ?: null" /></td>
                                    <td><x-ops.informe-tag :id="$list->id" partial :scopes="$list->scopeTags()" compact /></td>
                                    <td>
                                        @forelse ($list->Orders->take(3) as $order)
                                            <div>{{ $order->ordem }}</div>
                                        @empty
                                            <span class="ops-empty">—</span>
                                        @endforelse
                                        @if ($list->Orders->count() > 3)
                                            <span class="ops-sub">+{{ $list->Orders->count() - 3 }}</span>
                                        @endif
                                    </td>
                                    <td class="is-left">
                                        <div class="ops-person-name">{{ $list->Company?->name ?? 'Desconhecida' }}</div>
                                        <div class="ops-person-sub">{{ $list->Note?->lexp ?: '—' }}</div>
                                    </td>
                                    <td><x-ops.money :value="$list->value === null ? null : (float) $list->value" /></td>
                                    <td><x-ops.date :date="$list->created_at" :time="true" hint="Quando a empreiteira enviou a parcial" /></td>
                                    <td><x-engineers.partial-steps :partial="$list" /></td>
                                    <td>
                                        <div class="ops-cell-stack is-center">
                                            <x-ops.badge :tone="$st['tone']" :label="$st['status']" hint="Etapa atual da parcial" />
                                            <span class="ops-sub">{{ $headline }}</span>
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        @if ($can['dossier'])
                                            <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click.prevent="$emitTo('engineers.inform-detail', 'open_inform', 'partial', {{ $list->id }})"><i class="ri-eye-line" aria-hidden="true"></i> Detalhes</button>
                                        @else
                                            <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click.prevent="$emitTo('partner.show.show-partial-info', 'show_form', {{ $list->id }})"><i class="ri-eye-line" aria-hidden="true"></i> Detalhes</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-ops.pager :paginator="$lists" :per-page="$perPage" :sizes="\App\Http\Livewire\Engineers\PartialHist::PER_PAGE" />
            @endif
        </div>
    </section>

    @if ($can['dossier'])
        @livewire('engineers.inform-detail', key('inform-detail'))
    @else
        @livewire('partner.show.show-partial-info', key('show_partial_info'))
    @endif

    <div class="modal fade ops-modal" id="partialHistMultiSearch" tabindex="-1" aria-labelledby="partialHistMultiSearchTitle" aria-hidden="true" wire:ignore.self>
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Busca em massa</span>
                        <h5 class="modal-title" id="partialHistMultiSearchTitle">Buscar vários registros</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <p class="ops-modal-note">Cole notas, OVs, ordens ou DRs: um por linha, ou separados por vírgula, ponto e vírgula ou espaço.</p>
                    <label for="partialHistMultiSearchText" class="form-label text-uppercase">Notas, OVs, ordens ou DRs</label>
                    <textarea id="partialHistMultiSearchText" class="form-control" rows="8" wire:model.defer="bulk_search"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-outline-danger btn-dash" wire:click="clearBulkSearch" data-bs-dismiss="modal">Limpar</button>
                    <button type="button" class="btn btn-primary btn-dash" wire:click.prevent="applyBulkSearch" data-bs-dismiss="modal"><i class="ri-search-line" aria-hidden="true"></i> Buscar</button>
                </div>
            </div>
        </div>
    </div>
</div>
