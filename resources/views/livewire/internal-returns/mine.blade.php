{{-- MEUS RIs (lista operacional, docs/PADRAO_LISTAS_OPERACIONAIS.md). Leitura e regras: módulo de Retorno Interno (docs/ri/PLANO_RI.md). --}}
<div class="closure-dash my-panel ops-list">

    <x-ops.hero eyebrow="Retorno interno" :title="$title"
        :subtitle="$scope === 'solicitados' ? 'Os RIs que você pediu a outras atividades: acompanhe com quem está, há quanto tempo, e valide o que foi entregue.' : ($scope === 'resolver' ? 'Os RIs com você nesta atividade. RI tem prioridade e prazo curto.' : 'O que está com você para resolver, o que você pediu e os retornos que esperam um despachante. RI tem prioridade e prazo curto.')">
        <div class="d-flex flex-wrap gap-2 justify-content-end">
            @if ($canPanel)
                <a class="btn btn-light btn-sm btn-dash" href="{{ $service ? route('services.internal_returns.panel', ['service' => $service]) : route('internal_returns.panel') }}"><i class="ri-bar-chart-2-line" aria-hidden="true"></i> Painel do RI</a>
            @endif
        </div>
    </x-ops.hero>

    @if ($scoped)
        <section class="ops-stats" aria-label="Resumo" data-tour="ri.resumo">
            @if ($scope === 'resolver')
                <x-ops.stat tone="blue" icon="ri-tools-line" label="Para resolver" :value="$scoped['open']" />
                <x-ops.stat tone="red" icon="ri-alarm-warning-line" label="Com prazo estourado" :value="$scoped['breached']" />
            @else
                <x-ops.stat tone="blue" icon="ri-send-plane-line" label="Em andamento" :value="$scoped['open']" />
                <x-ops.stat tone="green" icon="ri-checkbox-circle-line" label="Esperando sua validação" :value="$scoped['toValidate']" />
            @endif
        </section>
    @else
    {{-- Cada número leva para onde o trabalho está: a aba desta tela ou, na fila do despacho, a tela de RI de cada atividade. --}}
    <section class="ops-stats" aria-label="Resumo dos seus RIs" data-tour="ri.resumo-geral">
        <x-ops.stat tone="blue" icon="ri-tools-line" label="Para resolver" :value="$counts->toExecute" :active="$aba === 'resolver' && !$late" wire:click="setTab('resolver')" title="Ver os RIs com você para resolver" />
        <x-ops.stat tone="red" icon="ri-alarm-warning-line" label="Com prazo estourado" :value="$counts->breached" :active="$aba === 'resolver' && $late" wire:click="showLate" title="Ver só os RIs com o prazo estourado" />
        <x-ops.stat tone="green" icon="ri-checkbox-circle-line" label="Esperando sua validação" :value="$counts->toValidate" :active="$aba === 'pedidos'" wire:click="setTab('pedidos')" title="Ver os seus pedidos (os entregues esperam a sua validação)" />
        @if ($dispatchs->isNotEmpty())
            <x-ops.stat tone="amber" icon="ri-inbox-line" label="Na fila do seu despacho" :value="$counts->toDispatch" wire:click="openDispatch" :title="count($queue) === 1 ? 'Abrir a fila de RI de ' . $queue[0]['name'] : 'As atividades com RI esperando despacho estão logo abaixo'" />
        @endif
        @if ($hasOrigin)
            <x-ops.stat tone="teal" icon="ri-question-line" label="Retornos sem ação" :value="$counts->unattended" :active="$aba === 'sem-acao'" wire:click="setTab('sem-acao')" title="Ver os retornos que esperam uma decisão sua" />
        @endif
    </section>

    @if ($queue)
        <section class="mp-panel mb-3" id="ri-dispatch-queue" aria-label="Fila do seu despacho" data-tour="ri.fila-despacho">
            <div class="mp-panel-head">
                <div>
                    <h2 class="mp-panel-title">Na fila do seu despacho</h2>
                    <div class="mp-panel-sub">RIs pedidos esperando alguém despachar. Abra a atividade para despachar.</div>
                </div>
            </div>
            <div class="mp-panel-body d-flex flex-wrap gap-2">
                @foreach ($queue as $q)
                    <a class="btn btn-outline-primary btn-sm btn-dash" href="{{ route('dispatch.d5', ['service' => $q['service']]) }}" title="Abrir a fila de RI de {{ $q['name'] }}">
                        <i class="ri-arrow-go-back-line" aria-hidden="true"></i> {{ $q['name'] }}
                        <x-ops.badge sm tone="amber" :label="(string) $q['count']" />
                    </a>
                @endforeach
            </div>
        </section>
    @endif
    @endif

    <section class="ops-toolbar" aria-label="Filtros">
        <div class="ops-toolbar-row">
            <div class="btn-group" role="tablist" aria-label="Abas">
                @foreach ($tabs as $key => $label)
                    @if ($key !== 'sem-acao' || $hasOrigin)
                        <button type="button" role="tab" @class(['btn btn-sm', 'btn-primary' => $aba === $key, 'btn-outline-primary' => $aba !== $key]) wire:click="setTab('{{ $key }}')" aria-selected="{{ $aba === $key ? 'true' : 'false' }}">{{ $label }}</button>
                    @endif
                @endforeach
            </div>
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar nota, número do RI ou texto do pedido" label="Buscar RIs" />
            <x-ops.toggle label="Só atrasados" icon="ri-alarm-warning-line" :on="$late" wire:click.prevent="$toggle('late')" title="Só RIs com o prazo de execução estourado" />
        </div>
    </section>

    <section class="mp-panel" aria-label="RIs">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">{{ $tabs[$aba] ?? '' }}</h2>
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
                        <col style="width: 190px"><col style="width: 170px"><col style="width: 170px"><col><col style="width: 170px"><col style="width: 150px"><col style="width: 110px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th class="is-left">RI · Nota</th>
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
                                    <x-ops.note data-tour="ri.nota" :note="$ri->noteNumber" kind="ri" :tone="$ri->cycle > 1 ? 'green' : 'blue'" hint="Abrir o detalhe do RI"
                                        :sub="'RI #' . $ri->ref->id . ($ri->cycle > 1 ? ' · ' . $ri->cycle . 'º ciclo' : '')" wire:click="openRi({{ $ri->ref->id }})" />
                                </td>
                                <td class="is-left">
                                    <span class="fw-semibold d-block text-truncate">{{ $ri->originLabel }}</span>
                                    <span class="ops-sub text-truncate">{{ $ri->requesterName ?? '—' }}</span>
                                    @if (in_array($ri->ref->id, $ahead, true))
                                        <x-ops.badge sm tone="teal" icon="ri-speed-line" label="Antecipado" data-tour="ri.antecipado" :hint="'Aberto pelo despacho de ' . $ri->destinationName . ' antes de a origem pedir'" />
                                    @endif
                                </td>
                                <td class="is-left">
                                    <span class="fw-semibold d-block text-truncate">{{ $ri->destinationName ?? '—' }}</span>
                                    <span class="ops-sub text-truncate">{{ $ri->executorName ?? 'Sem executor' }}</span>
                                </td>
                                <td class="is-left">
                                    <span class="d-block text-truncate" title="{{ $ri->requestMessage }}">{{ $ri->categoryLabel() ?? $ri->requestTypeName ?? '—' }}</span>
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
                                <td class="is-left" data-tour="ri.com-quem">
                                    <span class="d-block text-truncate">{{ $ri->stageHolderName ?? ($ri->effectiveStatus === \App\Enum\InternalReturnStatus::REQUESTED ? 'Fila do despacho' : '—') }}</span>
                                    @if ($ri->stageEnteredAt)
                                        <x-ops.date :date="$ri->stageEnteredAt" since hint="Há quanto tempo nesta etapa" />
                                    @endif
                                </td>
                                <td>
                                    {{-- Quem executa resolve na pilha da atividade, como qualquer D5; o detalhe abre pelo selo. --}}
                                    @if ($ri->executorUserId === (string) auth()->id() && in_array($ri->effectiveStatus, [\App\Enum\InternalReturnStatus::ASSIGNED, \App\Enum\InternalReturnStatus::IN_PROGRESS], true))
                                        <a class="btn btn-primary btn-sm ops-action" href="{{ route('services.internal_returns', ['service' => $ri->destinationServiceId]) }}"
                                            title="Abrir na pilha de RI da atividade, onde se encerra como as demais"><i class="ri-play-line" aria-hidden="true"></i> Resolver</a>
                                    @endif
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
