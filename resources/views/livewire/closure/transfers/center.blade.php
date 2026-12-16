@php
    $presenter      = \App\Services\Closure\ClosureDispatchRowPresenter::class;
    $typeTone       = ['P' => 'red', 'M' => 'green', 'F' => 'blue'];
    $typeHint       = ['P' => 'Passivo', 'M' => 'Meta atual', 'F' => 'Meta futura'];
    $statusLabels   = ['ACCEPTED' => ['Aceita', 'green'], 'REJECTED' => ['Rejeitada', 'red'], 'CANCELLED' => ['Cancelada', 'muted'], 'PENDING' => ['Pendente', 'amber']];
    $loadingTargets = 'search,type,scope,gotoPage,nextPage,previousPage,perPage,clearFilters,applyBulkSearch,selectAllFiltered,setTab';
    $hasCriteria    = trim($search) !== '' || $type !== 'all' || $bulkTerms !== [];
    $selectedCount  = count($selected);
    $pageIds        = $rows->filter(fn ($row) => !$row['blocked'])->pluck('state.id')->all();
    $allOnPage      = $pageIds !== [] && count(array_diff($pageIds, $selected)) === 0;
    $initials       = fn (?string $name) => collect(preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY))->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
@endphp

{{-- Transferência de atividade do Encerramento: lista operacional (docs/PADRAO_LISTAS_OPERACIONAIS.md). A unidade é a Ordem. --}}
<div class="closure-dash my-panel ops-list">

    <x-ops.hero :eyebrow="$isManager ? 'Despacho · Encerramento' : 'Serviço · Encerramento'" title="Transferência de Encerramento" subtitle="Passe Ordens exatas para outro usuário do Encerramento, uma a uma ou em massa. Não precisa de aprovação da gestão: quem recebe aceita ou rejeita, e quem enviou pode cancelar enquanto estiver pendente." />

    {{-- Cartões = atalhos para a aba/visão correspondente. --}}
    <div class="ops-stats">
        <x-ops.stat wire:key="tstat-mine" wire:click="showSend('mine')" tone="teal" icon="ri-list-check" label="Minhas Ordens transferíveis" :value="number_format($stats['mine'], 0, ',', '.')" :active="$tab === 'send' && $scope === 'mine'" title="Ordens que estão com você e podem ser passadas adiante" />
        @if ($isManager)
            <x-ops.stat wire:key="tstat-team" wire:click="showSend('all')" tone="muted" icon="ri-team-line" label="Ordens da equipe" :value="number_format($stats['team'], 0, ',', '.')" :active="$tab === 'send' && $scope === 'all'" title="Todas as Ordens em trabalho com algum responsável: a gestão reatribui direto, sem aceite" />
        @endif
        <x-ops.stat wire:key="tstat-received" wire:click="setTab('received')" tone="red" icon="ri-inbox-archive-line" label="Para eu decidir" :value="number_format($stats['received'], 0, ',', '.')" :active="$tab === 'received'" title="Transferências que chegaram para você aceitar ou rejeitar" />
        <x-ops.stat wire:key="tstat-sent" wire:click="setTab('sent')" tone="blue" icon="ri-send-plane-line" label="Enviadas pendentes" :value="number_format($stats['sent'], 0, ',', '.')" :active="$tab === 'sent'" title="Transferências suas aguardando o destinatário" />
        <x-ops.stat wire:key="tstat-moved" wire:click="setTab('history')" tone="green" icon="ri-checkbox-circle-line" label="Ordens movidas (30 dias)" :value="number_format($stats['moved'], 0, ',', '.')" :active="$tab === 'history'" title="Ordens que mudaram de responsável por transferência aceita nos últimos 30 dias" />
    </div>

    <x-closure.inbox-tabs class="mb-3" :active="$tab" :tabs="[
        ['key' => 'send', 'label' => 'Transferir', 'count' => $scope === 'all' ? $stats['team'] : $stats['mine'], 'tone' => 'teal', 'icon' => 'ri-exchange-line'],
        ['key' => 'received', 'label' => 'Recebidas', 'count' => $stats['received'], 'tone' => 'red', 'icon' => 'ri-inbox-archive-line'],
        ['key' => 'sent', 'label' => 'Enviadas', 'count' => $stats['sent'], 'tone' => 'blue', 'icon' => 'ri-send-plane-line'],
        ['key' => 'history', 'label' => 'Histórico', 'count' => $stats['moved'], 'tone' => 'muted', 'icon' => 'ri-history-line'],
    ]" />

    @if ($tab === 'send')
        <section class="ops-toolbar" aria-label="Filtros das Ordens">
            <div class="ops-toolbar-row">
                <x-ops.search wire:model.live.debounce.500ms="search" id="closure-transfer-search" placeholder="Ordem ou nota" label="Buscar por Ordem ou Nota" />
                <x-closure.bulk-search :terms="$bulkTerms" :open="$bulkOpen" />
                <x-ops.segmented name="closureTransferType" label="Tipo de Ordem" wire:model.live="type" :options="['all' => 'Todos', 'P' => 'Passivo', 'M' => 'Meta atual', 'F' => 'Meta futura']" />
                @if ($isManager)
                    <x-ops.segmented name="closureTransferScope" label="De quem são as Ordens" wire:model.live="scope" :options="['mine' => 'Minhas', 'all' => 'De todos']" />
                @endif

                <span class="ops-toolbar-spacer"></span>

                @if ($hasCriteria)
                    <button type="button" class="ops-chips-clear" wire:click="clearFilters"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar tudo</button>
                @endif
            </div>
            <x-closure.bulk-search-result :report="$report" />
        </section>

        <section class="mp-panel" aria-label="Ordens para transferir">
            <div class="mp-panel-head">
                <div>
                    <h2 class="mp-panel-title">{{ $scope === 'all' ? 'Ordens da equipe' : 'Minhas Ordens' }}</h2>
                    <div class="mp-panel-sub">{{ number_format($orders->total(), 0, ',', '.') }} {{ $orders->total() === 1 ? 'Ordem' : 'Ordens' }} que podem ser transferidas. Marque as exatas que quer passar adiante.</div>
                </div>
                <div class="ops-panel-actions">
                    <span class="mp-pill" wire:loading.delay wire:target="{{ $loadingTargets }}">Atualizando…</span>
                    <button type="button" class="btn btn-outline-secondary btn-sm btn-dash" wire:click="togglePage">{{ $allOnPage ? 'Limpar página' : 'Selecionar página' }}</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm btn-dash" wire:click="selectAllFiltered" wire:loading.attr="disabled" wire:target="selectAllFiltered">Selecionar todas filtradas ({{ number_format(min($orders->total(), \App\Http\Livewire\Closure\Transfers\Center::SELECT_ALL_LIMIT), 0, ',', '.') }})</button>
                </div>
            </div>

            <x-ops.skeleton wire:loading.delay.class.remove="d-none" wire:target="{{ $loadingTargets }}" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="7" />

            @if ($rows->isEmpty())
                <div class="mp-panel-body">
                    <x-closure.empty-state icon="ri-exchange-line"
                        :title="$hasCriteria ? 'Nenhuma Ordem para os filtros escolhidos' : ($scope === 'all' ? 'Nenhuma Ordem em trabalho com responsável' : 'Você não tem Ordens para transferir')"
                        :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais Ordens.' : 'Só Ordens atribuídas, em andamento, pausadas ou com depósito bloqueado/liberado podem ser transferidas.'" />
                    @if ($hasCriteria)
                        <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearFilters">Limpar filtros</button></div>
                    @endif
                </div>
            @else
                <div class="ops-table-wrap" wire:loading.delay.class="d-none" wire:target="{{ $loadingTargets }}">
                    <table class="table ops-table">
                        <colgroup>
                            <col style="width: 40px"><col style="width: 60px"><col style="width: 160px"><col style="width: 260px"><col style="width: 200px"><col style="width: 210px"><col style="width: 110px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th><input type="checkbox" class="form-check-input" @checked($allOnPage) wire:click="togglePage" aria-label="Selecionar ou limpar as Ordens da página"></th>
                                <th>Tipo</th>
                                <th class="is-left">Ordem / Nota</th>
                                <th class="is-left">Obra</th>
                                <th class="is-left">Responsável</th>
                                <th class="is-left">Status da atividade</th>
                                <th title="Há quanto tempo a Ordem está neste status">No status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php
                                    $state  = $row['state'];
                                    $order  = $state->Order;
                                    $holder = $state->CurrentHolderUser?->name;
                                    $since  = $state->entered_current_status_at;
                                @endphp
                                <tr wire:key="transfer-order-{{ $state->id }}" @class(['is-selected' => $row['selected'], 'ops-row-priority' => (bool) $state->priority]) @if ($row['blocked']) title="{{ $row['blocked'] }}" @endif>
                                    <td><input type="checkbox" class="form-check-input" @checked($row['selected']) @disabled($row['blocked']) wire:click="toggleState({{ $state->id }})" aria-label="Selecionar Ordem {{ $order?->ordem }}"></td>
                                    <td>
                                        @if ($row['type'])
                                            <x-ops.badge :tone="$typeTone[$row['type']] ?? 'muted'" mono :label="$row['type']" :hint="$typeHint[$row['type']] ?? ''" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td class="is-left">
                                        <div class="ops-note"><x-ops.copy :value="$order?->ordem" label="ordem" />{{ $order?->ordem ?? '—' }} @if ($state->priority)<i class="ri-flag-2-fill ops-priority-flag" title="Prioritária" aria-label="Prioritária"></i>@endif</div>
                                        <span class="ops-sub">Nota {{ $order?->Note?->note ?? '—' }}</span>
                                    </td>
                                    <td class="is-left">
                                        <div class="text-truncate fw-semibold" title="{{ $order?->Note?->lexp }}">{{ $order?->Note?->lexp ?: '—' }}</div>
                                        <span class="ops-sub text-truncate" title="{{ $order?->Note?->pep }}">{{ $order?->Note?->pep ?: '—' }}</span>
                                    </td>
                                    <td class="is-left">
                                        <div class="ops-person">
                                            <span class="ops-avatar" aria-hidden="true">{{ $holder ? $initials($holder) : '—' }}</span>
                                            <div class="min-w-0">
                                                <div class="text-truncate fw-semibold" title="{{ $holder ?? 'Sem responsável' }}">{{ $holder ?? 'Sem responsável' }}@if ($row['mine']) <span class="ops-sub">(você)</span>@endif</div>
                                                <span class="ops-sub text-truncate">{{ $state->CurrentHolderCompany?->name ?? '—' }}</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="is-left">
                                        <div class="ops-cell-stack">
                                            <x-ops.badge :tone="\App\Enum\ClosureOperationalStatus::toneFor($state->operational_status)" :label="\App\Enum\ClosureOperationalStatus::labelFor($state->operational_status)" :hint="$presenter::statusHint($state->operational_status)" />
                                            @if ($row['blocked'])
                                                <x-ops.badge sm tone="red" icon="ri-lock-line" label="Não pode transferir" :hint="$row['blocked']" />
                                            @endif
                                        </div>
                                    </td>
                                    <td><span class="ops-sub text-body" title="{{ $since ? 'Desde ' . $since->format('d/m/Y H:i') : '' }}">{{ $since ? $since->diffForHumans(null, true) : '—' }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <x-ops.pager :paginator="$orders" :per-page="$perPage" :sizes="\App\Http\Livewire\Closure\Transfers\Center::PER_PAGE_OPTIONS" />
        </section>

        {{-- Barra de seleção em lote: a seleção vive no servidor (marcar uma Ordem não faz requisição por linha além do próprio clique). --}}
        @if ($selectedCount > 0)
            <div class="ops-selection">
                <div class="ops-selection-count"><strong>{{ number_format($selectedCount, 0, ',', '.') }}</strong> {{ $selectedCount === 1 ? 'selecionada' : 'selecionadas' }}</div>
                <div class="ops-selection-actions">
                    <button type="button" class="btn btn-primary btn-sm" wire:click="openCompose" wire:loading.attr="disabled" wire:target="openCompose"><i class="ri-exchange-line" aria-hidden="true"></i> Transferir selecionadas</button>
                </div>
                <button type="button" class="ops-selection-clear" wire:click="clearSelection" aria-label="Limpar seleção"><i class="ri-close-line"></i></button>
            </div>
        @endif
    @else
        <section class="mp-panel" aria-label="Transferências">
            <div class="mp-panel-head">
                <div>
                    <h2 class="mp-panel-title">{{ ['received' => 'Para eu decidir', 'sent' => 'Enviadas por mim, pendentes', 'history' => 'Histórico de transferências'][$tab] }}</h2>
                    <div class="mp-panel-sub">
                        {{ $requests->count() }} {{ $requests->count() === 1 ? 'transferência' : 'transferências' }}.
                        @if ($tab === 'received') Aceitar move todas as Ordens ainda válidas para você. @elseif ($tab === 'sent') Enquanto pendente, as Ordens continuam com você. @else As últimas 100 em que você enviou ou recebeu. @endif
                    </div>
                </div>
            </div>

            @if ($requests->isEmpty())
                <div class="mp-panel-body">
                    <x-closure.empty-state icon="ri-exchange-line"
                        :title="$tab === 'received' ? 'Nada esperando a sua resposta' : ($tab === 'sent' ? 'Você não tem transferências pendentes' : 'Sem histórico ainda')"
                        :text="$tab === 'history' ? 'Transferências aceitas, rejeitadas e canceladas aparecem aqui.' : 'Para transferir, use a aba Transferir e marque as Ordens.'" />
                </div>
            @else
                <div class="ops-table-wrap">
                    <table class="table ops-table">
                        <colgroup><col style="width: 210px"><col style="width: 260px"><col><col style="width: 120px"><col style="width: 120px"><col style="width: 230px"></colgroup>
                        <thead>
                            <tr>
                                <th class="is-left">De → Para</th>
                                <th class="is-left">Ordens</th>
                                <th class="is-left">Motivo</th>
                                <th>Enviada</th>
                                <th>Situação</th>
                                <th><span class="visually-hidden">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($requests as $request)
                                @php
                                    $label    = $statusLabels[$request->status] ?? ['—', 'muted'];
                                    $items    = $request->Items;
                                    $skipped  = $items->where('result', 'SKIPPED')->count();
                                    $expanded = $expandedId === $request->id;
                                @endphp
                                <tr wire:key="transfer-request-{{ $tab }}-{{ $request->id }}">
                                    <td class="is-left">
                                        <div class="fw-semibold text-truncate" title="{{ $request->From?->name }}">{{ $request->From?->name ?? '—' }}</div>
                                        <span class="ops-sub text-truncate"><i class="ri-arrow-right-line" aria-hidden="true"></i> {{ $request->To?->name ?? '—' }}</span>
                                    </td>
                                    <td class="is-left">
                                        <div class="ops-chip-list">
                                            @foreach ($items->take(3) as $item)
                                                <x-ops.badge sm tone="muted" mono :label="$item->State?->Order?->ordem ?? '—'" :hint="'Nota ' . ($item->State?->Order?->Note?->note ?? '—')" />
                                            @endforeach
                                        </div>
                                        <button type="button" class="btn btn-outline-secondary btn-sm ops-action mt-1" wire:click="toggleExpand({{ $request->id }})" aria-expanded="{{ $expanded ? 'true' : 'false' }}">
                                            <i class="{{ $expanded ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line' }}" aria-hidden="true"></i> {{ $items->count() }} {{ $items->count() === 1 ? 'Ordem' : 'Ordens' }}
                                        </button>
                                        @if ($skipped)
                                            <x-ops.badge sm tone="red" icon="ri-error-warning-line" :label="$skipped . ' não movida(s)'" hint="Ordens que mudaram de dono ou de status antes do aceite" />
                                        @endif
                                    </td>
                                    <td class="is-left">
                                        <div class="pre-line">{{ $request->reason }}</div>
                                        @if ($request->decision_note)
                                            <span class="ops-sub"><strong>Resposta:</strong> {{ $request->decision_note }}</span>
                                        @endif
                                    </td>
                                    <td><x-ops.date :date="$request->created_at" time hint="Data e hora do envio" /></td>
                                    <td><x-ops.badge :tone="$label[1]" :label="$label[0]" /></td>
                                    <td>
                                        <div class="ops-buttons">
                                            @if ($request->isPending() && $tab === 'received')
                                                <button type="button" class="btn btn-primary btn-sm ops-action" wire:click="accept({{ $request->id }})" wire:loading.attr="disabled" wire:target="accept"><i class="ri-check-line" aria-hidden="true"></i> Aceitar</button>
                                                <button type="button" class="btn btn-outline-danger btn-sm ops-action" wire:click="askReject({{ $request->id }})"><i class="ri-close-line" aria-hidden="true"></i> Rejeitar</button>
                                            @elseif ($request->isPending() && $tab === 'sent')
                                                <button type="button" class="btn btn-outline-danger btn-sm ops-action" wire:click="cancel({{ $request->id }})" wire:loading.attr="disabled" wire:target="cancel"><i class="ri-close-circle-line" aria-hidden="true"></i> Cancelar transferência</button>
                                            @else
                                                <span class="ops-empty">—</span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                                @if ($expanded)
                                    <tr wire:key="transfer-request-items-{{ $request->id }}" class="ops-row-detail">
                                        <td colspan="6" class="is-left">
                                            <div class="ops-chip-list">
                                                @foreach ($items as $item)
                                                    <x-ops.badge wire:key="transfer-item-{{ $item->id }}" sm
                                                        :tone="$item->result === 'MOVED' ? 'green' : ($item->result === 'SKIPPED' ? 'red' : 'muted')"
                                                        :icon="$item->result === 'MOVED' ? 'ri-check-line' : ($item->result === 'SKIPPED' ? 'ri-error-warning-line' : null)"
                                                        :label="($item->State?->Order?->ordem ?? '—') . ' · Nota ' . ($item->State?->Order?->Note?->note ?? '—')"
                                                        :hint="$item->result === 'SKIPPED' ? $item->result_reason : ($item->result === 'MOVED' ? 'Movida para o destinatário' : 'Aguardando decisão')" />
                                                @endforeach
                                            </div>
                                            @foreach ($items->where('result', 'SKIPPED') as $item)
                                                <div class="ops-sub text-danger">{{ $item->State?->Order?->ordem }}: {{ $item->result_reason }}</div>
                                            @endforeach
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif

    {{-- Modal: destino e motivo. Mesma tela serve ao envio com aceite e à reatribuição direta da gestão. --}}
    @if ($composeOpen)
        <x-ops.modal title="Transferir {{ $selectedCount }} {{ $selectedCount === 1 ? 'Ordem' : 'Ordens' }}" close="closeCompose" eyebrow="Transferência de Encerramento">
            <div class="ops-chip-list mb-3">
                @foreach ($chosen as $state)
                    <x-ops.badge wire:key="chosen-{{ $state->id }}" sm tone="muted" :label="($state->Order?->ordem ?? '—') . ' · Nota ' . ($state->Order?->Note?->note ?? '—')" />
                @endforeach
                @if ($selectedCount > $chosen->count())
                    <span class="ops-sub">e mais {{ $selectedCount - $chosen->count() }}</span>
                @endif
            </div>

            <label for="transfer-user-search" class="form-label fw-semibold">Quem vai receber *</label>
            <input id="transfer-user-search" type="search" class="form-control form-control-sm mb-2" wire:model.live.debounce.300ms="userSearch" placeholder="Buscar usuário do Encerramento…" autocomplete="off">
            <select class="form-select mb-1" wire:model.live="toUserId" aria-label="Destinatário" size="{{ min(max($users->count(), 2), 6) }}">
                @foreach ($users as $user)
                    <option value="{{ $user->id }}" wire:key="transfer-user-{{ $user->id }}">{{ $user->name }}</option>
                @endforeach
            </select>
            @error('toUserId') <div class="text-danger small mb-2">{{ $message }}</div> @enderror

            @if ($isManager)
                <div class="form-check form-switch mt-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="transfer-direct" wire:model.live="direct" @disabled(!$allMine)>
                    <label class="form-check-label" for="transfer-direct">Reatribuir direto, sem aceite (gestão)</label>
                </div>
                <div class="ops-sub mb-1">
                    @if (!$allMine)
                        Há Ordens de outros responsáveis na seleção: só a reatribuição direta da gestão é possível.
                    @elseif ($direct)
                        As Ordens passam ao destinatário agora, sem ele aceitar.
                    @else
                        O destinatário recebe um pedido e decide aceitar ou rejeitar.
                    @endif
                </div>
            @endif

            <label for="transfer-reason" class="form-label fw-semibold mt-3">Motivo *</label>
            <textarea id="transfer-reason" class="form-control" rows="3" wire:model="reason" placeholder="Por que está passando estas Ordens?"></textarea>
            @error('reason') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
            @error('send') <div class="alert alert-warning mt-3 mb-0 py-2 small">{{ $message }}</div> @enderror

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeCompose">Cancelar</button>
                <button type="button" class="btn btn-primary fw-semibold" wire:click="send" wire:loading.attr="disabled" wire:target="send"><i class="ri-send-plane-line" aria-hidden="true"></i> {{ $isManager && $direct ? 'Transferir agora' : 'Enviar transferência' }}</button>
            </x-slot>
        </x-ops.modal>
    @endif

    {{-- Recibo da reatribuição direta. --}}
    @if ($receipt !== [])
        <x-ops.modal title="Recibo da transferência" close="closeReceipt" eyebrow="{{ $receipt['at'] }}">
            <p class="mb-2"><strong>{{ count($receipt['moved']) }}</strong> {{ count($receipt['moved']) === 1 ? 'Ordem passou' : 'Ordens passaram' }} para <strong>{{ $receipt['target'] }}</strong>. Motivo: <span class="pre-line">{{ $receipt['reason'] }}</span></p>
            @if ($receipt['moved'] !== [])
                <div class="ops-chip-list mb-3">
                    @foreach ($receipt['moved'] as $ordem)
                        <x-ops.badge wire:key="receipt-moved-{{ $ordem }}" sm tone="green" icon="ri-check-line" :label="$ordem" />
                    @endforeach
                </div>
            @endif
            @if ($receipt['skipped'] !== [])
                <div class="fw-semibold text-danger mb-1">Recusadas</div>
                @foreach ($receipt['skipped'] as $skipped)
                    <div class="ops-sub text-danger" wire:key="receipt-skipped-{{ $skipped['ordem'] }}">{{ $skipped['ordem'] }}: {{ $skipped['reason'] }}</div>
                @endforeach
            @endif
            <x-slot name="footer">
                <button type="button" class="btn btn-primary" wire:click="closeReceipt">Fechar</button>
            </x-slot>
        </x-ops.modal>
    @endif

    {{-- Rejeição: motivo opcional. --}}
    @if ($rejectingId)
        <x-ops.modal title="Rejeitar transferência" close="cancelReject" eyebrow="As Ordens continuam com quem enviou">
            <label for="transfer-reject-note" class="form-label fw-semibold">Motivo (opcional)</label>
            <textarea id="transfer-reject-note" class="form-control" rows="3" wire:model="rejectNote" placeholder="Explique para quem enviou"></textarea>
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="cancelReject">Voltar</button>
                <button type="button" class="btn btn-danger fw-semibold" wire:click="reject" wire:loading.attr="disabled" wire:target="reject">Confirmar rejeição</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
