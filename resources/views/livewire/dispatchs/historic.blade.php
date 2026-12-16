@php
    $hasCriteria = $this->hasCriteria();
@endphp

{{-- HISTÓRICO DE DESPACHOS (consulta do que já foi despachado). Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md, variante de controle (§10):
     linhas sem cor de situação, a situação vive no selo de Status. Linha pronta em App\Services\Dispatchs\DispatchHistoryRowPresenter. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero
        class="ops-hero--control"
        :eyebrow="'Histórico · ' . $service->service"
        title="Histórico de despachos"
        subtitle="Notas e OVs que você despachou: para quem foram, quando foram atribuídas e concluídas e quanto tempo levaram."
        :updated-at="null">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            <span class="ops-mode-pill" title="Aqui só se consulta o que já foi despachado."><i class="ri-history-line" aria-hidden="true"></i> Histórico</span>
            <a class="btn btn-light btn-sm btn-dash" href="{{ route('dispatch.main', ['service' => $service->uuid]) }}"><i class="ri-arrow-left-right-line" aria-hidden="true"></i> Ir para a Lista para {{ $service->service }}</a>
        </div>
    </x-ops.hero>

    <section class="ops-toolbar" aria-label="Filtros do histórico">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar nota, material ou rubrica…" label="Buscar no histórico">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#buscar_multi" title="Buscar várias notas de uma vez" aria-label="Buscar várias notas de uma vez">
                    <i class="ri-list-check-2" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="historicNoteType" label="Tipo de nota" wire:model.live="typeNote" :options="['1' => 'Nota', '2' => 'OV', '' => 'Ambos']" />

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Despachado</span>
            <div class="mp-presets" role="group" aria-label="Período do despacho">
                @foreach (\App\Http\Livewire\Dispatchs\Historic::PERIODS as $key => $label)
                    <button type="button" @class(['mp-preset', 'is-active' => $period === $key]) wire:click="setPeriod('{{ $key }}')" aria-pressed="{{ $period === $key ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
            @if ($period === 'range')
                <label class="visually-hidden" for="historicFrom">De</label>
                <input id="historicFrom" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="dateFrom" max="{{ $dateTo ?: now()->toDateString() }}" title="Despachado a partir de">
                <span class="ops-sub">até</span>
                <label class="visually-hidden" for="historicTo">Até</label>
                <input id="historicTo" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="dateTo" min="{{ $dateFrom }}" max="{{ now()->toDateString() }}" title="Despachado até">
            @endif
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
                            <span title="{{ implode(', ', $multiSearch) }}"><strong>Busca em massa:</strong> {{ count($multiSearch) }} {{ count($multiSearch) === 1 ? 'nota' : 'notas' }}</span>
                            <button type="button" class="btn-close" aria-label="Remover busca em massa" wire:click="clearMultiSearch"></button>
                        </span>
                    </div>
                @endif
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Histórico de despachos de {{ $service->service }}">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Despachos de {{ mb_strtolower($service->service) }}</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'registro' : 'registros' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="8" />

        @if ($rows->isEmpty())
            <div class="mp-panel-body">
                <x-closure.empty-state
                    :title="$hasCriteria ? 'Nenhum despacho para os filtros escolhidos' : 'Nenhum despacho de ' . $service->service . ' ainda'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais despachos.' : 'Quando você despachar uma nota nesta atividade, ela aparece aqui.'"
                    icon="ri-history-line" />
                @if ($hasCriteria)
                    <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                @endif
            </div>
        @else
            <div class="ops-table-wrap" wire:loading.delay.class="d-none">
                <table class="table ops-table">
                    <colgroup>
                        @foreach ([140, 150, 150, 150, 104, 104, 104, 120, 100, 130, 200] as $w)
                            <col style="width: {{ $w }}px">
                        @endforeach
                    </colgroup>
                    <thead>
                        <tr>
                            <th class="is-left">Nota/OV</th>
                            <th class="is-left">Despachante</th>
                            <th class="is-left">Atribuidor</th>
                            <th class="is-left">Usuário</th>
                            <th>Despachado</th>
                            <th>Atribuído em</th>
                            <th>Concluído</th>
                            <th>Tempo até concluir</th>
                            <th>Tempo parado</th>
                            <th>Situação</th>
                            <th class="is-left">Resultado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="historic-{{ $row['id'] }}">
                                <td>
                                    @if ($row['note'])
                                        <x-ops.note :note="$row['note']" :kind="$row['ri'] ? 'ri' : null" :hint="$row['ri'] ? 'Retorno interno' : null" :sub="$row['material']" />
                                    @else
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>
                                @foreach (['dispatcher', 'assigner', 'user'] as $who)
                                    <td class="is-left">
                                        @if ($row['people'][$who]['name'])
                                            <span class="fw-semibold d-block text-truncate" title="{{ $row['people'][$who]['name'] }}">{{ $row['people'][$who]['name'] }}</span>
                                            @if ($row['people'][$who]['company'])
                                                <span class="ops-sub d-block text-truncate" title="{{ $row['people'][$who]['company'] }}">{{ $row['people'][$who]['company'] }}</span>
                                            @endif
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td><x-ops.date :date="$row['dispatchAt']" time /></td>
                                <td><x-ops.date :date="$row['attAt']" time /></td>
                                <td><x-ops.date :date="$row['completedAt']" time /></td>
                                <td>{!! $row['duration'] ? e($row['duration']) : '<span class="ops-empty">—</span>' !!}</td>
                                <td>{!! $row['stopped'] ? e($row['stopped']) : '<span class="ops-empty">—</span>' !!}</td>
                                <td>
                                    <div class="ops-cell-stack is-center">
                                        <x-ops.badge :tone="$row['status']['tone']" :label="$row['status']['label']" hint="Situação atual da produção" />
                                        @if ($row['transferred'])
                                            <x-ops.badge sm tone="blue" label="Transferido" hint="A produção foi transferida para outra pessoa" />
                                        @endif
                                        @if ($row['rejected'])
                                            <x-ops.badge sm tone="red" label="Rejeitado" hint="A produção foi rejeitada" />
                                        @endif
                                    </div>
                                </td>
                                <td class="is-left"><span class="d-block text-break">{{ $row['result'] ?: '—' }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <x-ops.pager :paginator="$lists" :per-page="$perPage" :sizes="[25, 50, 100, 200]" />
    </section>

    {{-- MODAIS --}}
    <div wire:ignore.self class="modal fade ops-modal" id="buscar_multi" tabindex="-1" aria-labelledby="historicBuscarMultiLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <h1 class="modal-title" id="historicBuscarMultiLabel">
                        <span class="modal-eyebrow">Busca</span>
                        Buscar em massa
                    </h1>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="historicAdvancedSearch">Notas, OVs ou ordens</label>
                    <textarea class="form-control" id="historicAdvancedSearch" rows="8" wire:model="advancedSearch" wire:keydown.ctrl.enter="buscarMulti"
                        placeholder="Cole uma nota por linha ou separe por espaço, vírgula ou ponto e vírgula."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" wire:click="buscarMulti"><i class="ri-search-line" aria-hidden="true"></i> Aplicar busca</button>
                </div>
            </div>
        </div>
    </div>
</div>
