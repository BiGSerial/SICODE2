@php
    $fmt   = fn (int $n) => number_format($n, 0, ',', '.');
    $tabs  = [
        'aguardando'   => ['amber', 'ri-time-line', 'Enviadas: falta a parceira propor a data'],
        'para_aprovar' => ['blue', 'ri-calendar-check-line', 'A parceira propôs a data: aprove, ajuste ou devolva'],
        'programadas'  => ['green', 'ri-calendar-event-line', 'Datas aprovadas: acompanhe a execução contra o vencimento'],
        'execucao'     => ['blue', 'ri-file-edit-line', 'A parceira informou a execução: confirme ou devolva'],
        'sem_retorno'  => ['red', 'ri-alarm-warning-line', 'A data passou e a parceira não informou a execução'],
        'informe'      => ['muted', 'ri-file-list-3-line', 'Executado somou 100%: falta a parceira enviar o informe de obra'],
    ];
    $late  = $counts[$tab]['late'];
    $empty = [
        'aguardando'   => ['Nenhuma obra esperando a parceira', 'Envie obras da carteira ("Sem programação") para a parceira propor as datas.'],
        'para_aprovar' => ['Nenhuma proposta para aprovar', 'Quando a parceira propuser a data de uma obra enviada a ela, a proposta aparece aqui.'],
        'programadas'  => ['Nenhuma obra programada pela parceira', 'As obras com as datas aprovadas aparecem aqui até somarem 100% executado.'],
        'execucao'     => ['Nenhuma execução para confirmar', 'Quando a parceira informar a execução de uma data, ela aparece aqui para você confirmar ou devolver.'],
        'sem_retorno'  => ['Nenhuma programação sem retorno', 'Datas que passaram sem a parceira informar a execução aparecem aqui.'],
        'informe'      => ['Nenhuma obra aguardando o informe', 'As obras com 100% executado aparecem aqui até a parceira enviar o informe de obra.'],
    ][$tab];
    $lateHint = $tab === 'aguardando' ? 'Obras cujo vencimento já passou: qualquer data proposta ficará depois dele' : 'Data depois do vencimento da nota';
@endphp

{{-- "Enviadas à parceira" (docs/programacao/README.md, "Acompanhamento"): padrão em docs/PADRAO_LISTAS_OPERACIONAIS.md. --}}
<div class="closure-dash my-panel ops-list" x-data="opsSelection()">

    <x-ops.hero eyebrow="Programação · Parceiras" title="Enviadas à parceira"
        subtitle="O que você mandou para as parceiras: o que falta ela propor, as propostas para aprovar, as programadas, a execução que ela informou, o que ficou sem retorno e o que aguarda o informe de obra, sempre contra o vencimento da nota.">
        @if (!$canProgram)
            <span class="ops-mode-pill" title="Só a Gestão e o programador da regional aprovam, ajustam ou devolvem."><i class="ri-eye-line" aria-hidden="true"></i> Só visão</span>
        @endif
    </x-ops.hero>

    <section class="ops-stats" aria-label="Situação das obras enviadas" data-tour="env.abas">
        @foreach ($tabs as $key => [$tone, $icon, $title])
            <x-ops.stat :tone="$tone" :icon="$icon" :label="\App\Http\Livewire\WorkSchedules\Sent::TABS[$key]" :value="$fmt($counts[$key]['total'])" :active="$tab === $key"
                wire:click.prevent="setTab('{{ $key }}')" :title="$title . ($counts[$key]['late'] ? ' · ' . $counts[$key]['late'] . ' após o vencimento' : '')" />
        @endforeach
    </section>

    <section class="ops-toolbar" aria-label="Busca e prazo">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.debounce.500ms="search" placeholder="Buscar nota ou OV" label="Buscar nota ou OV" />
            <x-ops.segmented name="workScheduleSentDeadline" label="Prazo contra o vencimento da nota" wire:model="prazo"
                :options="['' => 'Todas', \App\Services\WorkSchedules\WorkScheduleDeadline::LATE => ($tab === 'aguardando' ? 'Vencimento já passou' : 'Após o vencimento') . ' (' . $fmt($late) . ')']" />
            <span class="ops-toolbar-spacer"></span>
            <a class="ops-chips-clear" href="{{ route('work_schedule.pending') }}"><i class="ri-briefcase-4-line" aria-hidden="true"></i> Ir para a carteira</a>
        </div>
    </section>

    <section class="mp-panel" aria-label="{{ \App\Http\Livewire\WorkSchedules\Sent::TABS[$tab] }}">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">{{ \App\Http\Livewire\WorkSchedules\Sent::TABS[$tab] }}</h2>
                <div class="mp-panel-sub">
                    {{ $fmt($list->total()) }} {{ in_array($tab, ['para_aprovar', 'execucao', 'sem_retorno'], true) ? ($list->total() === 1 ? 'programação' : 'programações') : ($list->total() === 1 ? 'obra' : 'obras') }}{{ [
                        'aguardando'   => ', da enviada há mais tempo para a mais recente.',
                        'para_aprovar' => ', da data mais próxima para a mais distante. Data em âmbar passa do fim da operação 20.',
                        'programadas'  => ', da atualizada mais recente para a mais antiga.',
                        'execucao'     => ', do informe mais antigo para o mais recente.',
                        'sem_retorno'  => ', da data mais antiga para a mais recente.',
                        'informe'      => ', da concluída há mais tempo para a mais recente.',
                    ][$tab] }}
                    @if ($late)
                        <span title="{{ $lateHint }}">{{ $fmt($late) }} {{ $tab === 'aguardando' ? 'já com o vencimento passado' : 'após o vencimento' }}.</span>
                    @endif
                </div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        @if ($rows->isEmpty())
            <div class="mp-panel-body" wire:key="ws-sent-empty-{{ $tab }}">
                <x-closure.empty-state icon="ri-send-plane-line" :title="$empty[0]"
                    :text="trim($search) !== '' || $prazo !== '' ? 'Nenhuma obra com esse filtro nesta aba.' : $empty[1]" />
            </div>
        @elseif ($tab === 'aguardando')
            <div class="ops-table-wrap" wire:key="ws-sent-table-aguardando">
                <table class="table ops-table" data-tour="env.lista">
                    <colgroup>
                        <col style="width: 104px">
                        <col style="width: 140px">
                        <col style="width: 150px">
                        <col style="width: 110px">
                        <col style="width: 108px">
                        <col style="width: 108px">
                        <col style="width: 260px">
                        <col style="width: 96px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Nota/OV</th>
                            <th class="is-left">Município</th>
                            <th class="is-left">Parceira</th>
                            <th>Enviada em</th>
                            <th title="Fim planejado da operação 20">Fim op. 20</th>
                            <th>Vencimento</th>
                            <th class="is-left">Orientação e devolução</th>
                            <th><span class="visually-hidden">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="sent-waiting-{{ $row['id'] }}">
                                <td><x-ops.note :note="$row['note']" :sub="$row['type']" /></td>
                                <td class="is-left">
                                    <span class="d-block text-truncate" title="{{ $row['city'] }}">{{ $row['city'] ?: '—' }}</span>
                                    @if ($row['base'])
                                        <span class="ops-sub text-truncate">{{ $row['base'] }}</span>
                                    @endif
                                </td>
                                <td class="is-left"><span class="d-block text-truncate" title="{{ $row['company'] }}">{{ $row['company'] ?: '—' }}</span></td>
                                <td><x-ops.date :date="$row['sentAt']" :sub="$row['age']" :hint="'Enviada por ' . ($row['sender'] ?? '—')" /></td>
                                <td><x-ops.date :date="$row['end']" :tone="$row['endTone']" hint="Fim planejado da operação 20 no SAP" /></td>
                                <td><x-ops.date :date="$row['dueAt']" :tone="$row['dueTone']" :sub="$row['dueSub']" hint="Vencimento da nota: a data que a parceira propuser precisa caber nele" /></td>
                                <td class="is-left">
                                    @if ($row['returned'])
                                        <x-ops.badge sm tone="amber" icon="ri-arrow-go-back-line" :label="'Devolvida: ' . $row['returned']['date']->format('d/m/Y')" :hint="'Motivo: ' . $row['returned']['reason']" />
                                        <span class="ops-sub text-truncate" title="{{ $row['returned']['reason'] }}">{{ $row['returned']['reason'] }}</span>
                                    @endif
                                    @if ($row['message'])
                                        <span class="ops-sub text-truncate" title="Sua orientação: {{ $row['message'] }}"><i class="ri-chat-1-line" aria-hidden="true"></i> {{ $row['message'] }}</span>
                                    @elseif (!$row['returned'])
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>
                                <td><a class="btn btn-primary btn-sm ops-action" href="{{ route('work_schedule.work', $row['noteId']) }}" title="Abrir a obra"><i class="ri-calendar-event-line" aria-hidden="true"></i> Abrir</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @elseif (in_array($tab, ['execucao', 'sem_retorno'], true))
            <div class="ops-table-wrap" wire:key="ws-sent-table-{{ $tab }}">
                <table class="table ops-table" data-tour="env.lista">
                    <colgroup>
                        <col style="width: 104px">
                        <col style="width: 140px">
                        <col style="width: 150px">
                        <col style="width: 112px">
                        <col style="width: 110px">
                        <col style="width: 110px">
                        <col style="width: 150px">
                        <col style="width: 280px">
                        <col style="width: 170px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Nota/OV</th>
                            <th class="is-left">Município</th>
                            <th class="is-left">Parceira</th>
                            <th>Data</th>
                            <th>Vencimento</th>
                            <th title="Programado para a data · informado pela parceira">Execução</th>
                            <th>Prazo</th>
                            <th class="is-left">{{ $tab === 'execucao' ? 'O que a parceira disse' : 'Devolução do informe' }}</th>
                            <th><span class="visually-hidden">Ação</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="ws-exec-{{ $row['id'] }}">
                                <td><x-ops.note :note="$row['note']" :sub="$row['type']" /></td>
                                <td class="is-left">
                                    <span class="d-block text-truncate" title="{{ $row['city'] }}">{{ $row['city'] ?: '—' }}</span>
                                    @if ($row['base'])
                                        <span class="ops-sub text-truncate">{{ $row['base'] }}</span>
                                    @endif
                                </td>
                                <td class="is-left"><span class="d-block text-truncate" title="{{ $row['company'] }}">{{ $row['company'] ?: '—' }}</span></td>
                                <td><x-ops.date :date="$row['date']" :sub="$row['age']" hint="Data programada" /></td>
                                <td><x-ops.date :date="$row['dueAt']" hint="Vencimento da nota" /></td>
                                <td>
                                    @if ($row['reported'] !== null && $tab === 'execucao')
                                        <x-ops.badge sm :tone="$row['partial'] ? 'amber' : 'green'" :label="$row['reported'] . '% de ' . $row['planned'] . '%'" :hint="'Informado ' . ($row['reportedAt']?->format('d/m/Y H:i') ?? '') . ($row['reporter'] ? ' por ' . $row['reporter'] : '')" />
                                    @else
                                        <span class="ops-sub">{{ $row['planned'] }}% programado</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($row['deadline'])
                                        <x-ops.badge sm :tone="$row['deadline']['tone']" :label="$row['deadline']['label']" :hint="$row['deadline']['hint']" />
                                    @else
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>
                                <td class="is-left">
                                    @php $text = $tab === 'execucao' ? $row['reportNote'] : $row['returned']; @endphp
                                    @if ($text)
                                        <span class="d-block text-truncate" title="{{ $text }}">{{ $text }}</span>
                                    @else
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="d-inline-flex align-items-center gap-1">
                                        @if ($canProgram && $tab === 'execucao')
                                            <button type="button" class="btn btn-primary btn-sm ops-action" data-tour="env.confirmar" wire:click="openConfirm({{ $row['id'] }})"><i class="ri-check-line" aria-hidden="true"></i> Confirmar</button>
                                        @endif
                                        <div class="dropdown ops-row-actions">
                                            <button class="btn btn-outline-secondary btn-sm ops-row-menu" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações da obra {{ $row['note'] }}"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                @if ($canProgram && $tab === 'execucao')
                                                    <li><button type="button" class="dropdown-item text-danger" wire:click="openReturnReport({{ $row['id'] }})"><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Devolver o informe</button></li>
                                                    <li><hr class="dropdown-divider"></li>
                                                @endif
                                                <li><a class="dropdown-item" href="{{ route('work_schedule.work', $row['noteId']) }}"><i class="ri-external-link-line" aria-hidden="true"></i> Abrir a obra</a></li>
                                            </ul>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @elseif (in_array($tab, ['programadas', 'informe'], true))
            <div class="ops-table-wrap" wire:key="ws-sent-table-programadas">
                <table class="table ops-table" data-tour="env.lista">
                    <colgroup>
                        <col style="width: 104px">
                        <col style="width: 140px">
                        <col style="width: 150px">
                        <col style="width: 118px">
                        <col style="width: 108px">
                        <col style="width: 170px">
                        <col style="width: 160px">
                        <col style="width: 110px">
                        <col style="width: 96px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Nota/OV</th>
                            <th class="is-left">Município</th>
                            <th class="is-left">Parceira</th>
                            <th title="Última data oficial em vigor (ou a da execução, quando a obra somou 100%)">Data</th>
                            <th>Vencimento</th>
                            <th title="A data cabe no vencimento da nota?">Prazo</th>
                            <th>Situação</th>
                            <th>{{ $tab === 'informe' ? 'Concluída em' : 'Atualizada em' }}</th>
                            <th><span class="visually-hidden">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="sent-scheduled-{{ $row['id'] }}">
                                <td><x-ops.note :note="$row['note']" :sub="$row['type']" /></td>
                                <td class="is-left">
                                    <span class="d-block text-truncate" title="{{ $row['city'] }}">{{ $row['city'] ?: '—' }}</span>
                                    @if ($row['base'])
                                        <span class="ops-sub text-truncate">{{ $row['base'] }}</span>
                                    @endif
                                </td>
                                <td class="is-left"><span class="d-block text-truncate" title="{{ $row['company'] }}">{{ $row['company'] ?: '—' }}</span></td>
                                <td><x-ops.date :date="$row['last']" :sub="$row['dates']->count() > 1 ? $row['dates']->count() . ' datas' : null"
                                    :hint="$row['dates']->isEmpty() ? 'Sem programação oficial em vigor' : 'Datas oficiais: ' . $row['dates']->map(fn ($d) => $d->format('d/m/Y'))->implode(', ')" /></td>
                                <td><x-ops.date :date="$row['dueAt']" hint="Vencimento da nota" /></td>
                                <td>
                                    @if ($row['deadline'])
                                        <x-ops.badge sm :tone="$row['deadline']['tone']" :label="$row['deadline']['label']" :hint="$row['deadline']['hint']" />
                                    @else
                                        <span class="ops-empty" title="Sem data ou sem vencimento">—</span>
                                    @endif
                                </td>
                                <td>
                                    <x-ops.badge sm :tone="$row['situation']['tone']" :label="$row['situation']['label']" :hint="$row['situation']['hint']" />
                                    <span class="ops-sub">{{ $row['executed'] }}% executado</span>
                                </td>
                                <td><x-ops.date :date="$row['approvedAt']" :hint="$tab === 'informe' ? 'Quando a execução confirmada somou 100%' : 'Última mudança no pedido'" /></td>
                                <td><a class="btn btn-primary btn-sm ops-action" href="{{ route('work_schedule.work', $row['noteId']) }}" title="Abrir a obra"><i class="ri-calendar-event-line" aria-hidden="true"></i> Abrir</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="ops-table-wrap" wire:key="ws-sent-table-para-aprovar">
                <table class="table ops-table" data-tour="env.lista">
                    <colgroup>
                        @if ($canProgram)
                            <col style="width: 40px">
                        @endif
                        <col style="width: 104px">
                        <col style="width: 136px">
                        <col style="width: 146px">
                        <col style="width: 112px">
                        <col style="width: 150px">
                        <col style="width: 160px">
                        <col style="width: 104px">
                        <col style="width: 104px">
                        <col style="width: 150px">
                    </colgroup>
                    <thead>
                        <tr>
                            @if ($canProgram)
                                <th><input class="form-check-input" type="checkbox" wire:model="selectAll" wire:click="setSelectAll" @checked($selectAll) aria-label="Marcar todas as propostas da página"></th>
                            @endif
                            <th>Nota/OV</th>
                            <th class="is-left">Município</th>
                            <th class="is-left">Parceira</th>
                            <th>Data proposta</th>
                            <th title="A data proposta cabe no vencimento da nota?">Prazo</th>
                            <th class="is-left">Serviço</th>
                            <th title="Fim planejado da operação 20">Fim op. 20</th>
                            <th>Vencimento</th>
                            <th><span class="visually-hidden">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="sent-proposal-{{ $row['id'] }}">
                                @if ($canProgram)
                                    <td><input class="form-check-input" type="checkbox" data-ops-row value="{{ $row['id'] }}" wire:model.defer="selected" @change="recount()" aria-label="Marcar a proposta da obra {{ $row['note'] }}"></td>
                                @endif
                                <td><x-ops.note :note="$row['note']" :sub="$row['type']" /></td>
                                <td class="is-left">
                                    <span class="d-block text-truncate" title="{{ $row['city'] }}">{{ $row['city'] ?: '—' }}</span>
                                    @if ($row['base'])
                                        <span class="ops-sub text-truncate">{{ $row['base'] }}</span>
                                    @endif
                                </td>
                                <td class="is-left">
                                    <span class="d-block text-truncate" title="{{ $row['company'] }}">{{ $row['company'] ?: '—' }}</span>
                                    <span class="ops-sub">{{ $row['age'] }}</span>
                                </td>
                                <td><x-ops.date :date="$row['date']" :tone="$row['dateTone']" :sub="$row['hours']" :hint="$row['dateHint']" /></td>
                                <td>
                                    @if ($row['deadline'])
                                        <x-ops.badge sm :tone="$row['deadline']['tone']" :label="$row['deadline']['label']" :hint="$row['deadline']['hint']" />
                                    @else
                                        <span class="ops-empty" title="A nota não tem vencimento">—</span>
                                    @endif
                                </td>
                                <td class="is-left">
                                    <span class="d-block text-truncate" title="{{ $row['service'] }}{{ $row['note_obs'] ? ' · ' . $row['note_obs'] : '' }}">{{ $row['service'] ?? 'Sem tipo de serviço' }}</span>
                                    <span class="ops-sub text-truncate" title="Percentual programado e equipes de linha morta (LM), regularização e linha viva (LV)">{{ $row['detail'] }}</span>
                                </td>
                                <td><x-ops.date :date="$row['end']" :tone="$row['endTone']" hint="Fim planejado da operação 20 no SAP" /></td>
                                <td><x-ops.date :date="$row['dueAt']" hint="Vencimento da nota" /></td>
                                <td>
                                    <div class="d-inline-flex align-items-center gap-1">
                                        @if ($canProgram)
                                            <button type="button" class="btn btn-primary btn-sm ops-action" wire:click="approve({{ $row['id'] }})" wire:loading.attr="disabled" wire:target="approve({{ $row['id'] }})"><i class="ri-check-line" aria-hidden="true"></i> Aprovar</button>
                                        @endif
                                        <div class="dropdown ops-row-actions">
                                            <button class="btn btn-outline-secondary btn-sm ops-row-menu" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações da proposta da obra {{ $row['note'] }}"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                @if ($canProgram)
                                                    <li><button type="button" class="dropdown-item" wire:click="openAdjust({{ $row['id'] }})"><i class="ri-edit-2-line" aria-hidden="true"></i> Ajustar e aprovar</button></li>
                                                    <li><button type="button" class="dropdown-item text-danger" wire:click="openReturn({{ $row['id'] }})"><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Devolver à parceira</button></li>
                                                    <li><hr class="dropdown-divider"></li>
                                                @endif
                                                <li><a class="dropdown-item" href="{{ route('work_schedule.work', $row['noteId']) }}"><i class="ri-external-link-line" aria-hidden="true"></i> Abrir a obra</a></li>
                                            </ul>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <x-ops.pager :paginator="$list" :per-page="$perPage" :sizes="\App\Http\Livewire\WorkSchedules\Sent::PAGE_SIZES" />
    </section>

    @if ($canProgram && $tab === 'para_aprovar')
        <div wire:ignore>
            <x-ops.selection-bar>
                <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="approveSelected"><i class="ri-check-double-line" aria-hidden="true"></i> Aprovar selecionadas</button>
            </x-ops.selection-bar>
        </div>
    @endif

    @if ($returningId && $returning && $canProgram)
        <x-ops.modal title="Devolver à parceira" :eyebrow="((int) $returning->Note->type_note === 2 ? 'OV ' : 'Nota ') . $returning->Note->note . ' · ' . $returning->planned_date->format('d/m/Y')" close="closeReturn">
            <p class="ops-modal-note">A data volta para a parceira com o motivo, e ela propõe outra. A proposta devolvida fica no histórico da obra.</p>
            <label class="form-label" for="ws-return-reason">Por que a data não serve</label>
            <textarea id="ws-return-reason" rows="3" class="form-control" maxlength="2000" wire:model.defer="returnReason" placeholder="Ex.: depois do vencimento da nota; material ainda não liberado"></textarea>
            @error('returnReason') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeReturn">Fechar</button>
                <button type="button" class="btn btn-danger" wire:click="confirmReturn" wire:loading.attr="disabled" wire:target="confirmReturn"><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Devolver</button>
            </x-slot>
        </x-ops.modal>
    @endif

    @if ($adjustingId && $adjusting && $canProgram)
        <x-ops.modal title="Ajustar e aprovar" :eyebrow="((int) $adjusting->Note->type_note === 2 ? 'OV ' : 'Nota ') . $adjusting->Note->note . ' · proposta para ' . $adjusting->planned_date->format('d/m/Y')" close="closeAdjust" size="modal-lg">
            <p class="ops-modal-note">Corrija o que a parceira propôs e aprove: a programação vira oficial com os seus dados. A proposta original fica no histórico da obra ("Aprovou com ajuste") e a parceira vê a data aprovada no portal.</p>
            @include('livewire.work-schedules.partials.grid-fields', ['withDate' => true, 'internal' => true])
            <label class="form-label mt-3" for="ws-adjust-reason">Por que ajustou (opcional, fica no histórico)</label>
            <textarea id="ws-adjust-reason" rows="2" class="form-control" maxlength="2000" wire:model.defer="form.adjust_reason" placeholder="Ex.: data depois do vencimento; equipe de LV só disponível na terça"></textarea>
            @error('form.return_reason') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeAdjust">Fechar</button>
                <button type="button" class="btn btn-primary" wire:click="confirmAdjust" wire:loading.attr="disabled" wire:target="confirmAdjust"><i class="ri-check-line" aria-hidden="true"></i> Aprovar com ajuste</button>
            </x-slot>
        </x-ops.modal>
    @endif

    @if ($confirmingId && $confirming && $canProgram)
        <x-ops.modal title="Confirmar execução" :eyebrow="((int) $confirming->Note->type_note === 2 ? 'OV ' : 'Nota ') . $confirming->Note->note . ' · ' . $confirming->planned_date->format('d/m/Y')" close="closeConfirm" size="modal-lg">
            <p class="ops-modal-note">Programado: {{ $confirming->planned_percent }}%. O valor começa com o que a parceira informou; corrija se precisar. Se executou menos, classifique a restrição. Com 100% na obra, ela passa a aguardar o informe de obra; se faltar, volta para a parceira propor o restante.</p>
            <div class="ops-notice"><i class="ri-file-edit-line" aria-hidden="true"></i><div><strong>A parceira informou {{ $confirming->reported_percent }}%</strong>@if ($confirming->report_note): {{ $confirming->report_note }}@endif</div></div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="ws-executed">% executado</label>
                    <input id="ws-executed" type="number" min="0" max="100" class="form-control" wire:model.defer="form.executed_percent">
                    @error('form.executed_percent') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
                @include('livewire.work-schedules.partials.restriction-fields', ['partialHint' => true])
            </div>
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeConfirm">Fechar</button>
                <button type="button" class="btn btn-primary" wire:click="confirmExecution" wire:loading.attr="disabled" wire:target="confirmExecution"><i class="ri-check-line" aria-hidden="true"></i> Confirmar</button>
            </x-slot>
        </x-ops.modal>
    @endif

    @if ($returningReportId && $returningReport && $canProgram)
        <x-ops.modal title="Devolver o informe" :eyebrow="((int) $returningReport->Note->type_note === 2 ? 'OV ' : 'Nota ') . $returningReport->Note->note . ' · ' . $returningReport->planned_date->format('d/m/Y')" close="closeConfirm">
            <p class="ops-modal-note">A parceira informou {{ $returningReport->reported_percent }}%. O informe volta para ela com o motivo e ela informa de novo. Fica no histórico da obra.</p>
            <label class="form-label" for="ws-report-return">O que está errado no informe</label>
            <textarea id="ws-report-return" rows="3" class="form-control" maxlength="2000" wire:model.defer="returnReason" placeholder="Ex.: a fiscalização viu só metade do trecho executado"></textarea>
            @error('returnReason') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeConfirm">Fechar</button>
                <button type="button" class="btn btn-danger" wire:click="confirmReturnReport" wire:loading.attr="disabled" wire:target="confirmReturnReport"><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Devolver</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
