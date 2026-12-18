@php
    use App\Enum\WorkScheduleRequestStatus;

    $subtitle = collect([$note->City?->municipio ?: $note->lexp, $note->City?->baseConstrucao ? 'Regional ' . $note->City->baseConstrucao : null, $request?->Company?->name])->filter()->implode(' · ');
    $status   = $request?->status;
@endphp

{{-- Portal da parceira · tela da obra (docs/programacao/README.md, "Fluxo"): a grade de programações; propor data e informar o % executado na linha. --}}
<div class="closure-dash my-panel ops-list">

    <x-ops.hero eyebrow="Portal da parceira · Programação" :title="$type . ' ' . $note->note" :subtitle="($subtitle ?: 'Obra sem município cadastrado') . '.'">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            @if ($canPropose)
                <button type="button" class="btn btn-light btn-sm btn-dash" data-tour="parcobra.propor" wire:click="openPropose"><i class="ri-calendar-event-line" aria-hidden="true"></i> Propor data</button>
            @endif
            @if ($canInform)
                <a class="btn btn-light btn-sm btn-dash" href="{{ route('partner.report.workreport') }}"><i class="ri-file-list-3-line" aria-hidden="true"></i> Enviar informe de obra</a>
            @endif
        </div>
    </x-ops.hero>

    <section class="ops-toolbar" aria-label="Voltar">
        <div class="ops-toolbar-row">
            <a class="ops-chips-clear" href="{{ route('partner.work_schedule.index') }}"><i class="ri-arrow-left-line" aria-hidden="true"></i> Voltar para Obras para programar</a>
        </div>
    </section>

    @if ($request)
        <div @class(['ops-notice', 'ops-notice--warn' => $status === WorkScheduleRequestStatus::WAITING]) wire:key="partner-work-request">
            <i class="ri-send-plane-line" aria-hidden="true"></i>
            <div>
                <strong>{{ match ($status) {
                    WorkScheduleRequestStatus::WAITING  => $totals['missing'] < 100 ? 'Falta programar ' . $totals['missing'] . '% da obra.' : 'Esperando a sua data.',
                    WorkScheduleRequestStatus::PROPOSED => 'Data em aprovação com o programador.',
                    WorkScheduleRequestStatus::APPROVED => 'Programada. No dia de cada data, informe o % executado na linha.',
                    WorkScheduleRequestStatus::DONE     => 'Obra 100% executada: envie o informe de obra.',
                    default                             => $status?->label(),
                } }}</strong>
                Enviada em {{ $request->sent_at?->format('d/m/Y') }}{{ $request->Sender ? ' por ' . $request->Sender->name : '' }}.
                @if ($request->message)
                    <span class="ops-sub">Orientação do programador: {{ $request->message }}</span>
                @endif
            </div>
        </div>
    @endif

    <section class="ops-stats" aria-label="Resumo da obra">
        <x-ops.stat tone="green" icon="ri-checkbox-circle-line" label="Executado" :value="$totals['executed'] . '%'" disabled title="Soma do executado confirmado pelo programador" />
        <x-ops.stat tone="blue" icon="ri-calendar-todo-line" label="Programado a executar" :value="$totals['pending'] . '%'" disabled title="Datas aprovadas ainda sem execução confirmada" />
        <x-ops.stat :tone="$totals['missing'] > 0 ? 'amber' : 'muted'" icon="ri-error-warning-line" label="Falta programar" :value="$totals['missing'] . '%'" disabled title="Parte da obra sem data proposta nem aprovada" />
        <x-ops.stat :tone="$endTone" icon="ri-flag-line" label="Fim da operação 20" :value="$end?->format('d/m/Y') ?? '—'" disabled :title="$endSub ? 'Fim planejado no SAP: ' . $endSub : 'Sem fim planejado no SAP'" />
        <x-ops.stat :tone="$deadline['tone'] ?? 'muted'" icon="ri-time-line" label="Vencimento da nota" :value="$dueAt?->format('d/m/Y') ?? '—'" disabled :title="$deadline['hint'] ?? 'Vencimento da nota'" />
    </section>

    <section class="mp-panel" aria-label="Programações da obra">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Programações</h2>
                <div class="mp-panel-sub">Na ordem da data. A partir do dia programado, digite o % executado na linha e envie; o programador confirma.</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        @if ($rows->isEmpty())
            <div class="mp-panel-body" wire:key="partner-work-empty">
                <x-closure.empty-state icon="ri-calendar-line" title="Nenhuma data ainda" text="Proponha a data da obra; o programador aprova, ajusta ou devolve." />
            </div>
        @else
            <div class="ops-table-wrap" wire:key="partner-work-table">
                <table class="table ops-table" data-tour="parcobra.grade">
                    <colgroup>
                        <col style="width: 112px">
                        <col style="width: 112px">
                        <col style="width: 150px">
                        <col style="width: 76px">
                        <col style="width: 120px">
                        <col style="width: 240px">
                        <col style="width: 150px">
                        <col style="width: 150px">
                        <col style="width: 110px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Horário</th>
                            <th class="is-left">Tipo de serviço</th>
                            <th title="Percentual da obra programado nesta data">% prog.</th>
                            <th title="Percentual executado nesta data">% exec.</th>
                            <th class="is-left">O que aconteceu</th>
                            <th>Equipes</th>
                            <th>Situação</th>
                            <th><span class="visually-hidden">Ação</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="partner-schedule-{{ $row['id'] }}">
                                <td><x-ops.date :date="$row['date']" hint="Data programada" /></td>
                                <td>{{ $row['hours'] ?? '—' }}</td>
                                <td class="is-left"><span class="d-block text-truncate" title="{{ $row['service'] }}">{{ $row['service'] ?? '—' }}</span></td>
                                <td>{{ $row['planned'] }}%</td>
                                <td>
                                    @if ($row['canReport'])
                                        <label class="visually-hidden" for="exec-{{ $row['id'] }}">% executado em {{ $row['date']->format('d/m/Y') }}</label>
                                        <input id="exec-{{ $row['id'] }}" type="number" min="0" max="100" class="form-control form-control-sm" wire:model.defer="exec.{{ $row['id'] }}">
                                        @error('exec.' . $row['id']) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                    @elseif ($row['executed'] !== null)
                                        <strong>{{ $row['executed'] }}%</strong>
                                    @elseif ($row['reported'])
                                        <x-ops.badge sm tone="blue" :label="$row['reported']['percent'] . '%'" hint="Você informou; falta o programador confirmar" />
                                    @else
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>
                                <td class="is-left">
                                    @if ($row['canReport'])
                                        <label class="visually-hidden" for="exec-note-{{ $row['id'] }}">O que aconteceu em {{ $row['date']->format('d/m/Y') }}</label>
                                        <input id="exec-note-{{ $row['id'] }}" type="text" maxlength="2000" class="form-control form-control-sm" wire:model.defer="execNote.{{ $row['id'] }}" placeholder="Obrigatório se executou menos">
                                        @error('execNote.' . $row['id']) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                        @if ($row['reportBack'])
                                            <span class="ops-sub text-truncate" title="O programador devolveu: {{ $row['reportBack'] }}"><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Devolvido: {{ $row['reportBack'] }}</span>
                                        @endif
                                    @elseif ($row['reported']['note'] ?? null)
                                        <span class="d-block text-truncate" title="{{ $row['reported']['note'] }}">{{ $row['reported']['note'] }}</span>
                                    @elseif ($row['returned'])
                                        <span class="d-block text-truncate" title="O programador devolveu esta data: {{ $row['returned'] }}">{{ $row['returned'] }}</span>
                                    @elseif ($row['from'])
                                        <span class="ops-sub">Informe a partir de {{ $row['from']->format('d/m/Y') }}</span>
                                    @else
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>
                                <td title="Equipes de linha morta (LM), de regularização e de linha viva (LV)">{{ $row['teams'] }}</td>
                                <td><x-ops.badge sm :tone="$row['situation']['tone']" :label="$row['situation']['label']" :hint="$row['situation']['hint']" /></td>
                                <td>
                                    @if ($row['canReport'])
                                        <button type="button" class="btn btn-primary btn-sm ops-action" data-tour="parcobra.enviar" wire:click="report({{ $row['id'] }})" wire:loading.attr="disabled" wire:target="report({{ $row['id'] }})"><i class="ri-send-plane-line" aria-hidden="true"></i> Enviar</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" class="is-left"><strong>Total das datas aprovadas</strong></td>
                            <td><strong>{{ $totals['planned'] }}%</strong></td>
                            <td><strong>{{ $totals['executed'] }}%</strong></td>
                            <td colspan="4" class="is-left">
                                @if ($totals['missing'] > 0)
                                    <x-ops.badge sm tone="amber" icon="ri-error-warning-line" :label="'Falta programar ' . $totals['missing'] . '%'" hint="Proponha a data do restante da obra" />
                                @endif
                                @if ($deadline)
                                    <x-ops.badge sm :tone="$deadline['tone']" :label="$deadline['label']" :hint="$deadline['hint']" />
                                @endif
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </section>

    @if ($proposing)
        <x-ops.modal title="Propor data" :eyebrow="$type . ' ' . $note->note" close="closePropose" size="modal-lg">
            <p class="ops-modal-note">A data vai para o programador aprovar. Só depois de aprovada ela vira a programação oficial. Se a obra levar mais de um dia, proponha uma data para cada parte, com o percentual dela.@if ($totals['missing'] > 0 && $totals['missing'] < 100) Falta programar <strong>{{ $totals['missing'] }}%</strong>.@endif</p>
            @include('livewire.work-schedules.partials.grid-fields', ['withDate' => true, 'dateMin' => now()->toDateString()])
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closePropose">Fechar</button>
                <button type="button" class="btn btn-primary" wire:click="propose" wire:loading.attr="disabled" wire:target="propose"><i class="ri-send-plane-line" aria-hidden="true"></i> Enviar para aprovação</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
