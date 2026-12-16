@php
    $hasCriteria = $this->hasCriteria();
    $isHistory   = $mode === 'history';
    $orderSum    = fn (string $key) => $rows->sum(fn ($row) => array_sum(array_column($row['orders'], $key)));
@endphp

{{-- LISTA PARA ANALISAR (Análise de Projeto). Lista operacional: docs/PADRAO_LISTAS_OPERACIONAIS.md.
     Consulta em App\Services\ProjectReview\ProjectReviewQueueQuery; linha pronta em ProjectReviewQueueRowPresenter;
     a análise abre no componente project-review.review-modal. --}}
<div class="closure-dash my-panel ops-list" x-data="opsSelection()">

    <x-ops.hero
        eyebrow="Análise de projeto"
        :title="$isHistory ? 'Histórico da análise' : 'Lista para analisar'"
        subtitle="Projetos enviados pelos desenhistas para análise. OVs e prazos mais curtos primeiro; abra a linha para aprovar, reprovar ou finalizar.">
        <div class="d-flex flex-wrap gap-2 justify-content-end">
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="exportList" wire:loading.attr="disabled" wire:target="exportList">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </x-ops.hero>

    <section class="ops-toolbar" aria-label="Filtros da lista">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar nota, pedido ou material" label="Buscar nota, pedido ou material">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#prQueueMassSearch" title="Buscar várias notas, pedidos ou ordens de uma vez" aria-label="Buscar várias notas de uma vez">
                    <i class="ri-list-check-2" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="prQueueType" label="Tipo de nota" wire:model.live="type" :options="['1' => 'Nota', '2' => 'OV', '' => 'Ambos']" />
            <x-ops.segmented name="prQueueKind" label="Análise" wire:model.live="kind" :options="['inicial' => 'Inicial', 'retorno' => 'Retorno', '' => 'Todas']" />

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar tudo</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label" title="Ordens da última rodada em que o cliente ou a empresa paga 51% ou mais do custo total">Custo 51%+</span>
            <x-ops.segmented name="prQueueCostShare" label="Quem paga 51% ou mais" wire:model.live="costShare" :options="\App\Http\Livewire\ProjectReview\Queue::COST_SHARE_OPTIONS" />

            <span class="ops-toolbar-label">Valor da ordem</span>
            <label class="visually-hidden" for="prQueueCostMetric">Custo</label>
            <select id="prQueueCostMetric" class="form-select form-select-sm w-auto" wire:model.live="costMetric">
                <option value="">Custo…</option>
                <option value="total_cost">Total</option>
                <option value="company_cost">Empresa</option>
                <option value="client_cost">Cliente</option>
            </select>
            <label class="visually-hidden" for="prQueueCostOperator">Comparação</label>
            <select id="prQueueCostOperator" class="form-select form-select-sm w-auto" wire:model.live="costOperator" @disabled($costMetric === '')>
                <option value=">">maior que</option>
                <option value="<">menor que</option>
            </select>
            <label class="visually-hidden" for="prQueueCostValue">Valor em reais</label>
            <input id="prQueueCostValue" type="number" step="0.01" min="0" class="form-control form-control-sm w-auto" wire:model.live.debounce.500ms="costValue" placeholder="R$" @disabled($costMetric === '')>

            <span class="ops-toolbar-label">Enviado</span>
            <label class="visually-hidden" for="prQueueSentFrom">De</label>
            <input id="prQueueSentFrom" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="sentFrom" max="{{ $sentTo ?: '' }}" title="Enviado a partir de">
            <span class="ops-sub">até</span>
            <label class="visually-hidden" for="prQueueSentTo">Até</label>
            <input id="prQueueSentTo" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="sentTo" min="{{ $sentFrom ?: '' }}" title="Enviado até">
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>

        @if ($this->hasListFilters() || $multiSearch)
            <div class="ops-toolbar-row">
                @if ($multiSearch)
                    <div class="ops-chips" aria-label="Busca em massa">
                        <span class="ops-chip">
                            <span title="{{ implode(', ', $multiSearch) }}"><strong>Busca em massa:</strong> {{ count($multiSearch) }} {{ count($multiSearch) === 1 ? 'código' : 'códigos' }}</span>
                            <button type="button" class="btn-close" aria-label="Remover busca em massa" wire:click="clearMultiSearch"></button>
                        </span>
                    </div>
                @endif
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Lista para analisar">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">{{ $isHistory ? 'Análises decididas' : 'Fila da análise de projeto' }}</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'registro' : 'registros' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="10" />

        @if ($rows->isEmpty())
            <div class="mp-panel-body">
                <x-closure.empty-state
                    :title="$hasCriteria ? 'Nenhum resultado para os filtros escolhidos' : 'Nenhum projeto aguardando análise'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais projetos.' : 'Quando um desenhista enviar um projeto para análise, ele aparece aqui.'"
                    icon="ri-inbox-line" />
                @if ($hasCriteria)
                    <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                @endif
            </div>
        @else
            <div class="ops-table-wrap" wire:loading.delay.class="d-none">
                <table class="table ops-table">
                    <colgroup>
                        <col style="width: 38px">
                        <col style="width: 132px">
                        <col style="width: 220px">
                        <col style="width: 96px">
                        <col style="width: 120px">
                        <col style="width: 116px">
                        <col style="width: 116px">
                        <col style="width: 116px">
                        <col style="width: 112px">
                        @if ($isHistory)
                            <col style="width: 150px">
                        @endif
                        <col style="width: 120px">
                        <col style="width: 112px">
                        <col style="width: 112px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th><input class="form-check-input" type="checkbox" :checked="pageChecked()" @change="togglePage($event.target.checked)" aria-label="Selecionar todas as linhas da página"></th>
                            <th class="is-left">Nota</th>
                            <th class="is-left">Desenhista · Empresa</th>
                            <th title="Inicial: 1ª rodada. Retorno: já foi reprovada antes e voltou para análise.">Análise</th>
                            <th>Ordens</th>
                            <th>Custo total</th>
                            <th>Custo empresa</th>
                            <th>Custo cliente</th>
                            <th title="Status atual da nota no SAP e, embaixo, o status quando o projeto foi enviado">Status da nota</th>
                            @if ($isHistory)
                                <th>Situação</th>
                            @endif
                            <th>Prazo real</th>
                            <th>Enviado em</th>
                            <th><span class="visually-hidden">Ação</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="pr-queue-{{ $row['id'] }}" @class(['ops-row-assigned' => $row['hasDraft']])>
                                <td>
                                    <input class="form-check-input" type="checkbox" data-ops-row value="{{ $row['id'] }}" wire:model="selected" aria-label="Selecionar {{ $row['note'] }}" @change="recount()">
                                </td>

                                <td>
                                    <x-ops.note :note="$row['note'] ?: '—'">
                                        <span class="d-inline-flex gap-1">
                                            <x-ops.badge sm :tone="$row['isOv'] ? 'teal' : 'muted'" :label="$row['isOv'] ? 'OV' : 'Nota'" :hint="$row['isOv'] ? 'Ordem de venda' : 'Nota'" />
                                            @if ($row['hasDraft'])
                                                <x-ops.badge sm tone="blue" icon="ri-draft-line" label="Rascunho" hint="Você tem um rascunho salvo desta análise" />
                                            @endif
                                        </span>
                                    </x-ops.note>
                                </td>

                                <td class="is-left">
                                    <span class="fw-semibold d-block text-truncate" title="{{ $row['drafter'] }}">{{ $row['drafter'] ?: '—' }}</span>
                                    <span class="ops-sub text-truncate">{{ $row['company'] ?: '—' }}</span>
                                </td>

                                <td>
                                    <div class="ops-cell-stack is-center">
                                        @if ($row['isReturn'])
                                            <x-ops.badge tone="amber" label="Retorno" hint="Já foi reprovada antes e voltou para análise" />
                                        @else
                                            <x-ops.badge tone="muted" label="Inicial" hint="Primeira análise deste projeto" />
                                        @endif
                                        <span class="ops-sub">{{ $row['round'] }}ª rodada</span>
                                    </div>
                                </td>

                                <td><div class="ops-cell-stack is-center">@forelse ($row['orders'] as $order)<span class="ops-note-line"><x-ops.copy :value="$order['number']" label="ordem" /><span class="fw-semibold">{{ $order['number'] }}</span></span>@empty<span class="ops-empty">—</span>@endforelse</div></td>
                                @foreach (['total', 'company', 'client'] as $cost)
                                    <td><div class="ops-cell-stack is-center">@forelse ($row['orders'] as $order)<x-ops.money :value="$order[$cost]" />@empty<span class="ops-empty">—</span>@endforelse</div></td>
                                @endforeach

                                <td>
                                    <div class="ops-cell-stack is-center">
                                        @if ($row['statusNow'])
                                            <x-ops.badge mono tone="blue" :label="$row['statusNow']" hint="Status atual da nota no SAP" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                        <span class="ops-sub" title="Status da nota quando o projeto foi enviado para análise">enviado: {{ $row['statusSent'] ?? '—' }}</span>
                                    </div>
                                </td>

                                @if ($isHistory)
                                    <td><x-ops.badge :tone="$row['status']['tone']" :label="$row['status']['label']" hint="Situação da produção" /></td>
                                @endif

                                <td><x-ops.prazo :left="$row['daysLeft']" source="days_left" /></td>
                                <td><x-ops.date :date="$row['sentAt']" :since="true" hint="Envio da rodada mais recente para análise" /></td>

                                <td>
                                    <button type="button" class="btn btn-primary btn-sm ops-action"
                                        wire:click.prevent="$dispatchTo('project-review.review-modal', 'openProjectReview', [{{ $row['id'] }}])">
                                        <i class="ri-file-search-line" aria-hidden="true"></i> {{ $isHistory ? 'Abrir' : 'Analisar' }}
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="5" class="is-right">Total da página</td>
                            <td><x-ops.money :value="$orderSum('total')" /></td>
                            <td><x-ops.money :value="$orderSum('company')" /></td>
                            <td><x-ops.money :value="$orderSum('client')" /></td>
                            <td colspan="{{ $isHistory ? 5 : 4 }}"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif

        <x-ops.pager :paginator="$lists" :per-page="$perPage" :sizes="\App\Http\Livewire\ProjectReview\Queue::PER_PAGE" />
    </section>

    <div wire:ignore>
        <x-ops.selection-bar>
            @unless ($isHistory)
                <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="askBulk('approve')"><i class="ri-checkbox-circle-line" aria-hidden="true"></i> Aprovar selecionadas</button>
                <button type="button" class="btn btn-outline-light btn-sm btn-dash" wire:click.prevent="askBulk('finalize')"><i class="ri-flag-line" aria-hidden="true"></i> Finalizar selecionadas</button>
            @endunless
            <button type="button" class="btn btn-outline-light btn-sm btn-dash" wire:click.prevent="exportList(true)"><i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar selecionadas</button>
        </x-ops.selection-bar>
    </div>

    @if ($bulkAction)
        <x-ops.modal close="cancelBulk" eyebrow="Ação em lote"
            :title="($bulkAction === 'approve' ? 'Aprovar ' : 'Finalizar ') . count($selected) . (count($selected) === 1 ? ' análise' : ' análises')">
            @if ($bulkAction === 'approve')
                <p class="ops-modal-note mb-0">As análises selecionadas serão <strong>aprovadas sem ressalvas</strong> e as produções seguirão como concluídas. As que não estiverem mais pendentes são ignoradas.</p>
            @else
                <p class="ops-modal-note mb-0">As análises selecionadas serão <strong>concluídas sem aprovação nem reprovação</strong>, e as produções seguirão como finalizadas, sem liberação no SAP. As que não estiverem mais pendentes são ignoradas.</p>
            @endif
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="cancelBulk">Fechar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="confirmBulk" wire:loading.attr="disabled" wire:target="confirmBulk">
                    @if ($bulkAction === 'approve')
                        <i class="ri-checkbox-circle-line" aria-hidden="true"></i> Aprovar
                    @else
                        <i class="ri-flag-line" aria-hidden="true"></i> Finalizar
                    @endif
                </button>
            </x-slot>
        </x-ops.modal>
    @endif

    <div wire:ignore.self class="modal fade ops-modal" id="prQueueMassSearch" tabindex="-1" aria-labelledby="prQueueMassSearchLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Análise de projeto</span>
                        <h5 class="modal-title" id="prQueueMassSearchLabel">Buscar em massa</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="prQueueMassText">Notas, pedidos ou ordens</label>
                    <textarea class="form-control" id="prQueueMassText" rows="8" wire:model="massText" placeholder="Cole um código por linha ou separe por espaço, vírgula ou ponto e vírgula."></textarea>
                    <p class="ops-modal-note mt-2 mb-0">A busca compara o código inteiro (nota, pedido ou ordem da análise).</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary btn-dash" wire:click="applyMassSearch"><i class="ri-search-line" aria-hidden="true"></i> Aplicar busca</button>
                </div>
            </div>
        </div>
    </div>

    @livewire('project-review.review-modal', key('project-review-modal'))
</div>
