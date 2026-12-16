@php
    $statusFilter = $this->filterValues('status');
@endphp

{{-- ENCERRAMENTO no despacho da atividade: Ordens em acompanhamento, que o despachante pode antecipar por RI. Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md §13. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero
        class="ops-hero--control"
        :eyebrow="'Encerramento · ' . $areaLabel"
        :title="'Em acompanhamento — ' . $areaLabel"
        :subtitle="'Ordens do Encerramento em status de ' . $areaLabel . ', despachadas ou não.'">
    </x-ops.hero>

    <div>
        <div class="inbox-note my-2">
            <i class="ri-speed-line" aria-hidden="true"></i>
            <span>A Ordem sai desta lista sozinha quando o status muda.
                @if ($canDispatch && $receivesRi)
                    Para <strong>antecipar</strong>, despache a obra a um usuário da atividade: ele resolve em <strong>Meus RIs</strong>.
                @elseif ($canDispatch)
                    Para antecipar obras daqui, peça à gestão para ligar <strong>Encerramento → {{ $service?->service ?? $areaLabel }}</strong> em Configurações → Retorno interno.
                @endif
            </span>
        </div>

        @if (count($mapped) === 0)
            <section class="mp-panel">
                <div class="mp-panel-body">
                    <x-closure.empty-state icon="ri-route-line" title="Esta caixa ainda não tem status configurados" :text="'Escolha quais status do usuário pertencem a ' . $areaLabel . ' para as Ordens aparecerem aqui.'" />
                    <div class="text-center mt-2"><span class="small text-muted">Peça à gestão do Encerramento para definir os status desta caixa.</span></div>
                </div>
            </section>
        @else
            <section class="ops-stats" aria-label="Ordens por status usuário" data-tour="enc.status">
                <x-ops.stat tone="teal" label="Em acompanhamento" :value="number_format(array_sum($counts), 0, ',', '.')" icon="ri-stack-line" :active="false" disabled />
                @foreach ($counts as $prefix => $count)
                    <x-ops.stat tone="blue" :label="$prefix" :value="number_format($count, 0, ',', '.')" icon="ri-flag-line" :active="in_array((string) $prefix, $statusFilter, true)"
                        wire:click.prevent="togglePrefix('{{ $prefix }}')" wire:key="inbox-kpi-{{ $prefix }}" :title="'Filtrar pelo status ' . $prefix" />
                @endforeach
            </section>

            <section class="ops-toolbar" aria-label="Filtros da caixa">
                <div class="ops-toolbar-row">
                    <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar ordem ou nota" label="Buscar ordem ou nota" />

                    <x-closure.bulk-search :terms="$bulkTerms" :open="$bulkOpen" />

                    <x-ops.segmented name="inboxOrderType" label="Tipo de ordem" wire:model.live="type" :options="['all' => 'Todos', 'P' => 'P · Passivo', 'M' => 'M · Meta atual', 'F' => 'F · Meta futura']" />

                    <span class="ops-toolbar-spacer"></span>

                    @if ($hasCriteria)
                        <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
                    @endif
                </div>

                <div class="ops-toolbar-row">
                    <span class="ops-toolbar-label">Filtros</span>
                    <x-ops.filters :payload="$this->listFilterPayload()" />
                </div>

                @if ($this->hasListFilters())
                    <div class="ops-toolbar-row">
                        <x-ops.chips :chips="$this->listFilterChips()" />
                    </div>
                @endif

                <x-closure.bulk-search-result :report="$this->bulkReport()" />
            </section>

            <section class="mp-panel" aria-label="Ordens em acompanhamento">
                <div class="mp-panel-head">
                    <div>
                        <h2 class="mp-panel-title">Ordens em acompanhamento</h2>
                        <div class="mp-panel-sub">{{ number_format($accompanying->total(), 0, ',', '.') }} {{ $accompanying->total() === 1 ? 'Ordem' : 'Ordens' }}@if ($hasCriteria) com os filtros atuais @endif @if (!$paymentView) · o tempo no status só existe para as já despachadas @endif</div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="mp-pill" wire:loading.delay>Atualizando…</span>
                        <button type="button" class="btn btn-sm btn-outline-primary btn-dash" wire:click.prevent="exportList" wire:loading.attr="disabled" wire:target="exportList">
                            <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
                        </button>
                    </div>
                </div>

                <div class="mp-panel-body pb-0"><x-closure.signal-legend /></div>

                <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="$paymentView ? 10 : 9" />

                @if ($rows->isEmpty())
                    <div class="mp-panel-body">
                        <x-closure.empty-state
                            icon="ri-radar-line"
                            :title="$hasCriteria ? 'Nenhuma Ordem para os filtros escolhidos' : 'Nenhuma Ordem neste momento'"
                            :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais Ordens.' : 'Quando uma Ordem do Encerramento entrar em um status de ' . $areaLabel . ', ela aparece aqui.'" />
                        @if ($hasCriteria)
                            <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                        @endif
                    </div>
                @else
                    <div class="ops-table-wrap" wire:loading.delay.class="d-none">
                        <table class="table ops-table">
                            <colgroup>
                                @foreach ($paymentView ? [56, 120, 130, 230, 190, 120, 130, 170, 150, 180, 130] : [56, 120, 130, 90, 230, 130, 170, 130, 130, 180, 130] as $w)
                                    <col style="width: {{ $w }}px">
                                @endforeach
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>Tipo</th>
                                    <th class="is-left">Nota</th>
                                    <th>Ordem</th>
                                    @unless ($paymentView)
                                        <th>Compet.</th>
                                    @endunless
                                    <th class="is-left">Obra / Município</th>
                                    @if ($paymentView)
                                        <th class="is-left" title="Empresa e tipo do informe da obra">Informe</th>
                                        <th class="is-right" title="Valor da ADS do informe">Valor ADS</th>
                                        <th title="Prazo de medição: dias úteis após a entrega da ADS (Final) ou a aprovação do engenheiro (Parcial)">Prazo de medição</th>
                                        <th class="is-left" title="Situação da Nota na fila de Pagamento e quem está com ela">Fila de Pagamento</th>
                                        <th title="Status usuário atual e há quanto tempo a Ordem está nele">Status usuário</th>
                                    @else
                                        <th class="is-right" title="Custo planejado (acima) e custo realizado (abaixo) da Ordem">Valor da obra</th>
                                        <th class="is-left">Status SAP</th>
                                        <th>Status usuário</th>
                                        <th>No status desde</th>
                                    @endif
                                    <th class="is-left">Situação no Encerramento</th>
                                    <th><span class="visually-hidden">Ação</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    @php
                                        $pay   = $row['payment'];
                                        $days  = $row['since'] ? (int) $row['since']->copy()->startOfDay()->diffInDays(\Carbon\Carbon::today(), true) : null;
                                        $daysT = \App\Support\Ops\DateLabel::since($days);
                                    @endphp
                                    <tr wire:key="inbox-order-{{ $row['id'] }}" @class(['signal-row', 'signal-' . $row['signalKey'] => $row['signalKey']]) @if ($row['signalKey']) data-signal="{{ $row['signalKey'] }}" title="{{ $row['signalHint'] }}" @endif data-ordem="{{ $row['ordem'] }}">
                                        <td><x-ops.badge :tone="$row['typeTone']" :label="$row['typeLetter'] ?? '—'" :hint="$row['typeLabel']" sm mono /></td>
                                        <td><x-ops.note :note="$row['note']" :parcial="$row['partialId']" /></td>
                                        <td>
                                            <div class="ops-cell-stack is-center">
                                                <span class="ops-note">{{ $row['ordem'] }}</span>
                                                @if ($paymentView)
                                                    <span class="ops-sub" title="Competência da Ordem">{{ $row['competence'] ?: '—' }}</span>
                                                @endif
                                            </div>
                                        </td>
                                        @unless ($paymentView)
                                            <td>{{ $row['competence'] }}</td>
                                        @endunless
                                        <td class="is-left">
                                            <div class="ops-cell-stack">
                                                <span class="d-block text-truncate w-100" title="{{ $row['work'] }}">{{ $row['work'] ?? '—' }}</span>
                                                <span class="ops-sub">{{ $row['city'] ?? '—' }}</span>
                                            </div>
                                        </td>

                                        @if ($paymentView)
                                            <td class="is-left">
                                                @if ($pay)
                                                    <div class="ops-cell-stack">
                                                        <span class="fw-semibold d-block text-truncate w-100" title="{{ $pay['company'] }}">{{ $pay['company'] ?: '—' }}</span>
                                                        <x-ops.badge :tone="$pay['scopeTone']" :label="$pay['scopeText']" :hint="$pay['scopeHint']" sm />
                                                    </div>
                                                @else
                                                    <span class="ops-empty">—</span>
                                                @endif
                                            </td>
                                            <td class="is-right"><x-ops.money :value="$pay['adsAmount'] ?? null" /></td>
                                            <td>
                                                @if ($pay && $pay['dueAt'])
                                                    <x-ops.date :date="$pay['dueAt']" :tone="$pay['dueTone']" :sub="$pay['dueLabel']" :hint="$pay['dueHint']" />
                                                @elseif ($pay)
                                                    <span class="ops-sub" title="{{ $pay['dueHint'] }}">não iniciado</span>
                                                @else
                                                    <span class="ops-empty">—</span>
                                                @endif
                                            </td>
                                            <td class="is-left">
                                                @if ($pay)
                                                    <div class="ops-cell-stack">
                                                        <x-ops.badge :tone="$pay['done'] ? 'green' : $pay['statusTone']" :label="$pay['done'] ? 'Concluída' : $pay['statusLabel']" hint="Situação da Nota na fila de Pagamento" />
                                                        <span class="ops-sub text-truncate w-100" title="Responsável pela Nota em Pagamento">{{ $pay['owner'] ?: 'Sem responsável' }}</span>
                                                    </div>
                                                @else
                                                    <x-ops.badge tone="muted" label="Fora da fila" hint="Esta Nota não está na fila de Pagamento" />
                                                @endif
                                            </td>
                                            <td>
                                                <div class="ops-cell-stack is-center">
                                                    @if ($row['statusUser'])
                                                        <x-ops.badge tone="blue" :label="$row['statusUser']" :hint="'Status usuário atual da Ordem' . ($row['statusSap'] ? ' · Status SAP: ' . $row['statusSap'] : '')" />
                                                    @else
                                                        <span class="ops-empty">—</span>
                                                    @endif
                                                    <span class="ops-sub" title="{{ $row['since'] ? ($row['estimated'] ? 'Primeira vez que o sistema viu a Ordem neste status; o início real pode ser anterior.' : 'Data em que a Ordem entrou neste status usuário') : 'Sem data registrada: a Ordem ainda não foi despachada ao Encerramento.' }}">{{ $daysT ?? 'sem registro' }}</span>
                                                </div>
                                            </td>
                                        @else
                                            <td class="is-right">
                                                <div class="ops-cell-stack is-end">
                                                    <span class="text-nowrap"><span class="text-muted">Plan.</span> <x-ops.money :value="$row['planned']" /></span>
                                                    <span class="text-nowrap"><span class="text-muted">Real.</span> <x-ops.money :value="$row['actual']" /></span>
                                                </div>
                                            </td>
                                            <td class="is-left"><span class="d-block text-truncate" title="{{ $row['statusSap'] }}">{{ $row['statusSap'] ?? '—' }}</span></td>
                                            <td>
                                                @if ($row['statusUser'])
                                                    <x-ops.badge tone="blue" :label="$row['statusUser']" hint="Status usuário atual da Ordem" />
                                                @else
                                                    <span class="ops-empty">—</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($row['since'])
                                                    <x-ops.date :date="$row['since']" :sub="$daysT"
                                                        :hint="$row['estimated'] ? 'Primeira vez que o sistema viu a Ordem neste status; o início real pode ser anterior.' : 'Data em que a Ordem entrou neste status usuário'" />
                                                @else
                                                    <span class="ops-sub" title="Sem data registrada: a Ordem ainda não foi despachada ao Encerramento.">sem registro</span>
                                                @endif
                                            </td>
                                        @endif

                                        <td class="is-left">
                                            <div class="ops-cell-stack">
                                                @if ($row['situation'])
                                                    <x-ops.badge :tone="$row['situation']['tone']" :label="$row['situation']['label']" hint="Situação da Ordem no Encerramento" />
                                                    @if ($row['holder'])
                                                        <span class="ops-sub text-truncate w-100" title="{{ $row['holder'] }}">{{ $row['holder'] }}</span>
                                                    @endif
                                                @else
                                                    <x-ops.badge tone="muted" label="Não despachada" hint="Ainda não foi despachada a ninguém no Encerramento" />
                                                @endif
                                                @if ($row['ri'])
                                                    <x-ops.badge sm class="ops-clickable" role="button" :tone="$row['ri']->breached ? 'red' : 'blue'" icon="ri-arrow-go-back-line" :label="'RI · ' . ($row['ri']->executorName ?? 'na fila do despacho')"
                                                        :hint="'RI #' . $row['ri']->ref->id . ' · ' . $row['ri']->effectiveStatus->label() . '. Clique para abrir.'" wire:click.prevent="$dispatchTo('internal-returns.show', 'openRi', [{{ $row['ri']->ref->id }}])" />
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            <div class="ops-cell-stack is-center">
                                                @if ($canDispatch && $receivesRi && !$row['ri'])
                                                    <button type="button" class="btn btn-primary btn-sm ops-action" data-tour="enc.antecipar" wire:click="anticipate({{ $row['id'] }})" title="Despachar a obra a um usuário da atividade, para resolver antes que o Encerramento peça"><i class="ri-send-plane-line" aria-hidden="true"></i> Despachar</button>
                                                @endif
                                                <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click="openDetail({{ $row['id'] }})" title="Ver os dados da Ordem {{ $row['ordem'] }} (só leitura)"><i class="ri-eye-line" aria-hidden="true"></i> Detalhes</button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <x-ops.pager :paginator="$accompanying" :per-page="$perPage" />
                @endif
            </section>
        @endif
    </div>
    {{-- Detalhe da Ordem: só leitura, dentro da atividade (não leva ao Encerramento). --}}
    @if ($detail)
        @php $pay = $detail['payment']; @endphp
        <x-ops.modal :title="'Ordem ' . $detail['ordem']" :eyebrow="'Nota ' . ($detail['note'] ?? '—') . ' · só leitura'" close="closeDetail" size="modal-lg">
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="ops-modal-card">
                        <div class="ops-modal-card-head tone-blue"><i class="ri-building-line" aria-hidden="true"></i> Obra</div>
                        <div class="ops-modal-card-body">
                            <div class="fw-semibold">{{ $detail['work'] ?? '—' }}</div>
                            <div class="ops-sub">{{ $detail['city'] ?? '—' }} · Competência {{ $detail['competence'] ?: '—' }}</div>
                            <div class="ops-sub">Rubrica: {{ $detail['rubric'] ?? '—' }}</div>
                            <div class="mt-2 d-flex flex-wrap gap-2">
                                <x-ops.badge :tone="$detail['typeTone']" :label="$detail['typeLabel'] ?? '—'" sm />
                                @if ($detail['statusUser'])<x-ops.badge tone="blue" :label="$detail['statusUser']" hint="Status usuário atual" sm />@endif
                            </div>
                            <div class="mt-2 small"><span class="text-muted">Plan.</span> <x-ops.money :value="$detail['planned']" /> · <span class="text-muted">Real.</span> <x-ops.money :value="$detail['actual']" /></div>
                            @if ($detail['statusSap'])<div class="ops-sub mt-1">Status SAP: {{ $detail['statusSap'] }}</div>@endif
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="ops-modal-card">
                        <div class="ops-modal-card-head tone-teal"><i class="ri-stack-line" aria-hidden="true"></i> Situação no Encerramento</div>
                        <div class="ops-modal-card-body">
                            @if ($detail['situation'])
                                <x-ops.badge :tone="$detail['situation']['tone']" :label="$detail['situation']['label']" />
                                @if ($detail['holder'])<div class="ops-sub mt-1">{{ $detail['holder'] }}</div>@endif
                            @else
                                <x-ops.badge tone="muted" label="Não despachada" />
                            @endif
                            <div class="ops-sub mt-2">No status {{ $detail['statusUser'] ?? '—' }}: {{ $detail['since'] ? $detail['since']->format('d/m/Y') : 'sem registro' }}</div>
                        </div>
                    </div>
                </div>
                @if ($paymentView)
                    <div class="col-12">
                        <div class="ops-modal-card">
                            <div class="ops-modal-card-head tone-amber"><i class="ri-bank-card-line" aria-hidden="true"></i> Pagamento</div>
                            <div class="ops-modal-card-body">
                                @if ($pay)
                                    <div class="row g-2">
                                        <div class="col-md-3"><div class="ops-sub">Informe</div><div class="fw-semibold">{{ $pay['company'] ?: '—' }}</div><x-ops.badge :tone="$pay['scopeTone']" :label="$pay['scopeText']" sm /></div>
                                        <div class="col-md-3"><div class="ops-sub">Valor ADS</div><x-ops.money :value="$pay['adsAmount'] ?? null" /></div>
                                        <div class="col-md-3"><div class="ops-sub">Prazo de medição</div>@if ($pay['dueAt'])<x-ops.date :date="$pay['dueAt']" :tone="$pay['dueTone']" :sub="$pay['dueLabel']" />@else<span class="ops-sub">não iniciado</span>@endif</div>
                                        <div class="col-md-3"><div class="ops-sub">Fila de Pagamento</div><x-ops.badge :tone="$pay['done'] ? 'green' : $pay['statusTone']" :label="$pay['done'] ? 'Concluída' : $pay['statusLabel']" /><div class="ops-sub">{{ $pay['owner'] ?: 'Sem responsável' }}</div></div>
                                    </div>
                                @else
                                    <span class="text-muted">Esta Nota não está na fila de Pagamento.</span>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif
            </div>
            <x-slot name="footer"><button type="button" class="btn btn-primary" wire:click="closeDetail">Fechar</button></x-slot>
        </x-ops.modal>
    @endif

    @if ($canDispatch && $receivesRi)
        @livewire('closure.inbox.anticipate', ['area' => $area], key('closure-anticipate-' . $area))
    @endif
</div>
