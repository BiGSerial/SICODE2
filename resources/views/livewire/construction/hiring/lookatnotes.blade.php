@php
    $hasCriteria = $this->hasCriteria();
    $rows        = collect($lists->items());
@endphp

{{-- CONSULTA DE NOTAS/OV DA CONTRATAÇÃO (só consulta, sem ação de fluxo). Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md, variante de
     controle (§10): sem cor de linha; a situação vive no selo. Consulta em App\Services\Hiring\HiringLookupQuery, linha pronta em
     App\Services\Hiring\HiringLookupRowPresenter. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero
        class="ops-hero--control"
        :eyebrow="'Consulta · ' . ($service?->service ?: 'Contratação de obras')"
        title="Situação de contratação das obras"
        subtitle="Obras com a operação 0010 aberta: em que pé está cada uma na Contratação e de quem é a vez."
        :updated-at="null">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            <span class="ops-mode-pill" title="Aqui só se consulta; as ações ficam nas listas da Contratação."><i class="ri-search-eye-line" aria-hidden="true"></i> Consulta</span>
            @if ($service)
                <a class="btn btn-light btn-sm btn-dash" href="{{ route('construction.main', ['service' => $service->uuid]) }}"><i class="ri-arrow-left-right-line" aria-hidden="true"></i> Ir para a Lista de {{ $service->service }}</a>
            @endif
        </div>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Obras por situação na Contratação" data-tour="cons.situacao">
        <x-ops.stat tone="teal" label="Obras" :value="number_format($counts['total'], 0, ',', '.')" icon="ri-building-2-line"
            :active="$situation === ''" wire:click.prevent="toggleSituation('')" title="Todas as obras do recorte" />
        @foreach ($situations as $key => $def)
            <x-ops.stat :tone="$def['tone']" :label="$def['label']" :value="number_format($counts[$key], 0, ',', '.')" :icon="$def['icon']"
                :active="$situation === $key" wire:click.prevent="toggleSituation('{{ $key }}')" wire:key="situation-{{ $key }}" :title="$def['hint']" />
        @endforeach
    </section>

    <section class="ops-toolbar" aria-label="Filtros da consulta">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar nota, OV ou ordem…" label="Buscar nota, OV ou ordem">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#hiringLookupMulti" title="Buscar várias notas ou ordens de uma vez" aria-label="Buscar várias notas ou ordens de uma vez">
                    <i class="ri-list-check-2" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="hiringLookupType" label="Tipo de nota" wire:model.live="typeNote" :options="['1' => 'Nota', '2' => 'OV', '' => 'Ambos']" />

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

    <section class="mp-panel" aria-label="Obras em situação de contratação">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Obras em situação de contratação</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'obra' : 'obras' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="12" />

        @if ($rows->isEmpty())
            <div class="mp-panel-body">
                <x-closure.empty-state
                    :title="$hasCriteria ? 'Nenhuma obra para os filtros escolhidos' : 'Nenhuma obra em situação de contratação'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais obras.' : 'Quando uma nota ou OV tiver a operação 0010 aberta para contratar, ela aparece aqui.'"
                    icon="ri-search-eye-line" />
                @if ($hasCriteria)
                    <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                @endif
            </div>
        @else
            <div class="ops-table-wrap" wire:loading.delay.class="d-none">
                <table class="table ops-table">
                    <colgroup>
                        @foreach ([134, 88, 98, 96, 108, 86, 96, 94, 174, 172, 104, 120] as $w)
                            <col style="width: {{ $w }}px">
                        @endforeach
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Nota/OV</th>
                            <th class="is-left">Rubrica</th>
                            <th class="is-left">Município</th>
                            <th>Empreiteira</th>
                            <th>Data do status</th>
                            <th>Análise em</th>
                            <th title="Início do primeiro e fim do último retorno interno pedido pela análise">RI da análise</th>
                            <th>Aprovado em</th>
                            <th>Situação</th>
                            <th data-tour="cons.localizacao">Localização</th>
                            <th>Aguardando</th>
                            <th>Histórico</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="lookup-{{ $row['id'] }}">
                                <td>
                                    <x-ops.note :note="$row['note']" :sub="$row['ordersLabel']" />
                                </td>
                                <td class="is-left"><span class="d-block text-truncate" title="{{ $row['rubrica'] }}">{!! $row['rubrica'] ? e($row['rubrica']) : '<span class="ops-empty">—</span>' !!}</span></td>
                                <td class="is-left"><span class="d-block text-truncate" title="{{ $row['city'] }}">{!! $row['city'] ? e($row['city']) : '<span class="ops-empty">—</span>' !!}</span></td>
                                <td>
                                    @if ($row['contractors'])
                                        <span class="d-block text-truncate" title="Centro de trabalho da operação 0010: {{ implode(', ', $row['contractors']) }}">{{ implode(', ', $row['contractors']) }}</span>
                                    @else
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>
                                <td><x-ops.date :date="$row['dtStatus']" :since="true" :hint="$row['nstats'] ? 'Status ' . $row['nstats'] . ' desde esta data' : 'Data do status atual da nota'" /></td>
                                <td><x-ops.date :date="$row['analysisAt']" hint="Envio para a análise" /></td>
                                <td>
                                    <x-ops.date :date="$row['riStart']" :hint="$row['riCount'] ? 'Início do 1º retorno interno da análise (' . $row['riCount'] . ' no total)' : 'Sem retorno interno na análise'" />
                                    @if ($row['riStart'])
                                        <span class="ops-sub" title="Conclusão do último retorno interno da análise">{{ $row['riEnd'] ? 'até ' . $row['riEnd']->format('d/m/Y') : 'em aberto' }}</span>
                                    @endif
                                </td>
                                <td><x-ops.date :date="$row['approvedAt']" hint="Aprovação da análise" /></td>
                                <td>
                                    @php
                                        $detail = $row['situation']['detail'];
                                        $detailText = $detail ? trim(($detail['company'] ?: '—') . ($detail['date'] ? ' · ' . $detail['date']->format('d/m/Y') : '')) : null;
                                    @endphp
                                    <x-ops.badge :tone="$row['situation']['tone']" :label="$row['situation']['label']" :icon="$row['situation']['icon']"
                                        :hint="collect([$detailText, $row['situation']['hint']])->filter()->implode(' · ')" />
                                </td>
                                <td>
                                    @if ($row['location'])
                                        <x-ops.badge :tone="$row['location']['tone']" :label="$row['location']['place']" :icon="$row['location']['icon']"
                                            :hint="collect([$row['location']['detail'], $row['location']['hint']])->filter()->unique()->implode(' · ')" />
                                    @else
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>
                                <td><x-ops.badge :tone="$row['waiting']['tone']" :label="$row['waiting']['label']" :hint="$row['waiting']['hint']" /></td>
                                <td>
                                    <button type="button" class="btn btn-outline-primary btn-sm btn-dash text-nowrap" wire:click="openTimeline({{ $row['id'] }})" aria-label="Ver a linha do tempo da obra {{ $row['note'] }}" @if ($loop->first) data-tour="cons.historico" @endif>
                                        <i class="ri-history-line" aria-hidden="true"></i> Histórico
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <x-ops.pager :paginator="$lists" :per-page="$perPage" :sizes="[25, 50, 100, 200]" />
    </section>

    {{-- MODAIS --}}
    @if ($timeline)
        <x-ops.modal tour="obra-linha-do-tempo" :title="'Linha do tempo · ' . $timeline['note']->note" eyebrow="Contratação" close="closeTimeline" size="modal-lg modal-dialog-scrollable">
            <div data-tour="linha.etapas">
                @if ($timeline['steps'])
                    <ol class="ops-tl">
                        @foreach ($timeline['steps'] as $step)
                            <li class="ops-tl-item">
                                <span class="ops-tl-rail"><span class="ops-tl-node tone-{{ $step['tone'] }}"><i class="{{ $step['icon'] }}" aria-hidden="true"></i></span></span>
                                <div class="ops-tl-body">
                                    <div class="ops-tl-head"><strong>{{ $step['title'] }}</strong><time datetime="{{ $step['at']->toIso8601String() }}">{{ $step['at']->format('d/m/Y H:i') }}</time></div>
                                    @if ($step['who'])<div class="ops-sub">{{ $step['who'] }}</div>@endif
                                    @if ($step['text'])<div class="ops-tl-text">{{ $step['text'] }}</div>@endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <x-closure.empty-state title="Nenhuma etapa registrada" text="A obra ainda não passou pela validação, por retorno interno nem pela viabilidade." icon="ri-history-line" />
                @endif
            </div>
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeTimeline">Fechar</button>
            </x-slot>
        </x-ops.modal>
    @endif

    <div wire:ignore.self class="modal fade ops-modal" id="hiringLookupMulti" tabindex="-1" aria-labelledby="hiringLookupMultiLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <h1 class="modal-title" id="hiringLookupMultiLabel">
                        <span class="modal-eyebrow">Busca</span>
                        Buscar em massa
                    </h1>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="hiringLookupAdvancedSearch">Notas, OVs ou ordens</label>
                    <textarea class="form-control" id="hiringLookupAdvancedSearch" rows="8" wire:model="advancedSearch" wire:keydown.ctrl.enter="buscarMulti"
                        placeholder="Cole uma nota ou ordem por linha, ou separe por espaço, vírgula ou ponto e vírgula."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" wire:click="buscarMulti"><i class="ri-search-line" aria-hidden="true"></i> Aplicar busca</button>
                </div>
            </div>
        </div>
    </div>
</div>
