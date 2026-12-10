{{-- POOL DO RI (lista de controle, docs/PADRAO_LISTAS_OPERACIONAIS.md §10). Leitura: InternalReturnQuery::pool. --}}
<div class="closure-dash my-panel ops-list ops-control">
    @php($S = \App\Enum\InternalReturnStatus::class)

    <x-ops.hero class="ops-hero--control" eyebrow="Retorno interno · controle"
        :title="$mode === 'despacho' ? 'Pool do RI' : 'Meu pool de RI'"
        :subtitle="$mode === 'despacho' ? 'Todos os RIs abertos do sistema: em que etapa estão, com quem e há quanto tempo. Os parados e atrasados primeiro.' : 'Todos os RIs abertos que você pediu, que estão com você ou que você executa.'">
        <div class="d-flex flex-wrap gap-2 justify-content-end">
            @if ($mode === 'despacho')
                <a class="btn btn-light btn-sm btn-dash" href="{{ route('internal_returns.pool') }}"><i class="ri-user-line" aria-hidden="true"></i> Meu pool</a>
            @elseif (\App\Http\Livewire\InternalReturns\Pool::canSeeAll())
                <a class="btn btn-light btn-sm btn-dash" href="{{ route('internal_returns.pool_dispatch') }}"><i class="ri-stack-line" aria-hidden="true"></i> Pool do despacho</a>
            @endif
            <a class="btn btn-light btn-sm btn-dash" href="{{ route('internal_returns.mine') }}"><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Meus RIs</a>
        </div>
    </x-ops.hero>

    <section class="ops-stats" aria-label="RIs abertos por etapa">
        @foreach ($stages as $stage)
            <x-ops.stat :tone="match ($stage) { $S::REQUESTED => 'amber', $S::DELIVERED => 'green', $S::UNATTENDED => 'teal', default => 'blue' }"
                :label="$stage->label()" :value="$counts[$stage->value] ?? 0" :active="$situacao === $stage->value" wire:click="setSituacao('{{ $stage->value }}')" />
        @endforeach
        <x-ops.stat tone="red" icon="ri-alarm-warning-line" label="Prazo estourado" :value="$counts['late'] ?? 0" :active="$atrasados" wire:click="toggleLate" />
    </section>

    <section class="ops-toolbar" aria-label="Filtros">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.debounce.500ms="search" placeholder="Buscar nota, número do RI ou texto do pedido" label="Buscar RIs" />
            <select class="form-select form-select-sm w-auto" wire:model="origem" aria-label="Origem">
                <option value="">Todas as origens</option>
                @foreach ($origins as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
            <select class="form-select form-select-sm w-auto" wire:model="destino" aria-label="Destino">
                <option value="">Todos os destinos</option>
                @foreach ($destinations as $uuid => $label)
                    <option value="{{ $uuid }}">{{ $label }}</option>
                @endforeach
            </select>
            <span class="ops-toolbar-spacer"></span>
            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAll"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar tudo</button>
            @endif
        </div>
    </section>

    <section class="mp-panel" aria-label="RIs abertos">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">RIs abertos</h2>
                <div class="mp-panel-sub">{{ number_format($list->total(), 0, ',', '.') }} {{ $list->total() === 1 ? 'RI' : 'RIs' }} · estourados primeiro, depois os parados há mais tempo</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        @if ($list->isEmpty())
            <div class="mp-panel-body">
                <x-closure.empty-state icon="ri-checkbox-circle-line" :title="$hasCriteria ? 'Nenhum RI para os filtros escolhidos' : 'Nenhum RI aberto'" :text="$hasCriteria ? 'Ajuste ou limpe os filtros.' : 'Quando um RI for aberto, ele aparece aqui.'" />
            </div>
        @else
            <div class="ops-table-wrap">
                <table class="table ops-table">
                    <colgroup>
                        <col style="width: 130px"><col style="width: 160px"><col style="width: 170px"><col><col style="width: 170px"><col style="width: 170px"><col style="width: 64px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>RI · Nota</th>
                            <th class="is-left">Origem</th>
                            <th class="is-left">Destino</th>
                            <th class="is-left">Pedido</th>
                            <th>Etapa</th>
                            <th class="is-left">Com quem · desde</th>
                            <th><span class="visually-hidden">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($list as $ri)
                            <tr wire:key="ri-pool-{{ $ri->ref->id }}">
                                <td>
                                    <x-ops.note :note="$ri->noteNumber" kind="ri" :tone="$ri->cycle > 1 ? 'green' : 'blue'" :hint="'RI #' . $ri->ref->id" />
                                    <span class="ops-sub">RI #{{ $ri->ref->id }}{{ $ri->cycle > 1 ? ' · ' . $ri->cycle . 'º ciclo' : '' }}</span>
                                </td>
                                <td class="is-left">
                                    <span class="fw-semibold d-block text-truncate">{{ $ri->originLabel }}</span>
                                    <span class="ops-sub text-truncate">{{ $ri->requesterName ?? '—' }}</span>
                                </td>
                                <td class="is-left">
                                    <span class="fw-semibold d-block text-truncate">{{ $ri->destinationName ?? '—' }}</span>
                                    <span class="ops-sub text-truncate">{{ $ri->executorName ?? 'Sem executor' }}</span>
                                </td>
                                <td class="is-left">
                                    <span class="d-block text-truncate" title="{{ $ri->requestMessage }}">{{ $ri->requestTypeName ?? $ri->category ?? '—' }}</span>
                                    <span class="ops-sub text-truncate">{{ \Illuminate\Support\Str::limit((string) $ri->requestMessage, 90) ?: '—' }}</span>
                                    @if ($ri->conflictWithId)
                                        <x-ops.badge sm tone="red" :label="'Conflito com RI #' . $ri->conflictWithId" />
                                    @endif
                                </td>
                                <td>
                                    <div class="ops-cell-stack is-center">
                                        <x-ops.badge :tone="$ri->breached ? 'red' : 'muted'" :label="$ri->effectiveStatus->label()" :hint="$ri->isLegacy() ? 'RI anterior ao módulo' : 'Etapa do RI'" />
                                        @if ($ri->dueAt && in_array($ri->effectiveStatus, [$S::ASSIGNED, $S::IN_PROGRESS], true))
                                            <x-ops.date :date="$ri->dueAt" due :tone="$ri->breached ? 'red' : 'muted'" hint="Prazo de execução" />
                                        @elseif ($ri->validationDueAt && $ri->effectiveStatus === $S::DELIVERED)
                                            <x-ops.date :date="$ri->validationDueAt" due hint="Prazo de validação da origem" />
                                        @endif
                                    </div>
                                </td>
                                <td class="is-left">
                                    <span class="d-block text-truncate">{{ $ri->stageHolderName ?? ($ri->effectiveStatus === $S::REQUESTED ? 'Fila do despacho' : ($ri->effectiveStatus === $S::UNATTENDED ? 'Despachantes da origem' : '—')) }}</span>
                                    @if ($ri->stageEnteredAt)
                                        <x-ops.date :date="$ri->stageEnteredAt" since hint="Há quanto tempo nesta etapa" />
                                    @endif
                                </td>
                                <td>
                                    <div class="dropdown ops-row-actions">
                                        <button class="btn btn-outline-secondary btn-sm ops-row-menu dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Ações da linha"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li><a class="dropdown-item" href="{{ route('internal_returns.show', $ri->ref->id) }}"><i class="ri-eye-line align-middle"></i> Abrir o RI</a></li>
                                            @if (isset($dispatches[$ri->destinationServiceId]) && !$ri->effectiveStatus->isFinal() && in_array($ri->effectiveStatus, [$S::REQUESTED, $S::ASSIGNED, $S::IN_PROGRESS], true))
                                                <li><a class="dropdown-item" href="{{ route('dispatch.d5', ['service' => $ri->destinationServiceId]) }}"><i class="ri-user-shared-line text-primary align-middle"></i> Atribuir / trocar na fila de {{ $ri->destinationName }}</a></li>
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

        <x-ops.pager :paginator="$list" :per-page="$perPage" :sizes="\App\Http\Livewire\InternalReturns\Pool::PAGE_SIZES" />
    </section>
</div>
