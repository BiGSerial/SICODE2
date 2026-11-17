<div class="closure-dash my-panel ops-list report-search-page">

    <div class="container-fluid rs-shell">
        <header class="mp-hero">
            <div class="mp-hero-text">
                <div class="mp-eyebrow">Consultas · Central de Consulta</div>
                <h1 class="mp-hero-title">Buscar Nota / OV</h1>
                <p class="mp-hero-sub">
                    @if ($lists)
                        Nota <strong>{{ $lists->note }}</strong> · criada em {{ optional($lists->created_at)->format('d/m/Y H:i') }} · atualizada em {{ optional($lists->updated_at)->format('d/m/Y H:i') }}
                    @else
                        Visão consolidada de progresso, informes, ADS e documentos por serviço.
                    @endif
                </p>
            </div>
        </header>

    {{-- Busca --}}
    <section class="mp-filters filter-bar" aria-label="Buscar Nota ou OV">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-md-6 col-xl-4">
                <label for="searchInput" class="form-label small mb-1">Nota ou OV</label>
                <div class="input-group input-group-sm">
                    <input id="searchInput" class="form-control" type="search" placeholder="Informe a Nota/OV"
                        wire:model="search" wire:keydown.enter="findNote">
                    <button class="btn btn-primary" type="button" wire:click.prevent="findNote" wire:loading.attr="disabled" wire:target="findNote">
                        <i class="ri-search-line"></i> Buscar
                    </button>
                </div>
            </div>
        </div>
    </section>

    {{-- Esqueleto da busca: aparece assim que clica em Buscar (fica fora do @if porque na 1ª busca ainda não há ficha) --}}
    <div class="rs-stack mt-3" wire:loading.block wire:target="findNote" aria-hidden="true">
        <x-reports.skeleton variant="fields" :count="10" />
        <x-reports.skeleton variant="rows" :count="5" />
        <x-reports.skeleton variant="rows" :count="4" />
    </div>

    @if (!$lists)
        <section class="mp-panel mb-3" wire:loading.remove wire:target="findNote">
            @if (filled($search))
                <x-closure.empty-state icon="ri-search-eye-line" title="Nota/OV não encontrada" text="Confira o número informado e busque novamente." />
            @else
                <x-closure.empty-state icon="ri-search-line" title="Informe a Nota ou OV" text="Digite o número e busque para ver a ficha completa: produção por atividade, D5, obra, viabilidades, cancelamentos e arquivos." />
            @endif
        </section>
    @endif

    @if ($lists)
        {{-- DADOS DA NOTA --}}
        @php
            $cancellationRequests = $lists->CancellationRequests ?? collect();
            $validStatuses = [
                \App\Enum\CancellationRequestStatus::SUBMITTED->value,
                \App\Enum\CancellationRequestStatus::ASSIGNED->value,
                \App\Enum\CancellationRequestStatus::PAUSED->value,
                \App\Enum\CancellationRequestStatus::DONE->value,
            ];

            $noteCancel = $cancellationRequests
                ->filter(function ($req) use ($validStatuses, $lists) {
                    $status = $req->status?->value ?? $req->status;
                    $isValid = in_array($status, $validStatuses, true);
                    $isNoteScope = ($req->scope?->value ?? $req->scope) === \App\Enum\CancellationRequestScope::NOTE_FULL->value;
                    $noOrders = $req->Orders->isEmpty();
                    $isCurrentDone = $status === \App\Enum\CancellationRequestStatus::DONE->value && (bool) $lists->canceled;
                    $isOpen = in_array($status, [
                        \App\Enum\CancellationRequestStatus::SUBMITTED->value,
                        \App\Enum\CancellationRequestStatus::ASSIGNED->value,
                        \App\Enum\CancellationRequestStatus::PAUSED->value,
                    ], true);

                    return $isValid && ($isOpen || $isCurrentDone) && ($isNoteScope || $noOrders);
                })
                ->sortByDesc('created_at')
                ->first();

            $noteCancelStatus = $noteCancel?->status?->value ?? $noteCancel?->status;
            $noteCancelLabel = null;
            $noteCancelClass = '';

            if ($noteCancelStatus === \App\Enum\CancellationRequestStatus::SUBMITTED->value) {
                $noteCancelLabel = 'Solicitado Cancelamento';
                $noteCancelClass = 'is-submitted';
            } elseif (in_array($noteCancelStatus, [
                \App\Enum\CancellationRequestStatus::ASSIGNED->value,
                \App\Enum\CancellationRequestStatus::PAUSED->value,
            ], true)) {
                $noteCancelLabel = 'Em Cancelamento';
                $noteCancelClass = 'is-in-progress';
            } elseif ($noteCancelStatus === \App\Enum\CancellationRequestStatus::DONE->value) {
                $noteCancelLabel = 'Cancelado';
                $noteCancelClass = 'is-done';
            }

            $hasSapCancel = $lists->Orders->contains(function ($order) {
                return \Illuminate\Support\Str::startsWith($order->statusSist ?? '', ['CANC', 'ENTE', 'ENCE']);
            });

            $noteCancelDoneAt = $noteCancel?->closed_at;
            $noteCancelInconsistent = false;
            if ($noteCancelStatus === \App\Enum\CancellationRequestStatus::DONE->value
                && $noteCancelDoneAt
                && (int) $noteCancelDoneAt->diffInHours(now(), true) >= 24
                && !$hasSapCancel) {
                $noteCancelInconsistent = true;
            }
        @endphp

        @php
            $tone = fn ($class) => \App\Support\Ops\BootstrapTone::tone($class);
            $lastDate = (new \App\Helpers\DaysLeft($lists))->getLastDate();
            $d5Items = ($lists->FiveNotes ?? collect())
                ->merge($lists->LegacyFiveNote ? collect([$lists->LegacyFiveNote]) : collect())
                ->unique('id')
                ->values();
            $cancelTone = ['is-submitted' => 'amber', 'is-in-progress' => 'blue', 'is-done' => 'red'];
            // A ficha carrega em sequência: só a próxima seção pendente dispara o carregamento (wire:init); as demais esperam com o esqueleto.
            $nextSection = collect(\App\Http\Livewire\Reports\Search::SECTIONS)->first(fn ($section) => !($loaded[$section] ?? false));
        @endphp

        <div class="rs-stack mt-3" wire:loading.remove wire:target="findNote">
            {{-- DADOS DA NOTA --}}
            <section class="mp-panel">
                <div class="mp-panel-head">
                    <div>
                        <h3 class="mp-panel-title">Nota/OV {{ $lists->note }}</h3>
                        <div class="mp-panel-sub">{{ $lists->rubrica }}@if ($lists->lexp) · {{ $lists->lexp }}@endif</div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        @if ($noteCancel && $noteCancelLabel)
                            <a href="{{ route('cancellations.show', ['request' => $noteCancel->id]) }}" target="_blank" rel="noopener"
                                class="ops-badge tone-{{ $noteInconsistentTone = $noteCancelInconsistent ? 'red' : ($cancelTone[$noteCancelClass] ?? 'amber') }}">
                                <i class="ri-alarm-warning-line" aria-hidden="true"></i> {{ $noteCancelLabel }}@if ($noteCancelInconsistent) · Inconsistente @endif
                            </a>
                        @endif
                        @if ($hasProtestOverview)
                            <a href="{{ route('protests.common.note', ['note' => $lists->id]) }}" target="_blank" class="btn btn-outline-secondary btn-sm">
                                <i class="ri-external-link-line"></i> Detalhes do Protesto
                            </a>
                        @endif
                    </div>
                </div>
                <div class="mp-panel-body">
                    @php
                        // Prazo da obra: mostra se está vencido ou quantos dias faltam (tom vermelho / âmbar / verde).
                        $prazoTone = 'muted';
                        $prazoSub  = null;
                        try {
                            $prazoDate = \Carbon\Carbon::createFromFormat('d/m/Y', (string) $lastDate)->startOfDay();
                            $prazoDays = (int) now()->startOfDay()->diffInDays($prazoDate, false);
                            $prazoTone = $prazoDays < 0 ? 'red' : ($prazoDays <= 7 ? 'amber' : 'green');
                            $prazoSub  = $prazoDays < 0 ? 'Vencido há ' . abs($prazoDays) . ($prazoDays === -1 ? ' dia' : ' dias') : ($prazoDays === 0 ? 'Vence hoje' : 'Vence em ' . $prazoDays . ($prazoDays === 1 ? ' dia' : ' dias'));
                        } catch (\Throwable) {
                        }
                        $criticidade = $lists->txpriority;
                    @endphp

                    {{-- Indicadores em destaque --}}
                    <div class="rs-kpis">
                        <div class="rs-kpi tone-teal">
                            <span class="rs-kpi-ico"><i class="ri-flag-2-line" aria-hidden="true"></i></span>
                            <div>
                                <div class="rs-field-key">Status atual</div>
                                <div class="rs-kpi-val">{{ $lists->nstats ?: '—' }}</div>
                            </div>
                        </div>
                        <div class="rs-kpi tone-{{ $prazoTone }}">
                            <span class="rs-kpi-ico"><i class="ri-calendar-event-line" aria-hidden="true"></i></span>
                            <div>
                                <div class="rs-field-key">Prazo da obra</div>
                                <div class="rs-kpi-val">{{ $lastDate ?: '—' }}</div>
                                @if ($prazoSub)<div class="rs-kpi-sub">{{ $prazoSub }}</div>@endif
                            </div>
                        </div>
                        <div class="rs-kpi tone-{{ filled($criticidade) ? 'red' : 'muted' }}">
                            <span class="rs-kpi-ico"><i class="ri-alarm-warning-line" aria-hidden="true"></i></span>
                            <div>
                                <div class="rs-field-key">Criticidade</div>
                                <div class="rs-kpi-val">{{ filled($criticidade) ? $criticidade : 'Sem criticidade' }}</div>
                            </div>
                        </div>
                        <div class="rs-kpi tone-{{ $lists->mmgd ? 'amber' : 'muted' }}">
                            <span class="rs-kpi-ico"><i class="ri-sun-line" aria-hidden="true"></i></span>
                            <div>
                                <div class="rs-field-key">MMGD</div>
                                <div class="rs-kpi-val">{{ $lists->mmgd ? 'SIM' : 'NÃO' }}</div>
                                <div class="rs-kpi-sub">Micro e minigeração distribuída</div>
                            </div>
                        </div>
                    </div>

                    {{-- Classificação da nota --}}
                    <div class="rs-fields mt-3">
                        <div class="rs-field has-ico"><span class="rs-field-ico"><i class="ri-price-tag-3-line" aria-hidden="true"></i></span><div><div class="rs-field-key">Rubrica</div><div class="rs-field-val">{{ $lists->rubrica ?: '—' }}</div></div></div>

                        @if ($lists->type_note == 2)
                            <div class="rs-field has-ico"><span class="rs-field-ico"><i class="ri-home-4-line" aria-hidden="true"></i></span><div><div class="rs-field-key">Grupo 1</div><div class="rs-field-val">{{ $lists->group1 ?: '—' }}</div></div></div>
                            <div class="rs-field has-ico"><span class="rs-field-ico"><i class="ri-flashlight-line" aria-hidden="true"></i></span><div><div class="rs-field-key">Grupo 2</div><div class="rs-field-val">{{ $lists->group2 ?: '—' }}</div></div></div>
                            <div class="rs-field has-ico"><span class="rs-field-ico"><i class="ri-git-branch-line" aria-hidden="true"></i></span><div><div class="rs-field-key">Grupo 4</div><div class="rs-field-val">{{ $lists->group4 ?: '—' }}</div></div></div>
                            <div class="rs-field has-ico"><span class="rs-field-ico"><i class="ri-shield-flash-line" aria-hidden="true"></i></span><div><div class="rs-field-key">Grupo 5</div><div class="rs-field-val">{{ $lists->group5 ?: '—' }}</div></div></div>
                        @endif

                        <div class="rs-field has-ico"><span class="rs-field-ico"><i class="ri-file-text-line" aria-hidden="true"></i></span><div><div class="rs-field-key">Descrição</div><div class="rs-field-val">{{ $lists->numPedido ?: '—' }}</div></div></div>
                        <div class="rs-field has-ico"><span class="rs-field-ico"><i class="ri-map-pin-2-line" aria-hidden="true"></i></span><div><div class="rs-field-key">Município</div><div class="rs-field-val">{{ $lists->lexp ?: '—' }}</div></div></div>
                        <div class="rs-field has-ico"><span class="rs-field-ico"><i class="ri-map-2-line" aria-hidden="true"></i></span><div><div class="rs-field-key">Região</div><div class="rs-field-val">{{ $lists->City?->regiao ?: '—' }}</div></div></div>
                        <div class="rs-field has-ico"><span class="rs-field-ico"><i class="ri-community-line" aria-hidden="true"></i></span><div><div class="rs-field-key">Regional</div><div class="rs-field-val">{{ $lists->City?->regional ?: '—' }}</div></div></div>

                        @if ($lists->type_note == 1)
                            <div class="rs-field has-ico"><span class="rs-field-ico"><i class="ri-building-2-line" aria-hidden="true"></i></span><div><div class="rs-field-key">Centro de trabalho</div><div class="rs-field-val">{{ $lists->centerjob ?: '—' }}</div></div></div>
                        @endif

                        <div class="rs-field is-wide has-ico">
                            <span class="rs-field-ico"><i class="ri-links-line" aria-hidden="true"></i></span>
                            <div class="rs-field-body">
                            <div class="rs-field-key">D5 associadas</div>
                            <div class="rs-field-val">
                                @forelse ($d5Items as $fiveNote)
                                    @php
                                        // A D5 se liga a UM informe (report) + escopo. Fiscalização/Pagamento/Publicação são
                                        // atividades relacionadas (etapas de execução), não uma dimensão separada de vínculo.
                                        $d5Links = collect();
                                        if ($fiveNote->work_report_id) {
                                            $reportScopes = collect($fiveNote->WorkReport?->selected_final_scopes ?? [])->filter()->values();
                                            if ($reportScopes->isEmpty()) {
                                                $reportScopes = collect(['general']);
                                            }
                                            foreach ($reportScopes as $reportScope) {
                                                $scope = match ($reportScope) {
                                                    'connection' => ['label' => 'Ligação', 'tone' => 'amber'],
                                                    'network'    => ['label' => 'Rede', 'tone' => 'green'],
                                                    default      => ['label' => 'Geral', 'tone' => 'green'],
                                                };
                                                $d5Links->push([
                                                    'report'      => $fiveNote->work_report_id,
                                                    'scope'       => $scope['label'],
                                                    'scope_tone'  => $scope['tone'],
                                                    'status'      => $fiveNote->WorkReport?->current_status_label,
                                                    'status_tone' => $tone($fiveNote->WorkReport?->current_status_class),
                                                ]);
                                            }
                                        }
                                        if (!$fiveNote->work_report_id) {
                                            $d5LinkedFlows = ($fiveNote->productions ?? collect())
                                                ->flatMap(fn ($d5Production) => ($d5Production->WorkReportFlowProductions ?? collect())
                                                    ->where('is_current', true)
                                                    ->whereNotNull('work_report_id'))
                                                // O mesmo informe pode estar linkado por mais de uma produção
                                                // (fiscalização e pagamento, por exemplo) - mostra uma vez só.
                                                ->unique('work_report_id');

                                            foreach ($d5LinkedFlows as $d5Flow) {
                                                $scope = match ($d5Flow->final_scope) {
                                                    'connection' => ['label' => 'Ligação', 'tone' => 'amber'],
                                                    'network'    => ['label' => 'Rede', 'tone' => 'green'],
                                                    default      => ['label' => 'Geral', 'tone' => 'green'],
                                                };
                                                $d5Links->push([
                                                    'report'      => $d5Flow->work_report_id,
                                                    'scope'       => $scope['label'],
                                                    'scope_tone'  => $scope['tone'],
                                                    'status'      => $d5Flow->WorkReport?->current_status_label,
                                                    'status_tone' => $tone($d5Flow->WorkReport?->current_status_class),
                                                ]);
                                            }
                                        }
                                    @endphp
                                    @forelse ($d5Links as $d5Link)
                                        <div class="rs-d5-row">
                                            <button type="button" class="rs-d5-open rs-click" wire:click.prevent="$dispatchTo('components.d5.d5details', 'openD5Details', [{{ $lists->id }}, {{ $fiveNote->id }}])" title="Ver detalhes da D5">
                                                {{ $fiveNote->note_d5 ?: 'A GERAR D5' }} <i class="ri-eye-line" aria-hidden="true"></i>
                                            </button>
                                            @if ($d5Link['report'])
                                                <x-ops.informe-tag :id="$d5Link['report']" :scopes="[['label' => $d5Link['scope'], 'tone' => $d5Link['scope_tone'], 'hint' => 'Informe de obra ao qual esta D5 está ligada']]" compact />
                                            @endif
                                            <x-ops.badge sm :tone="$d5Link['status_tone']" :label="$d5Link['status'] ?: 'Status indisponível'" />
                                        </div>
                                    @empty
                                        <div class="rs-d5-row">
                                            <button type="button" class="rs-d5-open rs-click" wire:click.prevent="$dispatchTo('components.d5.d5details', 'openD5Details', [{{ $lists->id }}, {{ $fiveNote->id }}])" title="Ver detalhes da D5">
                                                {{ $fiveNote->note_d5 ?: 'A GERAR D5' }} <i class="ri-eye-line" aria-hidden="true"></i>
                                            </button>
                                            <x-ops.badge sm tone="muted" label="Legada / Nota" />
                                        </div>
                                    @endforelse
                                @empty
                                    <span class="ops-empty">—</span>
                                @endforelse
                            </div>
                            </div>
                        </div>

                        @if ($lists->Protests->count())
                            <div class="rs-field is-wide has-ico">
                                <span class="rs-field-ico"><i class="ri-customer-service-2-line" aria-hidden="true"></i></span>
                                <div class="rs-field-body">
                                    <div class="rs-field-key">Reclamação</div>
                                    <div class="rs-field-val">
                                        @foreach ($lists->Protests as $protest)
                                            <div class="rs-d5-row">
                                                <span>{{ $protest->nota }} · {{ $protest->tipoNota }}</span>
                                                <a href="{{ route('protests.dispatch.view_only', ['protest' => $protest->nota]) }}" target="_blank" class="btn btn-outline-secondary btn-sm" title="Abrir reclamação">
                                                    <i class="ri-external-link-line"></i>
                                                </a>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </section>

            <div class="row g-3">
                {{-- ORDENS (já vêm com Operations) --}}
                <div class="col-12 col-xl-7">
                    <div class="rs-stack">
                        @forelse ($lists->Orders as $order)
                            @php
                                $orderCancellation = $lists->CancellationRequests
                                    ->filter(fn ($req) => $req->Orders->contains('id', $order->id))
                                    ->filter(function ($req) use ($order, $validStatuses) {
                                        $status = $req->status?->value ?? $req->status;
                                        $isCurrentDone = $status === \App\Enum\CancellationRequestStatus::DONE->value && (bool) $order->canceled;
                                        $isOpen = in_array($status, [
                                            \App\Enum\CancellationRequestStatus::SUBMITTED->value,
                                            \App\Enum\CancellationRequestStatus::ASSIGNED->value,
                                            \App\Enum\CancellationRequestStatus::PAUSED->value,
                                        ], true);

                                        return in_array($status, $validStatuses, true) && ($isOpen || $isCurrentDone);
                                    })
                                    ->sortByDesc('created_at')
                                    ->first();

                                $orderCancelStatus = $orderCancellation?->status?->value ?? $orderCancellation?->status;
                                $orderCancelLabel = null;
                                $orderCancelClass = '';

                                if ($orderCancelStatus === \App\Enum\CancellationRequestStatus::SUBMITTED->value) {
                                    $orderCancelLabel = 'Solicitado Cancelamento';
                                    $orderCancelClass = 'is-submitted';
                                } elseif (in_array($orderCancelStatus, [
                                    \App\Enum\CancellationRequestStatus::ASSIGNED->value,
                                    \App\Enum\CancellationRequestStatus::PAUSED->value,
                                ], true)) {
                                    $orderCancelLabel = 'Em Cancelamento';
                                    $orderCancelClass = 'is-in-progress';
                                } elseif ($orderCancelStatus === \App\Enum\CancellationRequestStatus::DONE->value) {
                                    $orderCancelLabel = 'Cancelado';
                                    $orderCancelClass = 'is-done';
                                }

                                $closed = \Illuminate\Support\Str::startsWith($order->statusSist ?? '', ['ENTE', 'ENCE']);
                                $orderStatusCode = $order->statusSist ? explode(' ', $order->statusSist)[0] : '';
                            @endphp
                            <section class="mp-panel" wire:key="order-{{ $order->id }}">
                                <div class="mp-panel-head">
                                    <div>
                                        <h3 class="mp-panel-title">Ordem {{ $order->ordem }}</h3>
                                        <div class="mp-panel-sub">{{ $order->Operations->count() ? $order->Operations->count() . ' ' . ($order->Operations->count() === 1 ? 'operação' : 'operações') : 'Sem operações' }}{{ $closed ? ' · encerrada' : '' }}</div>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2 align-items-center">
                                        @if ($orderStatusCode)
                                            <x-ops.badge :tone="$closed ? 'muted' : 'teal'" :label="$orderStatusCode" hint="Status do sistema" />
                                        @endif
                                        @if ($orderCancellation && $orderCancelLabel)
                                            <a class="ops-badge tone-{{ $cancelTone[$orderCancelClass] ?? 'amber' }}" href="{{ route('cancellations.show', ['request' => $orderCancellation->id]) }}" target="_blank" rel="noopener">
                                                <i class="ri-alarm-warning-line" aria-hidden="true"></i> {{ $orderCancelLabel }}
                                            </a>
                                        @endif
                                    </div>
                                </div>

                                @php
                                    $closedTitle = \Illuminate\Support\Str::startsWith($order->statusSist ?? '', 'ENCE') ? 'Ordem encerrada' : 'Ordem encerrada tecnicamente';
                                @endphp

                                @if (!$order->Operations->count())
                                    <x-closure.empty-state
                                        :icon="$closed ? 'ri-lock-2-line' : 'ri-list-check-2'"
                                        :title="$closed ? $closedTitle : 'Sem operações para essa ordem'" />
                                @else
                                    {{-- Ordem encerrada: as operações ficam sob um véu verde desfocado; com o mouse (ou foco/toque) o véu abre e dá para ler. --}}
                                    <div @class(['rs-closed' => $closed]) @if ($closed) tabindex="0" title="Passe o mouse para ler as operações" @endif>
                                        <div class="table-responsive">
                                            <table class="table table-sm align-middle mb-0 mp-table rs-grad">
                                                <colgroup>
                                                    <col class="col-pct-8"><col><col class="col-pct-10"><col class="col-pct-10"><col class="col-pct-10"><col class="col-pct-10"><col class="col-pct-10"><col class="col-pct-10">
                                                </colgroup>
                                                <thead>
                                                    <tr>
                                                        <th scope="col">Operação</th>
                                                        <th scope="col">Descrição</th>
                                                        <th scope="col">Status</th>
                                                        <th scope="col">CenTrab</th>
                                                        <th scope="col">Ini. plan.</th>
                                                        <th scope="col">Fim plan.</th>
                                                        <th scope="col">Ini. real</th>
                                                        <th scope="col">Fim real</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($order->Operations->sortBy('operacao') as $op)
                                                        @php
                                                            // Status da operação no SAP: CONF verde · CNPA amarelo · CANC vermelho · LIB azul · ABER claro · ENT/ENC cinza.
                                                            $opCode = $op->status ? explode(' ', $op->status)[0] : '';
                                                            [$opTone, $opShade] = match (true) {
                                                                $opCode === 'CONF' => ['green', ''],
                                                                $opCode === 'CNPA' => ['amber', ''],
                                                                str_starts_with($opCode, 'CANC') => ['red', ''],
                                                                $opCode === 'LIB' => ['blue', ''],
                                                                $opCode === 'ABER' => ['muted', 'is-light'],
                                                                str_starts_with($opCode, 'ENT'), str_starts_with($opCode, 'ENC') => ['secondary', 'is-strong'],
                                                                default => ['muted', 'is-light'],
                                                            };
                                                        @endphp
                                                        <tr class="tone-{{ $opTone }} {{ $opShade }}">
                                                            <td class="fw-bold">{{ $op->operacao }}</td>
                                                            <td>{{ $op->descOperacao }}</td>
                                                            <td>@if ($op->status)<x-ops.badge sm :tone="$opTone" :label="$opCode" :hint="$op->status" />@else <span class="ops-empty">—</span>@endif</td>
                                                            <td>{{ $op->cenTrab ?: '—' }}</td>
                                                            <td><x-ops.date :date="$op->inicioPlanejado" /></td>
                                                            <td><x-ops.date :date="$op->fimPlanejado" /></td>
                                                            <td><x-ops.date :date="$op->inicioReal" /></td>
                                                            <td><x-ops.date :date="$op->fimReal" /></td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                        @if ($closed)
                                            <div class="rs-closed-veil">
                                                <span class="rs-closed-label"><i class="ri-lock-2-line" aria-hidden="true"></i> {{ $closedTitle }}</span>
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </section>
                        @empty
                            <section class="mp-panel">
                                <div class="mp-panel-head"><div><h3 class="mp-panel-title">Ordens</h3></div></div>
                                <x-closure.empty-state icon="ri-file-list-3-line" title="Sem ordens nesta nota" />
                            </section>
                        @endforelse
                    </div>
                </div>

                <div class="col-12 col-xl-5">
                    <div class="rs-stack">
                        {{-- ARQUIVOS (download/zip via HTTP) --}}
                        @if ($loaded['files'] ?? false)
                        <section class="mp-panel">
                            <div class="mp-panel-head">
                                <div>
                                    <h3 class="mp-panel-title">Arquivos</h3>
                                    <div class="mp-panel-sub">{{ $lists->Files->count() }} {{ $lists->Files->count() === 1 ? 'arquivo' : 'arquivos' }} na nota</div>
                                </div>
                                @can('admin')
                                    <div class="d-flex gap-2">
                                        <button class="btn btn-outline-secondary btn-sm" title="Novo arquivo" wire:click.prevent="$dispatchTo('files.manager.createfiles', 'createFile', [{{ $lists->id }}])">
                                            <i class="ri-add-line"></i> Novo
                                        </button>
                                        <button class="btn btn-outline-secondary btn-sm" title="Atualizar lista" wire:click="$dispatch('update_list')">
                                            <i class="ri-refresh-line"></i>
                                        </button>
                                    </div>
                                @endcan
                            </div>

                            @if ($lists->Files->count())
                                <div wire:key="attachments-note-{{ $lists?->id ?? 'empty' }}">
                                    <x-files.note-attachments :files="$lists->Files" selectionModel="selectedFiles" />
                                </div>
                                <div class="mp-panel-foot rs-files-foot">
                                    <span class="small text-muted">Selecionados: <strong>{{ count($selectedFiles) }}</strong></span>
                                    <div class="d-flex gap-2">
                                        <button class="btn btn-outline-secondary btn-sm" wire:click="$set('selectedFiles', [])">Limpar seleção</button>
                                        <button class="btn btn-primary btn-sm" wire:click.prevent="zipFiles" wire:loading.attr="disabled" wire:target="zipFiles">
                                            <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" wire:loading wire:target="zipFiles"></span>
                                            <i class="ri-download-cloud-2-line" wire:loading.remove wire:target="zipFiles"></i> Baixar selecionados
                                        </button>
                                    </div>
                                </div>
                            @else
                                <x-closure.empty-state icon="ri-folder-open-line" title="Sem arquivos" text="Nenhum arquivo anexado a esta nota." />
                            @endif
                        </section>
                        @else
                            <div wire:key="sk-files-{{ $nextSection === 'files' ? 'go' : 'wait' }}" @if ($nextSection === 'files') wire:init="loadSection('files')" @endif aria-hidden="true">
                                <x-reports.skeleton variant="rows" :count="4" />
                            </div>
                        @endif

                        {{-- STATUS HISTÓRICO (único sob demanda; outro banco) --}}
                        <section class="mp-panel">
                            <div class="mp-panel-head">
                                <div>
                                    <h3 class="mp-panel-title">Status histórico</h3>
                                    <div class="mp-panel-sub">Carregado sob demanda</div>
                                </div>
                                <button class="btn btn-outline-secondary btn-sm" wire:click="loadHistorico" wire:loading.attr="disabled" wire:target="loadHistorico">
                                    <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" wire:loading wire:target="loadHistorico"></span>
                                    <i class="ri-history-line" wire:loading.remove wire:target="loadHistorico"></i> {{ $historico ? 'Recarregar' : 'Carregar' }}
                                </button>
                            </div>

                            {{-- Esqueleto só deste painel, enquanto o histórico carrega --}}
                            <div class="mp-panel-body" wire:loading.block wire:target="loadHistorico" aria-hidden="true">
                                <div class="d-grid gap-2"><span class="rs-skel is-row"></span><span class="rs-skel is-row"></span><span class="rs-skel is-row"></span></div>
                            </div>

                            <div wire:loading.remove wire:target="loadHistorico">
                                @if ($historico && $historico->count())
                                    <div class="table-responsive">
                                        <table class="table table-sm align-middle mb-0 mp-table">
                                            <colgroup><col class="col-pct-30"><col class="col-pct-12"><col><col class="col-pct-26"></colgroup>
                                            <thead>
                                                <tr>
                                                    <th scope="col">Data</th>
                                                    <th scope="col">Nstats</th>
                                                    <th scope="col">Descrição</th>
                                                    <th scope="col">Usuário</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($historico as $hist)
                                                    <tr class="{{ $loop->first ? 'rs-row-current' : '' }}">
                                                        <td><x-ops.date :date="$hist->dt_stats" :time="true" /></td>
                                                        <td><x-ops.badge sm mono :tone="$loop->first ? 'teal' : 'muted'" :label="$hist->num_stat" /></td>
                                                        <td>{{ $hist->status }}</td>
                                                        <td>{{ $hist->transicao_usuario }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @else
                                    <x-closure.empty-state icon="ri-history-line" title="Histórico não carregado" text="Use “Carregar” para consultar os status da nota." />
                                @endif
                            </div>
                        </section>
                    </div>
                </div>
            </div>

            @if ($loaded['production'] ?? false)
            {{-- PRODUÇÃO: linha do tempo das atividades (da mais antiga para a mais nova), com o ícone do status em cada marco --}}
            @php
                $searchWorkReportIds = ($lists->WorkForms ?? collect())->pluck('id')->map(fn ($id) => (int) $id);
                $visibleProductions = $lists->Productions->filter(function ($production) use ($searchWorkReportIds) {
                    $currentLinks = $production->relationLoaded('WorkReportFlowProductions') ? $production->WorkReportFlowProductions->where('is_current', true) : collect();

                    return $searchWorkReportIds->isEmpty() || $currentLinks->isEmpty() || $currentLinks->contains(fn ($link) => $searchWorkReportIds->contains((int) $link->work_report_id));
                })
                    ->sortBy(fn ($production) => [$production->dispatch_at?->timestamp ?? PHP_INT_MAX, $production->id])
                    ->values();
            @endphp
            <section class="mp-panel">
                <div class="mp-panel-head">
                    <div>
                        <h3 class="mp-panel-title">Produção</h3>
                        <div class="mp-panel-sub">Linha do tempo das atividades desta nota, da mais antiga para a mais recente</div>
                    </div>
                    <span class="mp-pill">{{ $visibleProductions->count() }} {{ $visibleProductions->count() === 1 ? 'atividade' : 'atividades' }}</span>
                </div>

                @if ($visibleProductions->count())
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0 mp-table rs-timeline">
                            <colgroup>
                                <col class="col-pct-5"><col class="col-pct-7"><col class="col-pct-11"><col class="col-pct-15"><col class="col-pct-9"><col class="col-pct-9"><col class="col-pct-8"><col class="col-pct-8"><col class="col-pct-5"><col class="col-pct-11"><col class="col-pct-7"><col class="col-pct-5">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th scope="col"><span class="visually-hidden">Marco</span></th>
                                    <th scope="col"><span class="visually-hidden">Selo</span></th>
                                    <th scope="col">Atividade</th>
                                    <th scope="col">Responsável</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Despacho</th>
                                    <th scope="col">Atribuído</th>
                                    <th scope="col">Conclusão</th>
                                    <th scope="col">Parado</th>
                                    <th scope="col">Resultado</th>
                                    <th scope="col">Contagem</th>
                                    <th scope="col"><span class="visually-hidden">Ações</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($visibleProductions as $p)
                                    @php
                                        $currentFlowLinks = $p->relationLoaded('WorkReportFlowProductions')
                                            ? $p->WorkReportFlowProductions->where('is_current', true)
                                            : collect();
                                        $finalScopes = $currentFlowLinks->pluck('final_scope')->filter()->unique()->values();
                                        $currentWorkReportIds = $currentFlowLinks->pluck('work_report_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
                                        // Finais e parciais são tabelas diferentes: o número pode coincidir, então nunca se misturam numa lista só.
                                        $partialInformIds = $p->partialInforms->pluck('id')->map(fn ($id) => (int) $id)->unique()->values();
                                        $pStatus = \App\Custom\Notestatus::status($p->status);
                                        $pTone = $tone($pStatus->colorbg);
                                        // Marco da linha do tempo: finalizado fica estático (verde); em atividade pulsa na cor do status;
                                        // em pausa brilha em âmbar.
                                        $pCode = (int) $p->status;
                                        $pState = match (true) {
                                            $pCode === 4 => 'is-paused',
                                            in_array($pCode, [2, 3, 9, 10, 14, 18, 26, 27, 30], true) => 'is-active',
                                            default => '',
                                        };
                                        $pNodeTone = $pCode === 4 ? 'amber' : $pTone;
                                    @endphp
                                    <tr wire:key="prod-{{ $p->id }}" class="tone-{{ $pNodeTone }}">
                                        <td class="rs-tl-cell">
                                            <span class="rs-tl-node tone-{{ $pNodeTone }} {{ $pState }}" title="{{ $pStatus->status }}">
                                                <i class="{{ $pStatus->icon ?? 'ri-checkbox-blank-circle-line' }}" aria-hidden="true"></i>
                                            </span>
                                        </td>
                                        <td>
                                            @php
                                                $actCodes = collect()
                                                    ->when($p->d5, fn ($c) => $c->push(['label' => 'RI', 'key' => 'ri', 'hint' => 'Retorno interno']))
                                                    ->when($p->dfive, fn ($c) => $c->push(['label' => 'D5', 'key' => 'd5', 'hint' => 'D5']))
                                                    ->when($p->partial, fn ($c) => $c->push(['label' => 'P', 'key' => 'partial', 'hint' => 'Parcial']))
                                                    ->when(! $p->partial && $finalScopes->isNotEmpty(), fn ($c) => $c->push(...$finalScopes->map(fn ($sc) => [
                                                        'label' => 'F',
                                                        'key'   => $sc === 'connection' ? 'connection' : 'final',
                                                        'hint'  => $sc === 'connection' ? 'Final Ligação' : 'Final',
                                                    ])->all()))
                                                    ->all();
                                                // Uma etiqueta por informe da atividade (siglas em cima, nº embaixo); sem informe, só as siglas e a linha de baixo em branco.
                                                $actInformIds = $currentWorkReportIds->merge($partialInformIds)->all();
                                            @endphp
                                            @if ($actCodes || $actInformIds)
                                                <div class="rs-badge-row">
                                                    @forelse ($actInformIds as $informId)
                                                        <x-ops.informe-tag :id="$informId" :codes="$actCodes" compact />
                                                    @empty
                                                        <x-ops.informe-tag :codes="$actCodes" compact />
                                                    @endforelse
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="fw-bold">{{ $p->Service?->service ?? 'Desconhecido' }}</div>
                                        </td>
                                        <td>
                                            <div class="rs-person">
                                                <x-user.avatar :user="$p->User" />
                                                <div class="rs-person-body">
                                                    @php $userRemoved = (bool) $p->User?->trashed(); @endphp
                                                    <div class="rs-person-name fw-semibold {{ $userRemoved ? 'text-muted' : '' }}">{{ \Illuminate\Support\Str::title(\Illuminate\Support\Str::lower($p->User?->name ?? 'Desconhecido')) }}@if ($userRemoved) <span class="rs-person-removed">· removido</span>@endif</div>
                                                    <div class="rs-person-company small text-muted">
                                                        @if ($p->User?->email && !$userRemoved)
                                                            <button type="button" class="rs-teams rs-click" title="Abrir conversa no Teams"
                                                                onclick="window.open('msteams://teams.microsoft.com/l/chat/0/0?users={{ $p->User?->email }}', '_blank')">
                                                                <i class="bx bxl-microsoft-teams" aria-hidden="true"></i>
                                                            </button>
                                                        @endif
                                                        <span>{{ \Illuminate\Support\Str::title(\Illuminate\Support\Str::lower($p->Company?->name ?? 'Desconhecida')) }}</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <button type="button" class="rs-status-btn rs-click" title="Ver histórico de status da atividade"
                                                wire:click.prevent="$dispatchTo('components.status.show-status', 'showStatus', [{{ $p->id }}, {{ $p->status }}])">
                                                <x-ops.badge sm :tone="$pTone" :label="$pStatus->status" />
                                            </button>
                                            @if ($p->status_note)
                                                <div class="small text-muted">{{ $p->status_note }}</div>
                                            @endif
                                        </td>
                                        <td><x-ops.date :date="$p->dispatch_at" :time="true" /></td>
                                        <td><x-ops.date :date="$p->att_at" :time="true" /></td>
                                        <td><x-ops.date :date="$p->completed_at" :time="true" /></td>
                                        <td>{{ \Carbon\CarbonInterval::seconds((int) $p->stopped)->cascade()->forHumans(['short' => true]) }}</td>
                                        <td>
                                            @livewire('components.historic.analises', ['production_id' => $p->id], key('hist-' . $p->id))
                                        </td>
                                        <td>
                                            <div class="rs-badge-row">
                                                <x-ops.badge sm :tone="$p->confirmed ? 'green' : 'muted'" :label="$p->confirmed ? 'Contabilizada' : 'Não contabilizada'" />
                                                @if ($p->manual)<x-ops.badge sm tone="amber" label="Manual" hint="Entrada manual" />@endif
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            @livewire('production.actions.geralreattribute', ['production' => $p, 'chave' => hash('sha512', $p->id)], key('reatt-' . $p->id))
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <x-closure.empty-state icon="ri-draft-line" title="Sem atividades de produção" text="Nenhuma atividade foi encontrada para esta nota/OV." />
                @endif
            </section>
            @else
                <div wire:key="sk-production-{{ $nextSection === 'production' ? 'go' : 'wait' }}" @if ($nextSection === 'production') wire:init="loadSection('production')" @endif aria-hidden="true">
                    <x-reports.skeleton variant="rows" :count="6" />
                </div>
            @endif

        @if ($loaded['viabilities'] ?? false)
            @include('livewire.reports.search._contratacao')
        @else
            <div wire:key="sk-viabilities-{{ $nextSection === 'viabilities' ? 'go' : 'wait' }}" @if ($nextSection === 'viabilities') wire:init="loadSection('viabilities')" @endif aria-hidden="true">
                <x-reports.skeleton variant="rows" :count="4" />
            </div>
        @endif

        @if ($loaded['informes'] ?? false)
            @include('livewire.reports.search._informes')
        @else
            <div wire:key="sk-informes-{{ $nextSection === 'informes' ? 'go' : 'wait' }}" @if ($nextSection === 'informes') wire:init="loadSection('informes')" @endif aria-hidden="true">
                <x-reports.skeleton variant="rows" :count="4" />
            </div>
        @endif
        </div>
    @endif
    </div>

    {{-- Modals --}}
    @livewire('partner.show.show-work-form', key('FormModalShow'))
    @livewire('components.status.show-status', key('show_status_note'))
    @livewire('files.manager.fileedit', key('file-edit'))
    @livewire('files.manager.createfiles', key('create-files'))
    @livewire('btzero.view.compare-form', key('compare_form'))
    @livewire('partner.show.show-partial-info', key('partial_info'))
    @livewire('components.workform.view-reason-return', key('WorkReturnsReason'))
    @livewire('components.workform.acceptance-info', key('WorkAcceptanceInfo'))
    @livewire('components.ramalform.view-reason-return', key('RamalReturnsReason'))
    @livewire('components.d5.d5details', key('view_d5_details'))
</div>
