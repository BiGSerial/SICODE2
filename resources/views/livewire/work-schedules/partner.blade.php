@php
    use App\Http\Livewire\WorkSchedules\Partner;
    use App\Services\PartnerAccess\PartnerAccessGate;

    $n     = fn (string $key) => number_format((int) ($counts[$key] ?? 0), 0, ',', '.');
    $empty = [
        'aguardando'   => ['Nenhuma obra esperando a sua data', 'Quando o programador enviar uma obra para a sua empresa, ou faltar data para uma parte dela, ela aparece aqui.'],
        'em_aprovacao' => ['Nenhuma data em aprovação', 'As datas que você propõe ficam aqui até o programador aprovar, ajustar ou devolver.'],
        'programadas'  => ['Nenhuma obra programada', 'As obras com as datas aprovadas aparecem aqui até somarem 100% executado.'],
        'informe'      => ['Nenhuma obra esperando o informe', 'Quando a execução confirmada somar 100%, a obra aparece aqui para você enviar o informe de obra.'],
    ][$tab];
    $canInform = PartnerAccessGate::allows(auth()->user(), 'conclusion_reports.create');
@endphp

{{-- Portal da parceira · Programação (docs/programacao/README.md, "Fluxo"): só as obras enviadas à empresa; a parceira propõe as datas. --}}
<div class="closure-dash my-panel ops-list">

    <x-ops.hero eyebrow="Portal da parceira · Programação" title="Obras para programar"
        subtitle="Obras que o programador enviou à sua empresa. Abra a obra para propor as datas e, no dia de cada uma, informar o % executado na grade. Com a obra 100% executada, envie o informe de obra." />

    <section class="ops-stats" aria-label="Resumo das obras" data-tour="parc.abas">
        <x-ops.stat tone="amber" icon="ri-calendar-todo-line" label="Esperando a sua data" :value="$n('aguardando')" :active="$tab === 'aguardando'"
            wire:click.prevent="setTab('aguardando')" title="Obras enviadas a você que ainda precisam de data para alguma parte" />
        <x-ops.stat tone="blue" icon="ri-time-line" label="Em aprovação" :value="$n('em_aprovacao')" :active="$tab === 'em_aprovacao'"
            wire:click.prevent="setTab('em_aprovacao')" title="Datas que você propôs, esperando o programador" />
        <x-ops.stat tone="green" icon="ri-calendar-check-line" label="Programadas" :value="$n('programadas')" :active="$tab === 'programadas'"
            wire:click.prevent="setTab('programadas')" title="Obras com as datas aprovadas, em execução" />
        <x-ops.stat tone="muted" icon="ri-file-list-3-line" label="Informe de obra" :value="$n('informe')" :active="$tab === 'informe'"
            wire:click.prevent="setTab('informe')" title="Obras 100% executadas, esperando o seu informe de obra" />
    </section>

    <section class="ops-toolbar" aria-label="Busca">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar nota ou OV" label="Buscar nota ou OV" />
        </div>
    </section>

    <section class="mp-panel" aria-label="Obras">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">{{ Partner::TABS[$tab] }}</h2>
                <div class="mp-panel-sub">
                    {{ number_format($list->total(), 0, ',', '.') }} {{ $list->total() === 1 ? 'obra' : 'obras' }}{{ in_array($tab, ['programadas', 'informe'], true) ? ', da atualizada mais recente para a mais antiga' : ', da enviada há mais tempo para a mais recente' }}
                </div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        @if ($rows->isEmpty())
            <div class="mp-panel-body" wire:key="ws-partner-empty-{{ $tab }}">
                <x-closure.empty-state icon="ri-calendar-line" :title="$empty[0]" :text="trim($search) !== '' ? 'Nenhuma obra com esse número nesta aba.' : $empty[1]" />
            </div>
        @else
            <div class="ops-table-wrap" wire:key="ws-partner-table-{{ $tab }}">
                <table class="table ops-table" data-tour="parc.lista">
                    <colgroup>
                        <col style="width: 112px">
                        <col style="width: 150px">
                        <col style="width: 140px">
                        <col style="width: 112px">
                        <col style="width: 100px">
                        <col style="width: 100px">
                        <col style="width: 300px">
                        <col style="width: 200px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Nota/OV</th>
                            <th class="is-left">Município</th>
                            <th>Ordens</th>
                            <th title="Fim planejado da operação 20">Fim op. 20</th>
                            <th>Vencimento</th>
                            <th>{{ $tab === 'informe' ? 'Concluída em' : 'Enviada em' }}</th>
                            <th class="is-left">Datas e orientação</th>
                            <th><span class="visually-hidden">Ação</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="ws-request-{{ $row['id'] }}">
                                <td><x-ops.note :note="$row['note']" :sub="$row['type']" /></td>
                                <td class="is-left">
                                    <span class="d-block text-truncate" title="{{ $row['city'] }}">{{ $row['city'] ?: '—' }}</span>
                                    @if ($row['base'])
                                        <span class="ops-sub text-truncate">{{ $row['base'] }}</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="copy-text" data-value="{{ $row['orders'][0] ?? '' }}">{{ $row['orders'][0] ?? '—' }}</span>
                                    @if (count($row['orders']) > 1)
                                        <x-ops.badge sm tone="muted" :label="'+' . (count($row['orders']) - 1)" :hint="'Ordens: ' . implode(', ', $row['orders'])" />
                                    @endif
                                </td>
                                <td><x-ops.date :date="$row['end']" :tone="$row['endTone']" :sub="$row['endSub']" hint="Fim planejado da operação 20 no SAP" /></td>
                                <td><x-ops.date :date="$row['dueAt']" hint="Vencimento da nota" /></td>
                                <td>
                                    @if ($tab === 'informe')
                                        <x-ops.date :date="$row['closedAt']" hint="Quando a execução confirmada somou 100%" />
                                    @else
                                        <x-ops.date :date="$row['sentAt']" hint="Quando o programador enviou a obra" />
                                    @endif
                                </td>
                                <td class="is-left">
                                    @if ($row['returned'])
                                        <x-ops.badge sm tone="red" icon="ri-arrow-go-back-line" :label="'Devolvida: ' . $row['returned']['date']->format('d/m/Y')" :hint="'Motivo: ' . $row['returned']['reason']" />
                                        <span class="ops-sub text-truncate" title="{{ $row['returned']['reason'] }}">{{ $row['returned']['reason'] }}</span>
                                    @endif
                                    @foreach ($row['dates'] as $date)
                                        <x-ops.badge sm :tone="$date['situation']['tone']" :label="$date['date']->format('d/m/Y') . ' · ' . ($date['executed'] !== null ? $date['executed'] . '% de ' : '') . $date['percent'] . '%'" :hint="$date['situation']['label'] . ': ' . $date['situation']['hint']" />
                                    @endforeach
                                    @if ($row['missing'] > 0 && $row['missing'] < 100)
                                        <x-ops.badge sm tone="amber" icon="ri-error-warning-line" :label="'Falta programar ' . $row['missing'] . '%'" hint="Parte da obra sem data: proponha outra data para o restante" />
                                    @endif
                                    @if ($row['deadline'])
                                        <x-ops.badge sm :tone="$row['deadline']['tone']" :label="$row['deadline']['label']" :hint="$row['deadline']['hint']" />
                                    @endif
                                    @if ($row['message'])
                                        <span class="ops-sub text-truncate" title="Orientação do programador: {{ $row['message'] }}"><i class="ri-chat-1-line" aria-hidden="true"></i> {{ $row['message'] }}</span>
                                    @elseif (!$row['returned'] && !$row['dates'])
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="d-inline-flex flex-wrap align-items-center justify-content-center gap-1">
                                        @if ($tab === 'informe')
                                            @if ($canInform)
                                                <a class="btn btn-primary btn-sm ops-action" href="{{ route('partner.report.workreport') }}"><i class="ri-file-list-3-line" aria-hidden="true"></i> Enviar informe</a>
                                            @endif
                                        @elseif ($row['toReport'] > 0)
                                            <a class="btn btn-primary btn-sm ops-action" href="{{ route('partner.work_schedule.work', $row['noteId']) }}" title="Abra a obra e digite o % executado na linha da data"><i class="ri-file-edit-line" aria-hidden="true"></i> Informar execução</a>
                                        @elseif ($row['canPropose'] && $row['missing'] > 0 && $tab !== 'em_aprovacao')
                                            <button type="button" class="btn btn-primary btn-sm ops-action" data-tour="parc.propor" wire:click="openPropose({{ $row['id'] }})"><i class="ri-calendar-event-line" aria-hidden="true"></i> {{ $row['dates'] ? 'Outra data' : 'Propor data' }}</button>
                                        @endif
                                        <a class="btn btn-outline-secondary btn-sm ops-action" href="{{ route('partner.work_schedule.work', $row['noteId']) }}"><i class="ri-external-link-line" aria-hidden="true"></i> Abrir</a>
                                    </div>
                                    @if ($tab === 'programadas' && $row['toReport'] === 0 && $row['nextReport'])
                                        <span class="ops-sub">Informe a partir de {{ $row['nextReport']->format('d/m') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <x-ops.pager :paginator="$list" />
    </section>

    @if ($requestId && $current)
        <x-ops.modal title="Propor data" :eyebrow="((int) $current->Note->type_note === 2 ? 'OV ' : 'Nota ') . $current->Note->note" close="closeModal" size="modal-lg">
            <p class="ops-modal-note">A data vai para o programador aprovar. Só depois de aprovada ela vira a programação oficial da obra. Se a obra levar mais de um dia, proponha uma data para cada parte, com o percentual dela.@if ($missing !== null && $missing < 100) Falta programar <strong>{{ $missing }}%</strong> da obra.@endif</p>
            @if ($current->message)
                <div class="ops-notice"><i class="ri-chat-1-line" aria-hidden="true"></i><div><strong>Orientação do programador:</strong> {{ $current->message }}</div></div>
            @endif
            @include('livewire.work-schedules.partials.grid-fields', ['withDate' => true, 'dateMin' => now()->toDateString()])
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeModal">Fechar</button>
                <button type="button" class="btn btn-primary" wire:click="propose" wire:loading.attr="disabled" wire:target="propose"><i class="ri-send-plane-line" aria-hidden="true"></i> Enviar para aprovação</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
