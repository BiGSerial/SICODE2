@php
    use App\Services\Partner\ViabilityListRowPresenter as Row;

    $showsResponsible = $this->showsResponsible();
    $canDetails       = $this->canOpenDetails();
@endphp

{{-- EM VIABILIDADE (Responsável e Engenharia): lista de controle. Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md §10.
     O que muda por perfil vem do componente (ViabilityWorkProfile), nunca só desta view. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero class="ops-hero--control" :eyebrow="$profileArea . ' · Viabilidade'" title="Em viabilidade"
        subtitle="Acompanhe as viabilidades que estão com a parceira: prazo de cada uma, prazo da obra e situação. Estenda o prazo quando precisar.">
        <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="export_excel" wire:loading.attr="disabled" wire:target="export_excel">
            <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
        </button>
    </x-ops.hero>

    <section class="ops-toolbar" aria-label="Filtros da lista">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar por nota ou ordem…" label="Buscar">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#viabInProgressMulti" title="Buscar várias notas ou ordens de uma vez" aria-label="Buscar várias notas ou ordens">
                    <i class="ri-file-copy-line" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            @if ($multiSearch)
                <button type="button" class="ops-chip" wire:click="clearMultiSearch" title="Remover a busca por várias notas">
                    {{ count($multiSearch) }} notas/ordens na busca <i class="ri-close-line" aria-hidden="true"></i>
                </button>
            @endif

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

    <section class="mp-panel" aria-label="Viabilidades em execução">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Viabilidades em execução</h2>
                <div class="mp-panel-sub">
                    {{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'viabilidade' : 'viabilidades' }}@if ($hasCriteria) com os filtros atuais @endif
                    @if ($canDetails) · duplo clique na linha abre os detalhes @endif
                </div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="10" />

        <div wire:loading.delay.class="d-none">
            @if ($lists->isEmpty())
                <x-closure.empty-state icon="ri-radar-line"
                    :title="$hasCriteria ? 'Nenhuma viabilidade com esses filtros' : 'Nenhuma viabilidade em execução'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais viabilidades.' : 'Quando uma obra for liberada para a parceira, a viabilidade aparece aqui até ser concluída.'" />
                @if ($hasCriteria)
                    <div class="text-center pb-4">
                        <button type="button" class="btn btn-outline-primary btn-sm" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
                    </div>
                @endif
            @else
                <div class="ops-table-wrap">
                    <table class="table mp-table ops-table align-middle mb-0">
                        <colgroup>
                            <col style="width: 110px">
                            <col style="width: 70px">
                            <col style="width: 110px">
                            <col style="width: 90px">
                            <col style="width: 110px">
                            <col style="width: 120px">
                            <col style="width: 110px">
                            <col style="width: 90px">
                            <col style="width: 100px">
                            <col>
                            <col style="width: 140px">
                            @if ($showsResponsible)
                                <col style="width: 170px">
                            @endif
                            <col style="width: 150px">
                            <col style="width: 60px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th class="is-left">Nota/OV</th>
                                <th class="text-center">Arquivos</th>
                                <th>Ordem</th>
                                <th>Contratado</th>
                                <th>Recebido</th>
                                <th>Prazo viab.</th>
                                <th>Prazo obra</th>
                                <th>Rubrica</th>
                                <th>Região</th>
                                <th>Município</th>
                                <th>Status</th>
                                @if ($showsResponsible)
                                    <th>Responsável</th>
                                @endif
                                <th>Empreiteira</th>
                                <th><span class="visually-hidden">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lists as $viability)
                                @php
                                    $note     = $viability->Note;
                                    $orders   = Row::orders($viability);
                                    $due      = Row::due($viability);
                                    $workDate = Row::workDate($viability);
                                    $status   = Row::status($viability);
                                    $addTime  = $this->canAddTime($viability);
                                @endphp
                                <tr wire:key="viab-progress-{{ $viability->id }}" @class(['ops-clickable' => $canDetails])
                                    @if ($canDetails) wire:dblclick="$dispatchTo('partner.actions.responserviab', 'getInfoResponse', [{{ $viability->id }}])" title="Duplo clique para mais opções" @endif>
                                    <td><x-ops.note :note="$note?->note" /></td>
                                    <td class="text-center">
                                        @if ($note?->Files?->isNotEmpty())
                                            <x-files.select-download-list :files="$note->Files" :tacit-file-ids="$tacitFileIds" :allow-tacit="true" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @forelse ($orders as $order)
                                            <div>{{ $order }}</div>
                                        @empty
                                            <span class="ops-empty">—</span>
                                        @endforelse
                                    </td>
                                    <td><x-ops.badge sm :tone="$viability->hired ? 'green' : 'muted'" :label="$viability->hired ? 'Sim' : 'Não'" hint="Se a obra desta viabilidade já foi contratada" /></td>
                                    <td><x-ops.date :date="$viability->sended_at" since hint="Data em que a viabilidade foi enviada à parceira" /></td>
                                    <td><x-ops.date :date="$due['date']" :tone="$due['tone']" :hint="$due['hint']" due /></td>
                                    <td><x-ops.date :date="$workDate" hint="Data limite da obra, pela mensalização da nota ou vencimento da OV" /></td>
                                    <td>{{ $note?->rubrica ?: '—' }}</td>
                                    <td>{{ $note?->City?->regiao ?: '—' }}</td>
                                    <td>{{ $note?->lexp ?: '—' }}</td>
                                    <td><x-ops.badge :tone="$status['tone']" :label="$status['label']" /></td>
                                    @if ($showsResponsible)
                                        <td>
                                            @if ($viability->Engineer)
                                                <div class="ops-person-name">{{ $viability->Engineer->name }}</div>
                                                <div class="ops-person-sub" title="{{ $viability->Engineer->email }}">{{ $viability->Engineer->email }}</div>
                                            @else
                                                <span class="ops-empty">—</span>
                                            @endif
                                        </td>
                                    @endif
                                    <td>{{ $viability->Company?->name ?? '—' }}</td>
                                    <td class="text-end">
                                        @if ($addTime || $canDetails)
                                            <div class="dropdown ops-row-actions">
                                                <button class="btn btn-outline-secondary btn-sm ops-row-menu dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações para a nota {{ $note?->note }}"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    @if ($addTime)
                                                        <li><button type="button" class="dropdown-item" wire:click="$dispatchTo('responsible.actions.add-time-to-viab', 'addTime', ['{{ $viability->id }}'])" title="Estende o prazo da viabilidade (até 21 dias depois do envio)"><i class="ri-map-pin-time-line text-primary align-middle"></i> Adicionar prazo</button></li>
                                                    @endif
                                                    @if ($canDetails)
                                                        <li><button type="button" class="dropdown-item" wire:click="$dispatchTo('partner.actions.responserviab', 'getInfoResponse', [{{ $viability->id }}])"><i class="ri-eye-line text-primary align-middle"></i> Ver detalhes</button></li>
                                                    @endif
                                                </ul>
                                            </div>
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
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

    {{-- Busca por várias notas ou ordens (cola direto do Excel). --}}
    <div wire:ignore.self class="modal fade ops-modal" id="viabInProgressMulti" tabindex="-1" aria-labelledby="viabInProgressMultiTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Busca em massa</span>
                        <h5 class="modal-title" id="viabInProgressMultiTitle">Várias notas ou ordens</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <p class="ops-modal-note">Informe um valor por linha, ou separe por vírgula ou ponto e vírgula. Colar direto do Excel também funciona.</p>
                    <label class="form-label fw-semibold text-uppercase small" for="viabInProgressMultiText">Notas ou ordens</label>
                    <textarea class="form-control" id="viabInProgressMultiText" rows="10" wire:model="advanceSearch"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary btn-dash" wire:click="buscarMulti"><i class="ri-search-line" aria-hidden="true"></i> Buscar</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modais Livewire --}}
    @livewire('responsible.actions.add-time-to-viab', key('viab-progress-add-time'))
    @if ($canDetails)
        @livewire('partner.actions.responserviab', key('viab-progress-details'))
    @endif
</div>
