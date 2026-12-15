@php
    use App\Services\Partner\ViabilityListRowPresenter as Row;
    use App\Services\Viability\ViabilityWaitingRowPresenter as Waiting;
@endphp

{{-- AGUARDANDO LIBERAÇÃO (Responsável e Engenharia): lista operacional. Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md.
     Marque as obras e libere em lote pela barra de seleção. O que muda por perfil vem do componente (ViabilityWorkProfile). --}}
<div class="closure-dash my-panel ops-list" x-data="opsSelection()">

    <x-ops.hero :eyebrow="$profileArea . ' · Viabilidade'" title="Obras aguardando liberação"
        subtitle="Obras com viabilidade criada que ainda não foram para a parceira. Marque as que devem seguir e libere para a viabilidade." />

    <section class="ops-toolbar" aria-label="Filtros da lista">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar por nota ou ordem…" label="Buscar">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#viabWaitingMulti" title="Buscar várias notas ou ordens de uma vez" aria-label="Buscar várias notas ou ordens">
                    <i class="ri-file-copy-line" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="viabWaitingType" label="Tipo de nota" wire:model.live="typeNote" :options="['1' => 'Nota', '2' => 'OV', '' => 'Ambos']" />

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Entrada</span>
            <input type="date" class="form-control form-control-sm w-auto" wire:model.live="dtStart" max="{{ $dtEnd ?: '' }}" aria-label="Data de entrada inicial" title="Data de entrada inicial">
            <input type="date" class="form-control form-control-sm w-auto" wire:model.live="dtEnd" min="{{ $dtStart ?: '' }}" aria-label="Data de entrada final" title="Data de entrada final">
            @if ($multiSearch)
                <button type="button" class="ops-chip" wire:click="clearMultiSearch" title="Remover a busca por várias notas">
                    {{ count($multiSearch) }} notas/ordens na busca <i class="ri-close-line" aria-hidden="true"></i>
                </button>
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

    <section class="mp-panel" aria-label="Obras aguardando liberação">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Obras aguardando liberação</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'obra' : 'obras' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="10" />

        <div wire:loading.delay.class="d-none">
            @if ($lists->isEmpty())
                <x-closure.empty-state icon="ri-inbox-line"
                    :title="$hasCriteria ? 'Nenhuma obra com esses filtros' : 'Sem obras para liberar'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais obras.' : 'Quando uma obra tiver viabilidade criada e ainda não tiver ido para a parceira, ela aparece aqui.'" />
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
                            <col style="width: 120px">
                            <col style="width: 120px">
                            <col style="width: 70px">
                            <col style="width: 100px">
                            <col>
                            <col style="width: 16%">
                            <col style="width: 130px">
                            <col style="width: 120px">
                            <col style="width: 130px">
                            <col style="width: 150px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>
                                    <input class="form-check-input" type="checkbox" :checked="pageChecked()" @change="togglePage($event.target.checked)" aria-label="Marcar todas as obras da página">
                                </th>
                                <x-ops.sort-th label="Nota/OV" :dir="$this->sortDir('note')" action="sortBy('note')" />
                                <th>Ordens</th>
                                <th class="text-center">Arquivos</th>
                                <th>Rubrica</th>
                                <th>Município</th>
                                <th>Empreiteira</th>
                                <x-ops.sort-th label="Entrada" :dir="$this->sortDir('created_at')" action="sortBy('created_at')" hint="Ordenar pela data de entrada (padrão: mais recente primeiro)" />
                                <th>Retorno estimado</th>
                                <x-ops.sort-th label="MOA" :dir="$this->sortDir('orders_sum_moaberto')" action="sortBy('orders_sum_moaberto')" hint="Ordenar pelo MOA aberto das ordens da viabilidade" />
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lists as $viability)
                                @php
                                    $note   = $viability->Note;
                                    $orders = Row::orders($viability);
                                    $status = Row::status($viability);
                                @endphp
                                <tr wire:key="viab-waiting-{{ $viability->id }}">
                                    <td>
                                        <input class="form-check-input" type="checkbox" data-ops-row value="{{ $viability->id }}" wire:model="selected"
                                            @change="recount()" aria-label="Selecionar a nota {{ $note?->note }}">
                                    </td>
                                    <td><x-ops.note :note="$note?->note" /></td>
                                    <td>
                                        @forelse ($orders as $order)
                                            <div>{{ $order }}</div>
                                        @empty
                                            <span class="ops-empty">—</span>
                                        @endforelse
                                    </td>
                                    <td class="text-center">
                                        @if ($note?->Files?->isNotEmpty())
                                            <x-files.select-download-list :files="$note->Files" :tacit-file-ids="$tacitFileIds" :allow-tacit="true" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td>{{ $note?->rubrica ?: '—' }}</td>
                                    <td>{{ $note?->lexp ?: '—' }}</td>
                                    <td>{{ $viability->Company?->name ?? '—' }}</td>
                                    <td><x-ops.date :date="$viability->created_at" since hint="Data em que a obra entrou na espera; embaixo, há quanto tempo" /></td>
                                    <td><x-ops.date :date="Waiting::expectedReturn($viability)" hint="Retorno estimado se a obra for liberada hoje: hoje + dias concedidos + 7 dias" /></td>
                                    <td><x-ops.money :value="Waiting::moa($viability)" /></td>
                                    <td><x-ops.badge :tone="$status['tone']" :label="$status['label']" /></td>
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
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="releaseSelected" wire:loading.attr="disabled" wire:target="releaseSelected"
                data-confirm="As obras marcadas seguem para a parceira e saem desta lista." data-confirm-title="Liberar para viabilidade?" data-confirm-ok="Sim, liberar">
                <i class="ri-send-plane-line" aria-hidden="true"></i> Liberar para viabilidade
            </button>
        </x-ops.selection-bar>
    </div>

    {{-- Busca por várias notas ou ordens (cola direto do Excel). --}}
    <div wire:ignore.self class="modal fade ops-modal" id="viabWaitingMulti" tabindex="-1" aria-labelledby="viabWaitingMultiTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Busca em massa</span>
                        <h5 class="modal-title" id="viabWaitingMultiTitle">Várias notas ou ordens</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <p class="ops-modal-note">Informe um valor por linha, ou separe por vírgula ou ponto e vírgula. Colar direto do Excel também funciona.</p>
                    <label class="form-label fw-semibold text-uppercase small" for="viabWaitingMultiText">Notas ou ordens</label>
                    <textarea class="form-control" id="viabWaitingMultiText" rows="10" wire:model="advanceSearch"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary btn-dash" wire:click="buscarMulti"><i class="ri-search-line" aria-hidden="true"></i> Buscar</button>
                </div>
            </div>
        </div>
    </div>
</div>
