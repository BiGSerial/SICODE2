{{-- Tabela das abas Produção e Publicados em espera (mesma anatomia; o escopo só existe na Produção). `$rows` vem do
     PublicationAccompanyRowPresenter; a view só desenha. Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md. --}}
@php $waiting = $tab === 'espera'; @endphp

<div class="ops-table-wrap" wire:loading.delay.class="d-none">
    <table class="table ops-table">
        <colgroup>
            <col style="width: 150px">
            <col style="width: 70px">
            <col style="width: 110px">
            @unless ($waiting)<col style="width: 110px">@endunless
            <col style="width: 80px">
            <col style="width: 150px">
            <col style="width: 130px">
            <col style="width: 170px">
            <col style="width: 100px">
            <col style="width: 100px">
            <col style="width: 110px">
            <col style="width: 130px">
            <col style="width: 190px">
        </colgroup>
        <thead>
            <tr>
                <th>Nota</th>
                <th>Arquivos</th>
                <th>Ordens</th>
                @unless ($waiting)<th>Escopo</th>@endunless
                <th>Equip.</th>
                <th class="is-left">Empreiteira</th>
                <th class="is-left">Município</th>
                <th class="is-left">Descrição</th>
                <th>Atribuído</th>
                <th>Informado</th>
                <th>Vencimento</th>
                <th>Status</th>
                <th><span class="visually-hidden">Ação</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr wire:key="pub-{{ $tab }}-{{ $row['id'] }}"
                    @if ($waiting)
                        wire:dblclick="$dispatchTo('btzero.view.compare-form', 'showCompareForm', [{{ $row['noteId'] }}])"
                    @else
                        wire:dblclick="showForm({{ $row['id'] }})"
                    @endif
                    @class(['ops-row-' . $row['state'] => $row['state'] !== 'free', 'ops-row-priority' => $row['priority']])>
                    <td>
                        <x-ops.note :note="$row['note']">
                            @if ($row['priority'])
                                <x-ops.badge sm tone="red" icon="ri-alert-fill" label="Prioridade" class="ops-clickable" hint="Clique para ver a informação da prioridade desta Nota/OV" wire:click.prevent="$dispatch('infoPriority', ['{{ $row['id'] }}'])" />
                            @endif
                            @if ($row['express'])
                                <x-ops.badge sm tone="teal" icon="ri-fire-line" label="Expressa" hint="Nota expressa: prazo de execução de 45 dias" />
                            @endif
                            @if ($row['awaitingWork'])
                                <x-ops.badge sm tone="amber" icon="ri-alert-line" label="Sem informe" hint="Só há o formulário do BT Zero; o informe da obra ainda não chegou" />
                            @endif
                            <x-work-report.canceled-badge :report="$row['canceled'] ?? null" />
                            <x-legal.note-demand-tags :demands="$row['legal']" :row-key="'services-publication-' . $tab . '-' . $row['id']" />
                        </x-ops.note>
                    </td>
                    <td><x-files.select-download-list :files="$row['files']" :tacit-file-ids="$tacitFileIds" /></td>
                    <td>
                        @forelse ($row['orders'] as $order)
                            <span class="d-block">{{ $order }}</span>
                        @empty
                            <span class="ops-empty">—</span>
                        @endforelse
                    </td>
                    @unless ($waiting)
                        {{-- Duplo clique no carimbo abre o informe desta linha (dados e anexos); `.stop` para não abrir também o da linha. --}}
                        <td @if ($row['informeId']) class="ops-clickable" title="Duplo clique para ver o informe e os anexos"
                            wire:dblclick.stop="$dispatchTo('partner.show.show-work-form', 'show_form', [{{ $row['informeId'] }}])" @endif>
                            <x-ops.informe-tag :id="$row['informeId']" :scopes="$row['scopes']" :canceled="(bool) ($row['canceled'] ?? null)" compact />
                        </td>
                    @endunless
                    <td>
                        @if ($row['equipment'])
                            <x-ops.badge sm tone="muted" :label="$row['equipment']" hint="Quantidade de equipamentos do informe" />
                        @else
                            <span class="ops-empty">—</span>
                        @endif
                    </td>
                    <td class="is-left"><span class="d-block text-truncate" title="{{ $row['company'] }}">{{ $row['company'] ?: '—' }}</span></td>
                    <td class="is-left"><span class="d-block text-truncate" title="{{ $row['city'] }}">{{ $row['city'] ?: '—' }}</span></td>
                    <td class="is-left"><span class="d-block text-truncate" title="{{ $row['material'] }}">{{ $row['material'] ?: '—' }}</span></td>
                    <td><x-ops.age :date="$row['attAt']" :days="$row['attDays']" rule="assigned" /></td>
                    <td><x-ops.age :date="$row['informedAt']" rule="informed" /></td>
                    <td><x-ops.date :date="$row['dueAt']" :tone="$row['dueTone']" :sub="\App\Support\Ops\ControlAge::remainingLabel($row['dueLeft'])" :hint="$row['dueHint']" /></td>
                    <td>
                        @if ($row['reviewing'])
                            <x-ops.badge :tone="$row['statusTone']" :label="$row['statusLabel']" hint="O informe foi devolvido e está em revisão" />
                        @else
                            <x-ops.badge :tone="$row['statusTone']" :label="$row['statusLabel']" class="ops-clickable" hint="Ver o histórico deste status"
                                wire:click="$dispatchTo('components.status.show-status', 'showStatus', [{{ $row['id'] }}, {{ $row['status'] }}])" />
                        @endif
                        <x-ops.sap-wait :sap="$row['sap']" />
                    </td>
                    <td>
                        <div class="d-inline-flex gap-1">
                            @if ($row['canFinish'] ?? false)
                                <button type="button" class="btn btn-danger btn-sm ops-action" wire:click.prevent="askFinishCanceled({{ $row['id'] }})" title="O informe foi cancelado: finaliza a atividade por cancelamento e registra na análise quem cancelou e quando">
                                    <i class="ri-checkbox-circle-line" aria-hidden="true"></i> Finalizar
                                </button>
                            @endif
                            @if ($row['canAct'])
                                <button type="button" class="btn btn-primary btn-sm ops-action" wire:click.prevent="$dispatchTo('services.publication.forms.jobform', 'showProduction', [{{ $row['id'] }}])" title="Abrir o formulário da publicação">
                                    <i class="ri-play-circle-line" aria-hidden="true"></i> {{ $row['actionLabel'] }}
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-sm ops-action" wire:click.prevent="goTransferProd({{ $row['id'] }})" title="Transferir esta Nota/OV para outro usuário">
                                    <i class="ri-arrow-left-right-line" aria-hidden="true"></i><span class="visually-hidden">Transferir</span>
                                </button>
                            @elseif ($row['block'])
                                <x-ops.badge tone="blue" label="Bloqueada" hint="Esta Nota/OV está bloqueada e não pode ser iniciada agora" />
                            @endif

                            @if ($row['returnKind'] === 'work' || (!$waiting && $row['returnKind'] === 'ramal'))
                                <button type="button" class="btn btn-outline-danger btn-sm ops-action"
                                    wire:click.prevent="$dispatchTo('production.return.return-{{ $row['returnKind'] === 'ramal' ? 'ramal-work' : 'work' }}', 'toReturn', [{{ $row['id'] }}])" title="Devolver o informe para a empreiteira">
                                    <i class="ri-delete-back-2-line" aria-hidden="true"></i> Devolver
                                </button>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
