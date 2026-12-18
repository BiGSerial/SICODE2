@php
    $activity = $service->service;
    $waiting  = $tab === 'espera';
    $hasRows  = $rows->isNotEmpty();
@endphp

{{-- Acompanhamento de Publicação (a fila de trabalho do usuário): padrão em docs/PADRAO_LISTAS_OPERACIONAIS.md. Hero → ferramentas (busca,
     tipo, filtros) → abas → painel com a tabela. A linha vem do PublicationAccompanyRowPresenter. --}}
<div class="closure-dash my-panel ops-list" wire:init="checkOpen">

    <x-ops.hero
        :eyebrow="'Serviços · ' . $activity"
        :title="'Acompanhamento de ' . mb_strtolower($activity)"
        subtitle="As Notas e OVs que estão com você. Inicie, continue, transfira ou devolva o informe; o vencimento é o da nota, com os dias que faltam.">
        @if ($tab !== 'transferencias')
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="sendCopyToExcel" title="Copia as notas e ordens desta página para colar no Excel">
                <i class="ri-file-copy-line" aria-hidden="true"></i> Copiar para Excel
            </button>
        @endif
    </x-ops.hero>

    <section class="ops-toolbar" aria-label="Filtros do acompanhamento">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Nota/OV, ordem, pedido ou material" label="Buscar por nota/OV, ordem, pedido ou material">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#buscar_multi" title="Buscar várias notas de uma vez" aria-label="Buscar várias notas de uma vez">
                    <i class="ri-list-check-2" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="publicationTypeNote" label="Tipo de nota" wire:model.live="typeNote" :options="['1' => 'Nota', '2' => 'OV', '' => 'Ambos']" />

            <x-ops.sap-wait-toggle :hidden="$hideSapWaiting" :counts="$sapWaiting" />

            @if ($adminUsers)
                <label class="ops-toolbar-label mb-0" for="acc-user">Ver fila de</label>
                <select id="acc-user" class="form-select form-select-sm w-auto" wire:model.live="user_s" title="Visão administrativa: a fila de outro usuário">
                    <option value="">Minha fila</option>
                    @foreach ($adminUsers as $u)
                        <option value="{{ $u['id'] }}">{{ $u['name'] }} ({{ $u['total'] }})</option>
                    @endforeach
                </select>
            @endif

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar tudo</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>

        @if ($this->hasListFilters() || $multiSearch || $viewingName)
            <div class="ops-toolbar-row">
                <div class="ops-chips" aria-label="Critérios ativos">
                    @foreach ($this->listFilterChips() as $chip)
                        <span class="ops-chip" wire:key="chip-{{ $chip['key'] }}">
                            <span><strong>{{ $chip['label'] }}:</strong> {{ $chip['value'] }}</span>
                            <button type="button" class="btn-close" aria-label="Remover filtro {{ $chip['label'] }}" wire:click="removeListFilter('{{ $chip['key'] }}')"></button>
                        </span>
                    @endforeach
                    @if ($multiSearch)
                        <span class="ops-chip" wire:key="chip-multi">
                            <span><strong>Busca em lote:</strong> {{ count($multiSearch) }} {{ count($multiSearch) === 1 ? 'item' : 'itens' }}</span>
                            <button type="button" class="btn-close" aria-label="Remover a busca em lote" wire:click="clearMultiSearch"></button>
                        </span>
                    @endif
                    @if ($viewingName)
                        <span class="ops-chip" wire:key="chip-user">
                            <span><strong>Visão administrativa:</strong> fila de {{ $viewingName }}</span>
                            <button type="button" class="btn-close" aria-label="Voltar para a minha fila" wire:click="$set('user_s', '')"></button>
                        </span>
                    @endif
                </div>
            </div>
        @endif
    </section>

    <div class="mp-presets mb-3" role="tablist" aria-label="Acompanhamento">
        <button type="button" role="tab" class="mp-preset {{ $tab === 'producao' ? 'is-active' : '' }}" wire:click="setTab('producao')" aria-selected="{{ $tab === 'producao' ? 'true' : 'false' }}">Produção</button>
        <button type="button" role="tab" class="mp-preset {{ $waiting ? 'is-active' : '' }}" wire:click="setTab('espera')" aria-selected="{{ $waiting ? 'true' : 'false' }}">
            Publicados em espera
            @if ($waitingTotal)
                <x-ops.badge sm tone="red" :label="$waitingTotal" hint="Notas publicadas aguardando o informe" />
            @endif
        </button>
        <button type="button" role="tab" class="mp-preset {{ $tab === 'transferencias' ? 'is-active' : '' }}" wire:click="setTab('transferencias')" aria-selected="{{ $tab === 'transferencias' ? 'true' : 'false' }}">
            Transferências @livewire('components.transprod.count', ['service_id' => $service->uuid], key('acc-transfer-count'))
        </button>
    </div>

    @if ($tab === 'transferencias')
        @livewire('components.transprod.translist', ['service' => $service->id], key('acc-translist-' . $service->id))
    @else
        <section class="mp-panel" aria-label="{{ $waiting ? 'Publicados em espera' : 'Acompanhamento' }} de {{ $activity }}">
            <div class="mp-panel-head">
                <div>
                    <h2 class="mp-panel-title">{{ $waiting ? 'Publicados em espera' : ($viewingName ? 'Fila de ' . $viewingName : 'Minha fila') }}</h2>
                    <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'registro' : 'registros' }} · prioridade primeiro</div>
                </div>
                <span class="mp-pill" wire:loading.delay>Atualizando…</span>
            </div>

            <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="$waiting ? 12 : 13" />

            @if (!$hasRows)
                <div class="mp-panel-body">
                    <x-closure.empty-state
                        :title="$hasCriteria ? 'Nenhum resultado para os critérios escolhidos' : ($waiting ? 'Você não tem publicação em espera em ' . $activity : ($viewingName ? $viewingName . ' não tem tarefa atribuída em ' . $activity : 'Você não tem tarefa atribuída em ' . $activity))"
                        :text="$hasCriteria ? 'Ajuste ou limpe os critérios para ver mais registros.' : 'Assuma Notas e OVs na lista da atividade para elas aparecerem aqui.'"
                        icon="ri-inbox-line" />
                    <div class="text-center mt-2">
                        @if ($hasCriteria)
                            <button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar critérios</button>
                        @else
                            <a class="btn btn-outline-primary btn-sm btn-dash" href="{{ route('services.main', ['service' => $service->uuid]) }}"><i class="ri-list-check-2" aria-hidden="true"></i> Ir para a lista de {{ mb_strtolower($activity) }}</a>
                        @endif
                    </div>
                </div>
            @else
                @include('livewire.services.publication.accompany.table')
            @endif

            <x-ops.pager :paginator="$lists" :per-page="$perPage" :sizes="$pageSizes" />
        </section>
    @endif

    {{-- MODAIS --}}
    <div wire:ignore.self class="modal fade ops-modal" id="buscar_multi" tabindex="-1" aria-labelledby="buscarMultiLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <h5 class="modal-title" id="buscarMultiLabel"><span class="modal-eyebrow">{{ $activity }}</span>Buscar em lote</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label fw-semibold" for="advanceSearch">Notas ou pedidos</label>
                    <textarea class="form-control" id="advanceSearch" rows="8" wire:model="advanceSearch" placeholder="Cole uma nota/OV, ordem ou pedido por linha (ou separe por espaço, vírgula ou ponto e vírgula)."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary btn-dash" wire:click="buscarMulti"><i class="ri-search-line" aria-hidden="true"></i> Aplicar busca</button>
                </div>
            </div>
        </div>
    </div>

    <div wire:ignore.self class="modal fade ops-modal" id="analise_form" data-tour-modal="publicacao-encerrar" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-labelledby="accFormLabel" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen modal-dialog-scrollable">
            <div class="modal-content h-100">
                <div class="modal-header">
                    <h5 class="modal-title" id="accFormLabel"><span class="modal-eyebrow">Acompanhamento</span>{{ mb_strtoupper($activity) }}</h5>
                </div>
                <div class="modal-body">
                    @livewire('services.publication.forms.analise', key('analise-form'))
                </div>
            </div>
        </div>
    </div>

    <div wire:ignore.self class="modal fade ops-modal" id="pause_note" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-labelledby="accPauseLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="accPauseLabel"><span class="modal-eyebrow">Pausar</span>{{ mb_strtoupper($activity) }}</h5>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    @livewire('components.pausenote.pausenote')
                </div>
            </div>
        </div>
    </div>

    {{-- Formulários e modais da Publicação --}}
    @livewire('components.transprod.transprod', key('Transfer_production'))
    @livewire('partner.show.show-work-form', key('WorkFormCompany'))
    @livewire('services.publication.forms.jobform', key('production'))
    @livewire('production.return.return-work', key('returnWorkfomr'))
    @livewire('components.status.show-status', key('show_status_note'))
    @livewire('components.workform.canceled-info', key('publication-accompany-canceled-info'))
    @livewire('btzero.view.compare-form', key('compare_form'))
    @livewire('production.return.return-ramal-work', key('returnRamalWorkfomr'))
</div>
