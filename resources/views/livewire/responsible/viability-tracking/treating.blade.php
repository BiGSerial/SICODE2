@php
    use App\Services\Viability\ViabilityTrackingRowPresenter as Row;

    $fmt = fn ($n) => number_format($n, 0, ',', '.');
@endphp

{{-- VIABILIDADES EM TRATATIVA (Responsável e Engenharia, lista de controle em duas abas). Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md §10.
     Abrir a resposta é decidido no servidor (`canOpenResponse` / `openResponse`), por perfil e aba. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero class="ops-hero--control" :eyebrow="'Controle · ' . $area . ' · Viabilidade'" title="Viabilidades em tratativa"
        subtitle="Viabilidades rejeitadas que ainda não foram concluídas: responda as que aguardam a EDP e acompanhe as que estão com a parceira ou em resolução.">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            <span class="ops-mode-pill" title="Esta é uma lista de controle: aqui se acompanha e se responde a tratativa."><i class="ri-radar-line" aria-hidden="true"></i> Lista de controle</span>
            <a class="btn btn-light btn-sm btn-dash" href="{{ $listRoute }}"><i class="ri-arrow-left-right-line" aria-hidden="true"></i> Ir para Em viabilidade</a>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="export_excel" wire:loading.attr="disabled" wire:target="export_excel"
                title="Exporta a aba atual com a mesma busca e os mesmos filtros">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Resumo das viabilidades em tratativa">
        <x-ops.stat tone="red" label="Aguardando resposta" :value="$fmt($counts['awaiting'])" icon="ri-chat-reply-line" :active="$awaiting"
            wire:click.prevent="setTab('awaiting')" title="Ver as que aguardam a resposta da EDP" />
        <x-ops.stat tone="blue" label="Em tratativa" :value="$fmt($counts['treating'])" icon="ri-time-line" :active="!$awaiting"
            wire:click.prevent="setTab('treating')" title="Ver as que estão com a parceira ou em resolução" />
    </section>

    <section class="ops-toolbar" aria-label="Filtros da lista">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar por nota ou ordem…" label="Buscar">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#viabTreatingMultiNotes" title="Buscar várias notas ou ordens de uma vez" aria-label="Buscar várias notas ou ordens">
                    <i class="ri-file-copy-line" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="viabTreatingTab" label="Situação da tratativa" wire:model.live="tab"
                :options="['awaiting' => 'Aguardando resposta (' . $fmt($counts['awaiting']) . ')', 'treating' => 'Em tratativa (' . $fmt($counts['treating']) . ')']" />

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
            @if ($multinotas)
                <button type="button" class="ops-chip" wire:click="$set('multinotas', [])" title="Remover a busca por várias notas">
                    {{ count($multinotas) }} notas/ordens na busca <i class="ri-close-line" aria-hidden="true"></i>
                </button>
            @endif
        </div>

        @if ($this->hasListFilters())
            <div class="ops-toolbar-row">
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="{{ $awaiting ? 'Viabilidades aguardando resposta' : 'Viabilidades em tratativa' }}">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">{{ $awaiting ? 'Viabilidades aguardando resposta' : 'Viabilidades em tratativa' }}</h2>
                <div class="mp-panel-sub">{{ $fmt($lists->total()) }} {{ $lists->total() === 1 ? 'viabilidade' : 'viabilidades' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <span class="mp-panel-sub" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="10" />

        <div wire:loading.delay.class="d-none">
            @if ($lists->isEmpty())
                <x-closure.empty-state icon="ri-checkbox-circle-line"
                    :title="$hasCriteria ? 'Nenhuma viabilidade com esses filtros' : ($awaiting ? 'Nada aguardando resposta' : 'Nenhuma viabilidade em tratativa')"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais viabilidades.' : ($awaiting ? 'Quando a parceira contestar uma rejeição, a viabilidade aparece aqui para a EDP responder.' : 'As viabilidades rejeitadas que estão com a parceira ou em resolução aparecem aqui.')" />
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
                            <col style="width: 170px">
                            <col style="width: 190px">
                            <col style="width: 100px">
                            <col style="width: 130px">
                            <col style="width: 150px">
                            <col style="width: 160px">
                            <col style="width: 120px">
                            @if ($canOpen)
                                <col style="width: 130px">
                            @endif
                        </colgroup>
                        <thead>
                            <tr>
                                <th class="is-left">Nota/OV</th>
                                <th class="text-center">Arquivos</th>
                                <th>Ordem</th>
                                <th>Contratado</th>
                                <th>Viabilizado em</th>
                                <th class="is-left">Motivo</th>
                                <th class="is-left">Responsável</th>
                                <th>Rubrica</th>
                                <th class="is-left">Município</th>
                                <th>Status</th>
                                <th class="is-left">Empreiteira</th>
                                <th>Tempo</th>
                                @if ($canOpen)
                                    <th><span class="visually-hidden">Ações</span></th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lists as $viab)
                                @php
                                    $status = Row::status($viab);
                                    $orders = Row::treatingOrders($viab);
                                @endphp
                                <tr wire:key="viab-treating-{{ $viab->id }}"
                                    @if ($canOpen) class="ops-clickable" wire:dblclick.prevent="openResponse({{ $viab->id }})" title="Duplo clique abre a resposta" @endif>
                                    <td><x-ops.note :note="$viab->Note?->note" /></td>
                                    <td class="text-center">
                                        @if ($viab->Note?->Files?->isNotEmpty())
                                            <x-files.select-download-list :files="$viab->Note->Files" :tacit-file-ids="$tacitFileIds" />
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
                                    <td><x-ops.badge sm :tone="$viab->hired ? 'green' : 'muted'" :label="$viab->hired ? 'Sim' : 'Não'" hint="Se a obra desta viabilidade já foi contratada" /></td>
                                    <td><x-ops.date :date="$viab->returned_at" hint="Data em que a parceira devolveu a viabilidade" /></td>
                                    <td class="is-left">
                                        @if ($viab->Form?->reason)
                                            <span class="fw-semibold">{{ $viab->Form->reason }}</span>
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td class="is-left">
                                        @if ($viab->Engineer)
                                            <div class="ops-person-name">{{ $viab->Engineer->name }}</div>
                                            <div class="ops-person-sub" title="{{ $viab->Engineer->email }}">{{ $viab->Engineer->email }}</div>
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td>{{ $viab->Note?->rubrica ?: '—' }}</td>
                                    <td class="is-left">{{ $viab->Note?->lexp ?: '—' }}</td>
                                    <td><x-ops.badge :tone="$status['tone']" :label="$status['label']" hint="Situação atual da viabilidade" /></td>
                                    <td class="is-left">{{ $viab->Company?->name ?? '—' }}</td>
                                    <td><x-ops.date :date="$viab->updated_at" since hint="Última atualização desta viabilidade" /></td>
                                    @if ($canOpen)
                                        <td class="text-end">
                                            @if ($awaiting)
                                                <button type="button" class="btn btn-primary btn-sm ops-action" wire:click.prevent="openResponse({{ $viab->id }})"
                                                    title="{{ $viab->treplica ? 'Réplica ao questionamento da viabilidade (já houve tréplica)' : 'Réplica ao questionamento da viabilidade' }}">
                                                    <i class="ri-reply-line" aria-hidden="true"></i> Responder
                                                </button>
                                            @else
                                                <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click.prevent="openResponse({{ $viab->id }})"
                                                    title="Abrir a tratativa desta viabilidade">
                                                    <i class="ri-chat-3-line" aria-hidden="true"></i> Abrir
                                                </button>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-ops.pager :paginator="$lists" :per-page="$perPage" :sizes="[25, 50, 100, 250, 500]" />
            @endif
        </div>
    </section>

    @include('livewire.responsible.viability-tracking.multi-search', ['modalId' => 'viabTreatingMultiNotes'])

    {{-- Componentes Livewire --}}
    @livewire('responsible.actions.viab-resp-responsible', key('viab-treating-response'))
</div>
