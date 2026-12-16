@php
    $hasCriteria = $this->hasCriteria();
    $decisions   = \App\Services\ProjectReview\ProjectReviewHistoryQuery::DECISIONS;
    $trendIcon   = ['up' => 'ri-arrow-up-line', 'down' => 'ri-arrow-down-line', 'same' => 'ri-subtract-line'];
    $trendTone   = ['up' => 'red', 'down' => 'green', 'same' => 'muted'];
    $trendText   = ['up' => 'Aumentou frente à rodada anterior', 'down' => 'Diminuiu frente à rodada anterior', 'same' => 'Igual à rodada anterior'];
@endphp

{{-- HISTÓRICO DAS ANÁLISES (Análise de Projeto). Lista de controle: docs/PADRAO_LISTAS_OPERACIONAIS.md §10 — linhas sem cor de situação,
     a decisão vive no selo. Consulta em App\Services\ProjectReview\ProjectReviewHistoryQuery; linha em ProjectReviewHistoryRowPresenter;
     o detalhe abre no componente project-review.history-modal. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero
        class="ops-hero--control"
        eyebrow="Controle · Análise de projeto"
        title="Histórico das análises"
        subtitle="Projetos já decididos: quem analisou, o que decidiu e quanto o custo variou entre a primeira e a última rodada.">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            <span class="ops-mode-pill" title="Aqui se consulta o que já foi decidido; para analisar, use a Lista para analisar."><i class="ri-history-line" aria-hidden="true"></i> Histórico</span>
            <a class="btn btn-light btn-sm btn-dash" href="{{ route('project_review.list') }}"><i class="ri-arrow-left-right-line" aria-hidden="true"></i> Ir para a Lista para analisar</a>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="exportList" wire:loading.attr="disabled" wire:target="exportList">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Análises por última decisão">
        <x-ops.stat tone="teal" label="Análises" :value="number_format($counts['total'], 0, ',', '.')" icon="ri-file-list-3-line"
            :active="$decision === ''" wire:click.prevent="toggleDecision('')" title="Todas as análises do recorte" />
        @foreach ($decisions as $key => $def)
            <x-ops.stat :tone="$def['tone']" :label="$def['label']" :value="number_format($counts[$key], 0, ',', '.')" :icon="$def['icon']"
                :active="$decision === $key" wire:click.prevent="toggleDecision('{{ $key }}')" wire:key="decision-{{ $key }}" :title="'Filtrar pela última decisão: ' . mb_strtolower($def['one'])" />
        @endforeach
    </section>

    <section class="ops-toolbar" aria-label="Filtros do histórico">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar nota, pedido ou material" label="Buscar no histórico">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#prHistoryMassSearch" title="Buscar várias notas, pedidos ou ordens de uma vez" aria-label="Buscar várias notas de uma vez">
                    <i class="ri-list-check-2" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="prHistoryType" label="Tipo de nota" wire:model.live="type" :options="['1' => 'Nota', '2' => 'OV', '' => 'Ambos']" />

            <span class="ops-toolbar-label">Enviado</span>
            <label class="visually-hidden" for="prHistoryFrom">De</label>
            <input id="prHistoryFrom" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="sentFrom" max="{{ $sentTo ?: '' }}" title="Última rodada enviada a partir de">
            <span class="ops-sub">até</span>
            <label class="visually-hidden" for="prHistoryTo">Até</label>
            <input id="prHistoryTo" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="sentTo" min="{{ $sentFrom ?: '' }}" title="Última rodada enviada até">

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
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

    <section class="mp-panel" aria-label="Histórico das análises">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Análises decididas</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'registro' : 'registros' }}@if ($hasCriteria) com os filtros atuais @endif · decididas mais recentemente primeiro</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="10" />

        @if ($rows->isEmpty())
            <div class="mp-panel-body">
                <x-closure.empty-state
                    :title="$hasCriteria ? 'Nenhuma análise para os filtros escolhidos' : 'Nenhuma análise decidida ainda'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais análises.' : 'As análises aprovadas, reprovadas ou finalizadas aparecem aqui.'"
                    icon="ri-history-line" />
                @if ($hasCriteria)
                    <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                @endif
            </div>
        @else
            <div class="ops-table-wrap" wire:loading.delay.class="d-none">
                <table class="table ops-table">
                    <colgroup>
                        <col style="width: 132px">
                        <col style="width: 210px">
                        <col style="width: 120px">
                        <col style="width: 124px">
                        <col style="width: 124px">
                        <col style="width: 124px">
                        <col style="width: 100px">
                        <col style="width: 190px">
                        <col style="width: 112px">
                        <col style="width: 112px">
                        <col style="width: 130px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th class="is-left">Nota</th>
                            <th class="is-left">Desenhista · Empresa</th>
                            <th>Ordens</th>
                            <th title="Custo da última rodada; a seta compara com a rodada anterior">Custo total</th>
                            <th>Custo empresa</th>
                            <th>Custo cliente</th>
                            <th title="Variação do custo total da 1ª para a última rodada">Variação</th>
                            <th class="is-left">Decisão · analista</th>
                            <th>Decidido em</th>
                            <th>Enviado em</th>
                            <th><span class="visually-hidden">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="pr-history-{{ $row['id'] }}">
                                <td>
                                    <x-ops.note :note="$row['note'] ?: '—'">
                                        <x-ops.badge sm :tone="$row['isOv'] ? 'teal' : 'muted'" :label="$row['isOv'] ? 'OV' : 'Nota'" :hint="$row['isOv'] ? 'Ordem de venda' : 'Nota'" />
                                    </x-ops.note>
                                </td>

                                <td class="is-left">
                                    <span class="fw-semibold d-block text-truncate" title="{{ $row['drafter'] }}">{{ $row['drafter'] ?: '—' }}</span>
                                    <span class="ops-sub text-truncate">{{ $row['company'] ?: '—' }}</span>
                                </td>

                                <td><div class="ops-cell-stack is-center">@forelse ($row['orders'] as $order)<span class="ops-note-line"><x-ops.copy :value="$order['number']" label="ordem" /><span class="fw-semibold">{{ $order['number'] }}</span></span>@empty<span class="ops-empty">—</span>@endforelse</div></td>

                                @foreach (['total', 'company', 'client'] as $cost)
                                    <td>
                                        <div class="ops-cell-stack is-center">
                                            @forelse ($row['orders'] as $order)
                                                @php $c = $order['costs'][$cost]; @endphp
                                                <span class="pr-cost">
                                                    <x-ops.money :value="$c['value']" />
                                                    @if ($c['trend'])
                                                        <i class="{{ $trendIcon[$c['trend']] }} pr-trend tone-{{ $trendTone[$c['trend']] }}" title="{{ $trendText[$c['trend']] }}" aria-label="{{ $trendText[$c['trend']] }}"></i>
                                                    @endif
                                                </span>
                                            @empty
                                                <span class="ops-empty">—</span>
                                            @endforelse
                                        </div>
                                    </td>
                                @endforeach

                                <td>
                                    @if ($row['variation']['percent'] === null)
                                        <span class="ops-empty" title="Sem custo na 1ª rodada para comparar">—</span>
                                    @else
                                        <x-ops.badge :tone="$row['variation']['tone']" :icon="$row['variation']['icon']" :hint="$row['variation']['hint']"
                                            :label="number_format(abs($row['variation']['percent']), 2, ',', '.') . '%'" />
                                    @endif
                                </td>

                                <td class="is-left">
                                    <div class="d-flex flex-wrap gap-1">
                                        <x-ops.badge :tone="$row['decision']['tone']" :icon="$row['decision']['icon']" :label="$row['decision']['label']" :hint="'Última decisão (' . $row['round'] . 'ª rodada)'" />
                                        @if ($row['status'])
                                            <x-ops.badge sm :tone="$row['status']['tone']" :label="$row['status']['label']" hint="Situação atual da produção" />
                                        @endif
                                    </div>
                                    <span class="ops-sub text-truncate" title="{{ $row['analyst'] }}">{{ $row['analyst'] ?: '—' }}</span>
                                </td>

                                <td><x-ops.date :date="$row['decidedAt']" :since="true" hint="Quando a última rodada foi decidida" /></td>
                                <td><x-ops.date :date="$row['sentAt']" time hint="Envio da última rodada para análise" /></td>

                                <td>
                                    <div class="d-flex align-items-center gap-1 justify-content-center">
                                        <button type="button" class="btn btn-primary btn-sm ops-action" wire:click.prevent="$dispatchTo('project-review.history-modal', 'openHistory', [{{ $row['id'] }}])">
                                            <i class="ri-file-search-line" aria-hidden="true"></i> Abrir
                                        </button>
                                        <div class="dropdown ops-row-actions">
                                            <button class="btn btn-outline-secondary btn-sm ops-row-menu dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações da nota {{ $row['note'] }}"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                <li><a class="dropdown-item text-danger" href="#" wire:click.prevent="askReopen({{ $row['id'] }})"><i class="ri-arrow-go-back-line align-middle" aria-hidden="true"></i> Retornar para análise</a></li>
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

        <x-ops.pager :paginator="$lists" :per-page="$perPage" :sizes="\App\Http\Livewire\ProjectReview\History::PER_PAGE" />
    </section>

    @if ($reopen)
        <x-ops.modal close="cancelReopen" eyebrow="Retornar para análise" :title="'Nota ' . ($reopen->Note->note ?? $reopen->id)">
            <p class="ops-modal-note mb-0">A nota volta como <strong>pendente</strong> para a Lista para analisar, desfazendo a decisão atual da última rodada. O desenhista é avisado.</p>
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="cancelReopen">Fechar</button>
                <button type="button" class="btn btn-danger btn-dash" wire:click="confirmReopen" wire:loading.attr="disabled" wire:target="confirmReopen">
                    <i class="ri-arrow-go-back-line" aria-hidden="true"></i> Retornar para análise
                </button>
            </x-slot>
        </x-ops.modal>
    @endif

    <div wire:ignore.self class="modal fade ops-modal" id="prHistoryMassSearch" tabindex="-1" aria-labelledby="prHistoryMassSearchLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Histórico das análises</span>
                        <h5 class="modal-title" id="prHistoryMassSearchLabel">Buscar em massa</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="prHistoryMassText">Notas, pedidos ou ordens</label>
                    <textarea class="form-control" id="prHistoryMassText" rows="8" wire:model="massText" placeholder="Cole um código por linha ou separe por espaço, vírgula ou ponto e vírgula."></textarea>
                    <p class="ops-modal-note mt-2 mb-0">A busca compara o código inteiro (nota, pedido ou ordem da análise).</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary btn-dash" wire:click="applyMassSearch"><i class="ri-search-line" aria-hidden="true"></i> Aplicar busca</button>
                </div>
            </div>
        </div>
    </div>

    @livewire('project-review.history-modal', key('project-review-history-modal'))
</div>
