{{-- Caixa "Sem programação" (a carteira): padrão em docs/PADRAO_LISTAS_OPERACIONAIS.md. Quem programa marca as obras e as envia à parceira
     para ela propor as datas (docs/programacao/README.md, "Fluxo"); o responsável só acompanha. --}}
<div class="closure-dash my-panel ops-list" x-data="opsSelection()">

    <x-ops.hero
        eyebrow="Programação · Carteira"
        title="Obras sem programação"
        subtitle="Obras contratadas, com a ordem liberada no SAP e o fim da operação 20 planejado, que ainda não têm programação oficial. Marque as obras e envie à parceira para ela propor as datas.">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            @if (!$canProgram)
                <span class="ops-mode-pill" title="Só a Gestão e o programador da regional enviam obras à parceira."><i class="ri-eye-line" aria-hidden="true"></i> Só visão</span>
            @endif
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="exportToExcel" wire:loading.attr="disabled" wire:target="exportToExcel">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </x-ops.hero>

    {{-- As três situações que o programador acompanha; cada cartão filtra a lista (de novo no mesmo cartão, volta para todas). --}}
    <section class="ops-stats" aria-label="Envio à parceira" data-tour="prog.cartoes">
        @foreach ([
            ''            => ['Na carteira', 'muted', 'ri-briefcase-4-line', 'total', 'Todas as obras sem programação oficial, com os filtros da lista'],
            'nao_enviada' => ['Não enviadas', 'red', 'ri-mail-forbid-line', 'nao_enviada', 'Obras que você ainda não enviou à parceira (inclui as sem parceira contratada)'],
            'aguardando'  => ['Aguardando a parceira', 'amber', 'ri-time-line', 'aguardando', 'Enviadas: falta a parceira propor a data'],
            'proposta'    => ['Para aprovar', 'blue', 'ri-calendar-check-line', 'proposta', 'A parceira propôs a data: aprove, ajuste ou devolva'],
        ] as $value => [$label, $tone, $icon, $count, $title])
            <x-ops.stat :tone="$tone" :icon="$icon" :label="$label" :value="number_format($sendingCounts[$count], 0, ',', '.')" :active="$envio === $value"
                wire:click.prevent="$set('envio', '{{ $value === $envio ? '' : $value }}')" :title="$title" />
        @endforeach
    </section>

    <section class="ops-toolbar" aria-label="Filtros da lista">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar nota, ordem ou PEP" label="Buscar nota, ordem ou PEP" />

            <x-ops.segmented name="workSchedulePendingType" label="Tipo de obra" wire:model.live="type" :options="\App\Services\WorkSchedules\PendingWorksQuery::TYPES" />

            <x-ops.segmented name="workSchedulePendingDeadline" label="Fim planejado da operação 20" wire:model.live="prazo" :options="\App\Services\WorkSchedules\PendingWorksQuery::DEADLINES" />

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar tudo</button>
            @endif
        </div>

        <div class="ops-toolbar-row" data-tour="prog.filtros">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>

        @if ($this->hasListFilters())
            <div class="ops-toolbar-row">
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Obras sem programação">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Sem programação</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'obra' : 'obras' }}, da que vence antes para a que vence depois</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="$canProgram ? 10 : 9" />

        @if ($rows->isEmpty())
            <div class="mp-panel-body" wire:key="work-schedules-pending-empty">
                @if (!$hasScope)
                    <x-closure.empty-state title="Nenhuma base de construção vinculada a você"
                        text="Peça à Administração para associar as suas bases de construção no seu cadastro de usuário. As obras delas aparecem aqui." icon="ri-map-pin-user-line" />
                @elseif ($hasCriteria)
                    <x-closure.empty-state title="Nenhum resultado para os filtros escolhidos" text="Ajuste ou limpe os filtros para ver mais obras." icon="ri-inbox-line" />
                    <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                @else
                    <x-closure.empty-state title="Nenhuma obra sem programação"
                        text="Quando uma ordem contratada for liberada no SAP com o fim da operação 20 planejado, a obra aparece aqui." icon="ri-calendar-check-line" />
                @endif
            </div>
        @else
            <div class="ops-table-wrap" wire:key="work-schedules-pending-table" wire:loading.delay.class="d-none">
                <table class="table ops-table" data-tour="prog.lista">
                    <colgroup>
                        @if ($canProgram)
                            <col style="width: 40px">
                        @endif
                        <col style="width: 104px">
                        <col style="width: 148px">
                        <col style="width: 140px">
                        <col style="width: 140px">
                        <col style="width: 108px">
                        <col style="width: 96px">
                        <col style="width: 150px">
                        <col style="width: 140px">
                        <col style="width: 96px">
                    </colgroup>
                    <thead>
                        <tr>
                            @if ($canProgram)
                                <th><input class="form-check-input" type="checkbox" wire:model.live="selectAll" wire:click="setSelectAll" @checked($selectAll) aria-label="Marcar as obras da página que ainda não foram enviadas"></th>
                            @endif
                            <th>Nota/OV</th>
                            <th>Ordem e PEP</th>
                            <th class="is-left">Empreiteira</th>
                            <th class="is-left">Município</th>
                            <th title="Fim planejado da operação 20">Fim op. 20</th>
                            <th>Vencimento</th>
                            <th class="is-left">Responsáveis</th>
                            <th title="Envio à parceira para ela propor a data">Envio</th>
                            <th><span class="visually-hidden">Ação</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="work-{{ $row['id'] }}">
                                @if ($canProgram)
                                    <td>
                                        <input class="form-check-input" type="checkbox" data-ops-row value="{{ $row['id'] }}" wire:model="selected" @disabled(!$row['canSend']) @change="recount()"
                                            aria-label="Marcar a obra {{ $row['note'] }}" title="{{ $row['canSend'] ? 'Marcar para enviar à parceira' : ($row['sending']['key'] === 'sem_parceira' ? 'Obra sem parceira contratada' : 'Já está com a parceira') }}">
                                    </td>
                                @endif
                                <td><x-ops.note :note="$row['note']" :sub="$row['type'] . ($row['rubrica'] ? ' · ' . $row['rubrica'] : '')" /></td>
                                <td>
                                    <span class="copy-text" data-value="{{ $row['orders'][0] ?? '' }}">{{ $row['orders'][0] ?? '—' }}</span>
                                    @if (count($row['orders']) > 1)
                                        <x-ops.badge sm tone="muted" :label="'+' . (count($row['orders']) - 1)" :hint="'Ordens sem programação: ' . implode(', ', $row['orders'])" />
                                    @endif
                                    <span class="ops-sub text-truncate" title="{{ implode(', ', $row['peps']) }}">{{ implode(', ', $row['peps']) }}</span>
                                </td>
                                <td class="is-left"><span class="d-block text-truncate" title="{{ $row['company'] }}">{{ $row['company'] ?: '—' }}</span></td>
                                <td class="is-left">
                                    <span class="d-block text-truncate" title="{{ $row['city'] }}">{{ $row['city'] ?: '—' }}</span>
                                    @if ($row['base'])
                                        <span class="ops-sub text-truncate" title="Regional {{ $row['base'] }}{{ $row['region'] ? ', região ' . $row['region'] : '' }}">{{ $row['base'] }}</span>
                                    @endif
                                </td>
                                <td><x-ops.date :date="$row['plannedTo']" :tone="$row['endTone']" :sub="$row['endSub']" :hint="$row['endHint']" /></td>
                                <td><x-ops.date :date="$row['dueAt']" hint="Vencimento da nota" /></td>
                                <td class="is-left">
                                    @if ($row['programmers'])
                                        <span class="d-block text-truncate" title="Programador: {{ implode(', ', $row['programmers']) }}">{{ $row['programmers'][0] }}{{ count($row['programmers']) > 1 ? ' e mais ' . (count($row['programmers']) - 1) : '' }}</span>
                                    @else
                                        <x-ops.badge sm tone="amber" label="Sem programador" :hint="$row['base'] ? 'A regional ' . $row['base'] . ' não tem programador cadastrado' : 'O município da obra não tem regional cadastrada'" />
                                    @endif
                                    <span class="ops-sub text-truncate" title="Responsável: {{ $row['responsibles'] ? implode(', ', $row['responsibles']) : 'nenhum na regional nem na empresa' }}">{{ $row['responsibles'] ? 'Resp. ' . $row['responsibles'][0] : 'Sem responsável' }}</span>
                                </td>
                                <td>
                                    <x-ops.badge sm :tone="$row['sending']['tone']" :label="$row['sending']['label']" :hint="$row['sending']['hint']" />
                                    @if ($row['sending']['deadline'])
                                        <x-ops.badge sm :tone="$row['sending']['deadline']['tone']" :label="$row['sending']['deadline']['label']" :hint="$row['sending']['deadline']['hint']" />
                                    @endif
                                    @if ($row['sending']['sub'])
                                        <span class="ops-sub">{{ $row['sending']['sub'] }}</span>
                                    @endif
                                </td>
                                <td><a class="btn btn-primary btn-sm ops-action" data-tour="prog.abrir" href="{{ route('work_schedule.work', $row['id']) }}" title="Abrir a obra"><i class="ri-calendar-event-line" aria-hidden="true"></i> Abrir</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <x-ops.pager :paginator="$lists" :per-page="$perPage" :sizes="\App\Http\Livewire\WorkSchedules\Pending::PAGE_SIZES" />
    </section>

    @if ($canProgram)
        <div wire:ignore>
            <x-ops.selection-bar>
                <button type="button" class="btn btn-light btn-sm btn-dash" data-tour="prog.enviar" wire:click.prevent="openSend"><i class="ri-send-plane-line" aria-hidden="true"></i> Enviar à parceira</button>
            </x-ops.selection-bar>
        </div>
    @endif

    @if ($sending && $canProgram)
        <x-ops.modal title="Enviar à parceira" :eyebrow="count($selected) === 1 ? '1 obra marcada' : count($selected) . ' obras marcadas'" close="closeSend">
            <p class="ops-modal-note">Cada obra vai para a parceira da contratação dela, que passa a vê-la no portal e propõe as datas. As propostas aparecem em "Enviadas à parceira", aba Para aprovar. Obra que já está com a parceira não é enviada de novo.</p>
            <label class="form-label" for="ws-send-message">Orientação para a parceira (opcional)</label>
            <textarea id="ws-send-message" rows="3" class="form-control" maxlength="2000" wire:model="message" placeholder="Ex.: priorizar antes do vencimento; equipe de linha viva disponível só às terças"></textarea>
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeSend">Fechar</button>
                <button type="button" class="btn btn-primary" wire:click="send" wire:loading.attr="disabled" wire:target="send"><i class="ri-send-plane-line" aria-hidden="true"></i> Enviar</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
