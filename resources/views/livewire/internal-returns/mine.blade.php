{{-- MEUS RIs (lista operacional, docs/PADRAO_LISTAS_OPERACIONAIS.md). Leitura e regras: módulo de Retorno Interno (docs/ri/PLANO_RI.md). --}}
<div class="closure-dash my-panel ops-list">

    <x-ops.hero eyebrow="Retorno interno" title="Meus RIs"
        subtitle="O que está com você para resolver, o que você pediu e os retornos que esperam um despachante. RI tem prioridade e prazo curto.">
        <div class="d-flex flex-wrap gap-2 justify-content-end">
            @if ($canPanel)
                <a class="btn btn-light btn-sm btn-dash" href="{{ route('internal_returns.panel') }}"><i class="ri-bar-chart-2-line" aria-hidden="true"></i> Painel do RI</a>
            @endif
        </div>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Resumo dos seus RIs">
        <x-ops.stat tone="blue" icon="ri-tools-line" label="Para resolver" :value="$counts->toExecute" />
        <x-ops.stat tone="red" icon="ri-alarm-warning-line" label="Com prazo estourado" :value="$counts->breached" />
        <x-ops.stat tone="green" icon="ri-checkbox-circle-line" label="Esperando sua validação" :value="$counts->toValidate" />
        @if ($dispatchs->isNotEmpty())
            <x-ops.stat tone="amber" icon="ri-inbox-line" label="Na fila do seu despacho" :value="$counts->toDispatch" />
        @endif
        @if ($hasOrigin)
            <x-ops.stat tone="teal" icon="ri-question-line" label="Retornos sem ação" :value="$counts->unattended" />
        @endif
    </section>

    <section class="ops-toolbar" aria-label="Filtros">
        <div class="ops-toolbar-row">
            <div class="btn-group" role="tablist" aria-label="Abas">
                @foreach (\App\Http\Livewire\InternalReturns\Mine::TABS as $key => $label)
                    @if ($key !== 'sem-acao' || $hasOrigin)
                        <button type="button" role="tab" @class(['btn btn-sm', 'btn-primary' => $aba === $key, 'btn-outline-primary' => $aba !== $key]) wire:click="setTab('{{ $key }}')" aria-selected="{{ $aba === $key ? 'true' : 'false' }}">{{ $label }}</button>
                    @endif
                @endforeach
            </div>
            <x-ops.search wire:model.debounce.500ms="search" placeholder="Buscar nota, número do RI ou texto do pedido" label="Buscar RIs" />
            <x-ops.toggle label="Só atrasados" icon="ri-alarm-warning-line" :on="$late" wire:click.prevent="$toggle('late')" title="Só RIs com o prazo de execução estourado" />
        </div>
    </section>

    <section class="mp-panel" aria-label="RIs">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">{{ \App\Http\Livewire\InternalReturns\Mine::TABS[$aba] }}</h2>
                <div class="mp-panel-sub">{{ number_format($list->total(), 0, ',', '.') }} {{ $list->total() === 1 ? 'RI' : 'RIs' }} · mais recentes primeiro</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        @if ($list->isEmpty())
            <div class="mp-panel-body">
                <x-closure.empty-state icon="ri-arrow-go-back-line" title="Nenhum RI aqui" :text="$aba === 'resolver' ? 'Quando um RI for despachado para você, ele aparece aqui.' : ($aba === 'pedidos' ? 'Os RIs que você pedir aparecem aqui para acompanhar e validar.' : 'Nenhum retorno sem ação nas origens que você despacha.')" />
            </div>
        @else
            <div class="ops-table-wrap">
                <table class="table ops-table">
                    <colgroup>
                        <col style="width: 130px"><col style="width: 170px"><col style="width: 170px"><col><col style="width: 170px"><col style="width: 150px"><col style="width: 110px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>RI · Nota</th>
                            <th class="is-left">Origem</th>
                            <th class="is-left">Destino</th>
                            <th class="is-left">Pedido</th>
                            <th>Situação</th>
                            <th class="is-left">Com quem</th>
                            <th><span class="visually-hidden">Ação</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($list as $ri)
                            <tr wire:key="ri-mine-{{ $ri->ref->id }}" @class(['ops-row-late' => $ri->breached])>
                                <td>
                                    <x-ops.note :note="$ri->noteNumber" kind="ri" :tone="$ri->cycle > 1 ? 'green' : 'blue'" :hint="'RI #' . $ri->ref->id . ($ri->cycle > 1 ? ' · ' . $ri->cycle . 'º ciclo' : '')" />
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
                                </td>
                                <td>
                                    <div class="ops-cell-stack is-center">
                                        <x-ops.badge :tone="$ri->breached ? 'red' : ($ri->effectiveStatus->isFinal() ? 'muted' : 'blue')" :label="$ri->effectiveStatus->label()" :hint="$ri->isLegacy() ? 'RI anterior ao módulo' : 'Situação do RI'" />
                                        @if ($ri->dueAt && in_array($ri->effectiveStatus, [\App\Enum\InternalReturnStatus::ASSIGNED, \App\Enum\InternalReturnStatus::IN_PROGRESS], true))
                                            <x-ops.date :date="$ri->dueAt" due :tone="$ri->breached ? 'red' : 'muted'" hint="Prazo de execução" />
                                        @elseif ($ri->validationDueAt && $ri->effectiveStatus === \App\Enum\InternalReturnStatus::DELIVERED)
                                            <x-ops.date :date="$ri->validationDueAt" due hint="Prazo de validação: vencido, vale o aceite tácito" />
                                        @endif
                                    </div>
                                </td>
                                <td class="is-left">
                                    <span class="d-block text-truncate">{{ $ri->stageHolderName ?? ($ri->effectiveStatus === \App\Enum\InternalReturnStatus::REQUESTED ? 'Fila do despacho' : '—') }}</span>
                                    @if ($ri->stageEnteredAt)
                                        <x-ops.date :date="$ri->stageEnteredAt" since hint="Há quanto tempo nesta etapa" />
                                    @endif
                                </td>
                                <td>
                                    <a class="btn btn-primary btn-sm ops-action" href="{{ route('internal_returns.show', $ri->ref->id) }}"><i class="ri-eye-line" aria-hidden="true"></i> Abrir</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <x-ops.pager :paginator="$list" :per-page="25" />
    </section>
</div>
