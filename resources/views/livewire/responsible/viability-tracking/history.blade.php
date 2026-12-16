@php
    use App\Services\Viability\ViabilityTrackingRowPresenter as Row;
@endphp

{{-- HISTÓRICO DE VIABILIDADE (Responsável e Engenharia, lista de controle). Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md §10.
     O que é de um perfil só (filtros Empreiteira/Responsável, mês de referência) vem do servidor: ViabilityTrackingProfile. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero class="ops-hero--control" :eyebrow="'Controle · ' . $area . ' · Viabilidade'" title="Histórico de viabilidade"
        subtitle="Todas as viabilidades, de qualquer situação: filtre por período e localidade, consulte a justificativa tácita e abra os detalhes.">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            <span class="ops-mode-pill" title="Esta é uma lista de controle: aqui só se acompanha."><i class="ri-radar-line" aria-hidden="true"></i> Lista de controle</span>
            <a class="btn btn-light btn-sm btn-dash" href="{{ $listRoute }}"><i class="ri-arrow-left-right-line" aria-hidden="true"></i> Ir para Em viabilidade</a>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="export_excel" wire:loading.attr="disabled" wire:target="export_excel">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </x-ops.hero>

    <section class="ops-toolbar" aria-label="Filtros do histórico">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar por nota ou ordem…" label="Buscar">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#viabHistMultiNotes" title="Buscar várias notas ou ordens de uma vez" aria-label="Buscar várias notas ou ordens">
                    <i class="ri-file-copy-line" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Período</span>
            <select class="form-select form-select-sm w-auto" wire:model.live="dateBy" aria-label="Data usada no período">
                <option value="sended_at">Recebido</option>
                <option value="returned_at">Viabilizado</option>
                <option value="completed_at">Completado</option>
            </select>
            @if ($this->canTracking('month'))
                <input type="month" class="form-control form-control-sm w-auto" wire:model.live="month" min="2023-05" max="{{ date('Y-m') }}" aria-label="Mês de referência">
            @endif
            <input type="date" class="form-control form-control-sm w-auto" wire:model.live="date_in" max="{{ $date_out ?: '' }}" aria-label="Data inicial">
            <input type="date" class="form-control form-control-sm w-auto" wire:model.live="date_out" min="{{ $date_in ?: '' }}" aria-label="Data final">
            @if ($multinotas)
                <button type="button" class="ops-chip" wire:click="$set('multinotas', [])" title="Remover a busca por várias notas">
                    {{ count($multinotas) }} notas/ordens na busca <i class="ri-close-line" aria-hidden="true"></i>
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

    <section class="mp-panel" aria-label="Histórico de viabilidade">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Histórico de viabilidade</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'viabilidade' : 'viabilidades' }}@if ($hasCriteria) com os filtros atuais @endif · duplo clique na linha abre os detalhes</div>
            </div>
            <span class="mp-panel-sub" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="10" />

        <div wire:loading.delay.class="d-none">
            @if ($lists->isEmpty())
                <x-closure.empty-state icon="ri-history-line"
                    :title="$hasCriteria ? 'Nenhuma viabilidade com esses filtros' : 'Nenhuma viabilidade encontrada'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais viabilidades.' : 'As viabilidades das empresas que você acompanha aparecem aqui.'" />
                @if ($hasCriteria)
                    <div class="text-center pb-3">
                        <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
                    </div>
                @endif
            @else
                <div class="ops-table-wrap">
                    <table class="table ops-table">
                        <colgroup>
                            <col style="width: 110px">
                            <col style="width: 70px">
                            <col style="width: 110px">
                            <col style="width: 100px">
                            <col style="width: 115px">
                            <col style="width: 115px">
                            <col style="width: 115px">
                            <col style="width: 100px">
                            <col style="width: 140px">
                            <col style="width: 140px">
                            <col style="width: 150px">
                            <col style="width: 170px">
                            <col style="width: 130px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th class="is-left">Nota/OV</th>
                                <th class="text-center">Arquivos</th>
                                <th>Ordem</th>
                                <th>Contratado</th>
                                <th>Recebido</th>
                                <th>Viabilizado</th>
                                <th>Completado em</th>
                                <th>Rubrica</th>
                                <th class="is-left">Município</th>
                                <th>Justificativa tácita</th>
                                <th>Status</th>
                                <th class="is-left">Empreiteira</th>
                                <th><span class="visually-hidden">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lists as $viability)
                                @php
                                    $status = Row::status($viability);
                                    $orders = Row::historyOrders($viability);
                                    $tacit  = Row::tacit($viability);
                                @endphp
                                <tr class="ops-clickable" wire:key="viab-hist-{{ $viability->id }}"
                                    wire:dblclick="$dispatchTo('partner.actions.responserviab', 'getInfoResponse', [{{ $viability->id }}])"
                                    title="Duplo clique para mais opções">
                                    <td><x-ops.note :note="$viability->Note?->note" /></td>
                                    <td class="text-center">
                                        @if ($viability->Note?->Files?->isNotEmpty())
                                            <x-files.select-download-list :files="$viability->Note->Files" :tacit-file-ids="$tacitFileIds" />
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
                                    <td><x-ops.date :date="$viability->sended_at" hint="Data em que a viabilidade chegou à parceira" /></td>
                                    <td><x-ops.date :date="$viability->returned_at" hint="Data em que a parceira devolveu a viabilidade" /></td>
                                    <td><x-ops.date :date="$viability->completed_at" hint="Data em que a viabilidade foi concluída" /></td>
                                    <td>{{ $viability->Note?->rubrica ?: '—' }}</td>
                                    <td class="is-left">{{ $viability->Note?->lexp ?: '—' }}</td>
                                    <td>
                                        @if ($tacit && $tacit['open'])
                                            <x-ops.badge class="ops-clickable" :tone="$tacit['tone']" :label="$tacit['label']" :hint="$tacit['hint']"
                                                wire:click="$dispatchTo('partner.show.tacitjusfy-show', 'getTacitInfo', ['{{ $viability->id }}'])" />
                                        @elseif ($tacit)
                                            <x-ops.badge :tone="$tacit['tone']" :label="$tacit['label']" :hint="$tacit['hint']" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td><x-ops.badge :tone="$status['tone']" :label="$status['label']" hint="Situação atual da viabilidade" /></td>
                                    <td class="is-left">{{ $viability->Company?->name ?? '—' }}</td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-outline-primary btn-sm ops-action"
                                            wire:click="$dispatchTo('partner.actions.responserviab', 'getInfoResponse', [{{ $viability->id }}])"
                                            title="Abrir os detalhes da viabilidade">
                                            <i class="ri-eye-line" aria-hidden="true"></i> Ver detalhes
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

    @include('livewire.responsible.viability-tracking.multi-search', ['modalId' => 'viabHistMultiNotes'])

    {{-- Componentes Livewire (detalhes e justificativa tácita, os mesmos da tela antiga) --}}
    @livewire('partner.actions.responserviab', key('viab-hist-details'))
    @livewire('partner.show.tacitjusfy-show', key('viab-hist-tacit'))
</div>
