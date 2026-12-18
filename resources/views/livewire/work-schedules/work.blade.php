@php
    $note       = $b['note'];
    $situation  = $b['situation'];
    $totals     = $b['totals'];
    $subtitle   = collect([$b['city'], $b['base'] ? 'Regional ' . $b['base'] : null, $b['company']])->filter()->implode(' · ');
    $people     = collect([
        $b['programmers'] ? 'Programador: ' . implode(', ', $b['programmers']) : 'Sem programador na regional',
        $b['responsibles'] ? 'Responsável: ' . implode(', ', $b['responsibles']) : 'Sem responsável na regional nem na empresa',
    ])->implode(' · ');
    $field      = fn (string $name) => 'form.' . $name;
@endphp

{{-- Tela da obra da Programação (docs/programacao/README.md): dados, ordens, grade de programações e histórico. --}}
<div class="closure-dash my-panel ops-list">

    <x-ops.hero eyebrow="Programação · Obra" :title="$b['type'] . ' ' . $note->note" :subtitle="($subtitle ?: 'Obra sem município cadastrado') . '. ' . $people . '.'">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center" data-tour="obra.acoes">
            @if ($canEdit)
                @if ($sendBlock === null)
                    <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="openSend" title="A parceira propõe a data no portal dela; você aprova ou devolve"><i class="ri-send-plane-line" aria-hidden="true"></i> Enviar à parceira</button>
                @endif
                <button type="button" class="btn btn-outline-light btn-sm btn-dash" wire:click="openCreate" title="Registrar a programação direto, sem passar pela parceira"><i class="ri-calendar-event-line" aria-hidden="true"></i> Programar direto</button>
            @else
                <span class="ops-mode-pill" title="Só a Gestão e o programador da regional alteram a programação."><i class="ri-eye-line" aria-hidden="true"></i> Só visão</span>
            @endif
        </div>
    </x-ops.hero>

    <section class="ops-toolbar" aria-label="Abrir outra obra">
        <form method="get" action="{{ route('work_schedule.find') }}" class="ops-toolbar-row" role="search">
            <x-ops.search name="nota" placeholder="Abrir outra obra: número da nota ou OV" label="Abrir outra obra pelo número da nota ou OV" />
            <button type="submit" class="btn btn-outline-primary btn-sm btn-dash"><i class="ri-search-line" aria-hidden="true"></i> Abrir</button>
            <span class="ops-toolbar-spacer"></span>
            <a class="ops-chips-clear" href="{{ route('work_schedule.pending') }}"><i class="ri-arrow-left-line" aria-hidden="true"></i> Voltar para Sem programação</a>
        </form>
    </section>

    @if (session('error'))
        <div class="ops-notice ops-notice--danger" role="alert"><i class="ri-error-warning-line" aria-hidden="true"></i><div>{{ session('error') }}</div></div>
    @endif

    @if ($partnerRequest = $b['request'])
        <div @class(['ops-notice', 'ops-notice--warn' => $partnerRequest['status'] === \App\Enum\WorkScheduleRequestStatus::WAITING]) wire:key="work-request-{{ $partnerRequest['id'] }}">
            <i class="ri-send-plane-line" aria-hidden="true"></i>
            <div>
                <strong>{{ $partnerRequest['label'] }}.</strong>
                Enviada a {{ $partnerRequest['company'] }} em {{ $partnerRequest['sentAt']?->format('d/m/Y H:i') }}{{ $partnerRequest['sender'] ? ' por ' . $partnerRequest['sender'] : '' }}.
                {{ match ($partnerRequest['status']) {
                    \App\Enum\WorkScheduleRequestStatus::WAITING  => 'Falta a parceira propor a data no portal.',
                    \App\Enum\WorkScheduleRequestStatus::PROPOSED => 'Aprove, ajuste ou devolva a proposta na grade abaixo.',
                    default                                         => 'A parceira digita o % executado de cada data na grade dela; confirme ou devolva aqui.',
                } }}
                @if ($partnerRequest['message'])
                    <span class="ops-sub">Orientação: {{ $partnerRequest['message'] }}</span>
                @endif
            </div>
            @if ($canEdit)
                <button type="button" class="btn btn-outline-secondary btn-sm btn-dash" wire:click="openWithdraw"><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Retirar da parceira</button>
            @endif
        </div>
    @endif

    <section class="ops-stats" aria-label="Resumo da obra" data-tour="obra.resumo">
        <x-ops.stat :tone="$situation['tone']" icon="ri-traffic-light-line" label="Situação" :value="$situation['label']" disabled :title="$situation['hint']" />
        <x-ops.stat tone="green" icon="ri-checkbox-circle-line" label="Executado" :value="$totals['executed'] . '%'" disabled title="Soma do executado nas programações oficiais (100% = aguardando informe)" />
        <x-ops.stat tone="blue" icon="ri-calendar-todo-line" label="Programado a executar" :value="$totals['pending'] . '%'" disabled title="Programado e ainda sem execução confirmada" />
        <x-ops.stat tone="amber" icon="ri-repeat-line" label="Reprogramações" :value="$totals['reschedules']" disabled title="Quantas vezes as datas mudaram" />
        <x-ops.stat :tone="$b['endTone']" icon="ri-flag-line" label="Fim da operação 20" :value="$b['plannedEnd']?->format('d/m/Y') ?? '—'" disabled :title="$b['endSub'] ? 'Fim planejado no SAP: ' . $b['endSub'] : 'Sem fim planejado no SAP'" />
        <x-ops.stat tone="muted" icon="ri-time-line" label="Vencimento da nota" :value="$b['dueAt']?->format('d/m/Y') ?? '—'" disabled title="Pesa na aprovação da data" />
    </section>

    <section class="mp-panel" aria-label="Programações da obra">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Programações</h2>
                <div class="mp-panel-sub">{{ $b['schedules']->count() }} {{ $b['schedules']->count() === 1 ? 'programação' : 'programações' }}, na ordem da data. Nada é apagado: cancelada e reprogramada ficam no histórico.</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        @if ($b['schedules']->isEmpty())
            <div class="mp-panel-body" wire:key="work-schedules-work-empty">
                <x-closure.empty-state icon="ri-calendar-line" title="Nenhuma programação ainda"
                    :text="match (true) {
                        $b['request'] !== null => 'A obra está com a parceira. A data que ela propuser aparece aqui para você aprovar ou devolver.',
                        $canEdit => 'Envie a obra à parceira para ela propor a data, ou registre a programação direto.',
                        default => 'Quando a parceira propuser a data e o programador aprovar, a programação aparece aqui.',
                    }" />
                @if ($canEdit && !$b['request'])
                    <div class="d-flex justify-content-center gap-2 mt-2">
                        @if ($sendBlock === null)
                            <button type="button" class="btn btn-primary btn-sm btn-dash" wire:click="openSend"><i class="ri-send-plane-line" aria-hidden="true"></i> Enviar à parceira</button>
                        @endif
                        <button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="openCreate"><i class="ri-calendar-event-line" aria-hidden="true"></i> Programar direto</button>
                    </div>
                    @if ($sendBlock !== null)
                        <p class="ops-sub text-center mt-2">Não dá para enviar à parceira: {{ mb_strtolower(rtrim($sendBlock, '.')) }}.</p>
                    @endif
                @endif
            </div>
        @else
            <div class="ops-table-wrap" wire:key="work-schedules-work-table">
                <table class="table ops-table" data-tour="obra.grade">
                    <colgroup>
                        <col style="width: 112px">
                        <col style="width: 112px">
                        <col style="width: 150px">
                        <col style="width: 76px">
                        <col style="width: 76px">
                        <col style="width: 150px">
                        <col style="width: 160px">
                        <col style="width: 140px">
                        <col style="width: 150px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Horário</th>
                            <th class="is-left">Tipo de serviço</th>
                            <th title="Percentual da obra programado nesta data">% prog.</th>
                            <th title="Percentual executado, confirmado pela equipe interna">% exec.</th>
                            <th>Equipes</th>
                            <th class="is-left">Restrição</th>
                            <th>Situação</th>
                            <th><span class="visually-hidden">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($b['schedules'] as $row)
                            <tr wire:key="schedule-{{ $row['id'] }}">
                                <td><x-ops.date :date="$row['date']" :sub="$row['reschedules'] ? 'antes ' . $row['firstDate']?->format('d/m') : null" :hint="$row['reschedules'] ? 'Primeiro planejamento em ' . $row['firstDate']?->format('d/m/Y') . '; reprogramada ' . $row['reschedules'] . 'x' : 'Data programada'" /></td>
                                <td>{{ $row['hours'] ?? '—' }}</td>
                                <td class="is-left"><span class="d-block text-truncate" title="{{ $row['service'] }}">{{ $row['service'] ?? '—' }}</span>
                                    <span class="ops-sub text-truncate" title="{{ implode(', ', $row['orders']) }}">{{ count($row['orders']) }} {{ count($row['orders']) === 1 ? 'ordem' : 'ordens' }}</span></td>
                                <td>{{ $row['planned'] }}%</td>
                                <td>
                                    @if ($row['executed'] !== null)
                                        {{ $row['executed'] }}%
                                    @elseif ($row['reported'])
                                        <x-ops.badge sm tone="blue" icon="ri-file-edit-line" :label="$row['reported']['percent'] . '% informado'" :hint="'A parceira informou em ' . $row['reported']['at']?->format('d/m/Y H:i') . ($row['reported']['note'] ? ': ' . $row['reported']['note'] : '') . '. Confirme ou devolva.'" />
                                    @else
                                        —
                                    @endif
                                </td>
                                <td title="Equipes de linha morta (LM), de regularização e de linha viva (LV)">LM {{ $row['teams']['lm'] }} · Reg. {{ $row['teams']['reg'] }} · LV {{ $row['teams']['lv'] }}</td>
                                <td class="is-left">
                                    @if ($row['restriction'])
                                        <x-ops.badge sm tone="amber" icon="ri-error-warning-line" :label="$row['restriction']['label']" :hint="$row['restriction']['hint']" />
                                    @else
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>
                                <td>
                                    <x-ops.badge :tone="$row['situation']['tone']" :label="$row['situation']['label']" :hint="$row['situation']['hint']" />
                                    @if ($row['fromPartner'])
                                        <span class="ops-sub">pela parceira</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($canEdit && $row['canApprove'])
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <button type="button" class="btn btn-primary btn-sm ops-action" wire:click="approve({{ $row['id'] }})" wire:loading.attr="disabled" wire:target="approve({{ $row['id'] }})"><i class="ri-check-line" aria-hidden="true"></i> Aprovar</button>
                                            <div class="dropdown ops-row-actions">
                                                <button class="btn btn-outline-secondary btn-sm ops-row-menu" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações da proposta de {{ $row['date']->format('d/m/Y') }}"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li><button type="button" class="dropdown-item" wire:click="openAdjust({{ $row['id'] }})"><i class="ri-edit-2-line" aria-hidden="true"></i> Ajustar e aprovar</button></li>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li><button type="button" class="dropdown-item text-danger" wire:click="openReturn({{ $row['id'] }})"><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Devolver à parceira</button></li>
                                                </ul>
                                            </div>
                                        </div>
                                    @elseif ($canEdit)
                                        <div class="d-inline-flex align-items-center gap-1">
                                            @if ($row['canExecute'] && $row['executed'] === null)
                                                <button type="button" class="btn btn-primary btn-sm ops-action" wire:click="openExecute({{ $row['id'] }})"><i class="ri-check-line" aria-hidden="true"></i> {{ $row['reported'] ? 'Confirmar' : 'Executar' }}</button>
                                            @endif
                                            @if ($row['canEdit'] || $row['canExecute'])
                                                <div class="dropdown ops-row-actions">
                                                    <button class="btn btn-outline-secondary btn-sm ops-row-menu" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações da programação de {{ $row['date']->format('d/m/Y') }}"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                                    <ul class="dropdown-menu dropdown-menu-end">
                                                        @if ($row['canEdit'])
                                                            <li><button type="button" class="dropdown-item" wire:click="openEdit({{ $row['id'] }})"><i class="ri-edit-line" aria-hidden="true"></i> Alterar</button></li>
                                                            <li><button type="button" class="dropdown-item" wire:click="openReschedule({{ $row['id'] }})"><i class="ri-calendar-2-line" aria-hidden="true"></i> Reprogramar</button></li>
                                                        @endif
                                                        @if ($row['canExecute'] && $row['executed'] !== null)
                                                            <li><button type="button" class="dropdown-item" wire:click="openExecute({{ $row['id'] }})"><i class="ri-check-double-line" aria-hidden="true"></i> Corrigir execução</button></li>
                                                        @endif
                                                        @if ($row['reported'])
                                                            <li><button type="button" class="dropdown-item text-danger" wire:click="openReportReturn({{ $row['id'] }})"><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Devolver a execução informada</button></li>
                                                        @endif
                                                        @if ($row['canCancel'])
                                                            <li><hr class="dropdown-divider"></li>
                                                            <li><button type="button" class="dropdown-item text-danger" wire:click="openCancel({{ $row['id'] }})"><i class="ri-close-circle-line" aria-hidden="true"></i> Cancelar</button></li>
                                                        @endif
                                                    </ul>
                                                </div>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" class="is-left"><strong>Total das programações em vigor</strong></td>
                            <td><strong>{{ $totals['planned'] }}%</strong></td>
                            <td><strong>{{ $totals['executed'] }}%</strong></td>
                            <td><strong>LM {{ $totals['lm'] }} · Reg. {{ $totals['reg'] }} · LV {{ $totals['lv'] }}</strong></td>
                            <td colspan="3" class="is-left">Executado + programado: <strong>{{ min(100, $totals['executed'] + $totals['pending']) }}%</strong></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Ordens da obra">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Ordens da obra</h2>
                <div class="mp-panel-sub">Operação 20 vinda do SAP. "Sem programação" = ordem liberada e contratada que nenhuma programação oficial cobre.</div>
            </div>
        </div>
        <div class="ops-table-wrap">
            <table class="table ops-table">
                <colgroup>
                    <col style="width: 130px">
                    <col style="width: 210px">
                    <col style="width: 150px">
                    <col style="width: 112px">
                    <col style="width: 112px">
                    <col style="width: 110px">
                    <col style="width: 160px">
                </colgroup>
                <thead>
                    <tr>
                        <th>Ordem</th>
                        <th class="is-left">PEP</th>
                        <th>Status no SAP</th>
                        <th>Início op. 20</th>
                        <th>Fim op. 20</th>
                        <th>Op. 20</th>
                        <th>Programação</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($b['orders'] as $order)
                        <tr wire:key="order-{{ $order['id'] }}">
                            <td><span class="copy-text" data-value="{{ $order['ordem'] }}">{{ $order['ordem'] }}</span></td>
                            <td class="is-left"><span class="d-block text-truncate" title="{{ $order['pep'] }}">{{ $order['pep'] ?? '—' }}</span></td>
                            <td><span class="d-block text-truncate" title="{{ $order['status'] }}">{{ $order['status'] ?? '—' }}</span></td>
                            <td><x-ops.date :date="$order['plannedStart']" hint="Início planejado da operação 20" /></td>
                            <td><x-ops.date :date="$order['plannedEnd']" hint="Fim planejado da operação 20" /></td>
                            <td>@if ($order['op20Status'])<x-ops.badge sm mono tone="muted" :label="$order['op20Status']" hint="Status da operação 20 no SAP" />@else<span class="ops-empty">—</span>@endif</td>
                            <td>
                                @if ($order['canceled'])
                                    <x-ops.badge sm tone="muted" label="Cancelada" hint="Ordem cancelada" />
                                @elseif ($order['covered'])
                                    <x-ops.badge sm tone="green" icon="ri-calendar-check-line" label="Programada" hint="Coberta por uma programação oficial em vigor" />
                                @elseif ($order['eligible'])
                                    <x-ops.badge sm tone="red" icon="ri-calendar-todo-line" label="Sem programação" hint="Liberada e contratada, sem programação oficial" />
                                @else
                                    <x-ops.badge sm tone="muted" label="Fora da Programação" hint="Não está liberada e contratada, já foi executada ou já está num informe" />
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><span class="ops-empty">Nenhuma ordem nesta obra.</span></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="mp-panel" aria-label="Histórico da obra" data-tour="obra.historico">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Histórico</h2>
                <div class="mp-panel-sub">Cada programação e reprogramação, com a data anterior, a nova, quem fez e quando.</div>
            </div>
        </div>
        @if ($b['events']->isEmpty())
            <div class="mp-panel-body"><x-closure.empty-state icon="ri-history-line" title="Sem histórico ainda" text="Tudo o que for registrado nesta obra aparece aqui." /></div>
        @else
            <div class="ops-table-wrap">
                <table class="table ops-table">
                    <colgroup>
                        <col style="width: 112px">
                        <col style="width: 190px">
                        <col style="width: 170px">
                        <col style="width: 420px">
                        <col style="width: 260px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Quando</th>
                            <th class="is-left">Quem</th>
                            <th>O que</th>
                            <th class="is-left">Detalhe</th>
                            <th class="is-left">Motivo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($b['events'] as $event)
                            <tr wire:key="event-{{ $event['id'] }}">
                                <td><x-ops.date :date="$event['at']" time /></td>
                                <td class="is-left"><span class="d-block text-truncate" title="{{ $event['user'] }}">{{ $event['user'] }}</span></td>
                                <td><x-ops.badge :tone="$event['tone']" :label="$event['action']" /></td>
                                <td class="is-left">{{ $event['detail'] ?: '—' }}</td>
                                <td class="is-left">{{ $event['reason'] ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($modal && $canEdit)
        @php
            $titles = [
                'create' => 'Programar direto', 'edit' => 'Alterar programação', 'reschedule' => 'Reprogramar', 'execute' => 'Confirmar execução',
                'cancel' => 'Cancelar programação', 'send' => 'Enviar à parceira', 'withdraw' => 'Retirar da parceira', 'return' => 'Devolver à parceira',
                'adjust' => 'Ajustar e aprovar', 'report_return' => 'Devolver a execução informada',
            ];
            $eyebrow = $current ? 'Programação de ' . $current->planned_date->format('d/m/Y') : $b['type'] . ' ' . $note->note;
            $orderChoices = collect($b['orders'])->where('canceled', false);
        @endphp
        <x-ops.modal :title="$titles[$modal]" :eyebrow="$eyebrow" close="closeModal" size="modal-lg">
            @if (in_array($modal, ['create', 'edit'], true))
                @include('livewire.work-schedules.partials.grid-fields', ['withDate' => $modal === 'create', 'orderChoices' => $orderChoices, 'internal' => true])
            @endif

            @if (in_array($modal, ['reschedule', 'execute'], true))
                <p class="ops-modal-note">
                    @if ($modal === 'reschedule')
                        A data atual ({{ $current?->planned_date->format('d/m/Y') }}) fica no histórico. Registre por que mudou: o motivo e a responsabilidade embasam cobrança e multa.
                    @else
                        Programado: {{ $current?->planned_percent }}%. Se executou menos, registre a restrição; ao somar 100% na obra, ela passa a aguardar o informe.
                    @endif
                </p>
                @if ($modal === 'execute' && $current?->hasPendingReport())
                    <div class="ops-notice"><i class="ri-file-edit-line" aria-hidden="true"></i><div><strong>A parceira informou {{ $current->reported_percent }}%</strong>@if ($current->report_note): {{ $current->report_note }}@endif</div></div>
                @endif
                <div class="row g-3">
                    @if ($modal === 'reschedule')
                        <div class="col-md-4">
                            <label class="form-label" for="ws-new-date">Nova data</label>
                            <input id="ws-new-date" type="date" class="form-control" wire:model.defer="form.planned_date">
                            @error($field('planned_date')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="ws-new-start">Início</label>
                            <input id="ws-new-start" type="time" class="form-control" wire:model.defer="form.start_time">
                            @error($field('start_time')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="ws-new-end">Término</label>
                            <input id="ws-new-end" type="time" class="form-control" wire:model.defer="form.end_time">
                            @error($field('end_time')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                        </div>
                    @else
                        <div class="col-md-4">
                            <label class="form-label" for="ws-executed">% executado</label>
                            <input id="ws-executed" type="number" min="0" max="100" class="form-control" wire:model.defer="form.executed_percent">
                            @error($field('executed_percent')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                        </div>
                    @endif
                    @include('livewire.work-schedules.partials.restriction-fields', ['partialHint' => $modal === 'execute'])
                </div>
            @endif

            @if ($modal === 'adjust')
                <p class="ops-modal-note">Corrija o que a parceira propôs e aprove: a programação vira oficial com os seus dados. A proposta original fica no histórico ("Aprovou com ajuste") e a parceira vê a data aprovada no portal.</p>
                @include('livewire.work-schedules.partials.grid-fields', ['withDate' => true, 'internal' => true])
                <label class="form-label mt-3" for="ws-adjust-reason">Por que ajustou (opcional, fica no histórico)</label>
                <textarea id="ws-adjust-reason" rows="2" class="form-control" maxlength="2000" wire:model.defer="form.adjust_reason" placeholder="Ex.: data depois do vencimento; equipe de LV só disponível na terça"></textarea>
                @error($field('adjust_reason')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                @error($field('return_reason')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
            @endif

            @if ($modal === 'cancel')
                <p class="ops-modal-note">A programação não é apagada: fica no histórico como cancelada e deixa de contar. Se nenhuma outra cobrir a ordem, a obra volta para "Sem programação".</p>
                <label class="form-label" for="ws-cancel">Motivo do cancelamento</label>
                <textarea id="ws-cancel" rows="3" class="form-control" maxlength="2000" wire:model.defer="form.cancel_reason"></textarea>
                @error($field('cancel_reason')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
            @endif

            @if ($modal === 'send')
                <p class="ops-modal-note">A obra vai para {{ $b['company'] ?? 'a parceira da contratação' }}, que passa a vê-la no portal e propõe a data. A proposta aparece aqui para você aprovar ou devolver.</p>
                <label class="form-label" for="ws-send-message">Orientação para a parceira (opcional)</label>
                <textarea id="ws-send-message" rows="3" class="form-control" maxlength="2000" wire:model.defer="form.message"></textarea>
                @error($field('note')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
            @endif

            @if ($modal === 'withdraw')
                <p class="ops-modal-note">A parceira deixa de ver a obra. Datas que ela propôs e você ainda não aprovou são canceladas; tudo fica no histórico.</p>
                <label class="form-label" for="ws-withdraw">Motivo</label>
                <textarea id="ws-withdraw" rows="3" class="form-control" maxlength="2000" wire:model.defer="form.close_reason"></textarea>
                @error($field('close_reason')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
            @endif

            @if ($modal === 'return')
                <p class="ops-modal-note">A data volta para a parceira com o motivo, e ela propõe outra. A proposta devolvida fica no histórico.</p>
                <label class="form-label" for="ws-return">Por que a data não serve</label>
                <textarea id="ws-return" rows="3" class="form-control" maxlength="2000" wire:model.defer="form.return_reason" placeholder="Ex.: depois do vencimento da nota; material ainda não liberado"></textarea>
                @error($field('return_reason')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
            @endif

            @if ($modal === 'report_return')
                <p class="ops-modal-note">A parceira informou {{ $current?->reported_percent }}%{{ $current?->report_note ? ' (' . $current->report_note . ')' : '' }}. A execução volta para ela com o motivo e ela digita de novo na grade dela. Fica no histórico.</p>
                <label class="form-label" for="ws-report-return">O que está errado</label>
                <textarea id="ws-report-return" rows="3" class="form-control" maxlength="2000" wire:model.defer="form.report_return_reason" placeholder="Ex.: a fiscalização viu só metade do trecho executado"></textarea>
                @error($field('report_return_reason')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
            @endif

            @php
                $submitTone = in_array($modal, ['cancel', 'withdraw', 'return', 'report_return'], true) ? 'btn-danger' : 'btn-primary';
                $submitIcon = ['send' => 'ri-send-plane-line', 'adjust' => 'ri-check-line'][$modal] ?? 'ri-save-line';
            @endphp
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeModal">Fechar</button>
                <button type="button" class="btn {{ $submitTone }}" wire:click="save" wire:loading.attr="disabled" wire:target="save">
                    <i class="{{ $submitIcon }}" aria-hidden="true"></i>
                    {{ ['create' => 'Programar', 'edit' => 'Salvar', 'reschedule' => 'Reprogramar', 'execute' => 'Confirmar', 'cancel' => 'Cancelar programação', 'send' => 'Enviar', 'withdraw' => 'Retirar', 'return' => 'Devolver', 'adjust' => 'Aprovar com ajuste', 'report_return' => 'Devolver'][$modal] }}
                </button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
