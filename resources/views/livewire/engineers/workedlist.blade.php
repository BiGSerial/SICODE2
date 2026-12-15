@php
    $period = $range['from'] || $range['to']
        ? ($range['from']?->format('d/m/Y') ?? 'início') . ' a ' . ($range['to']?->format('d/m/Y') ?? 'hoje')
        : 'todo o histórico';
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
@endphp

{{-- LISTA DE INFORMES FINAIS (lista de controle, Engenharia e Responsável). Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md §10.
     Perfil e permissões: Engineers\Workedlist::capabilities(); consulta única (tela, cartões e Excel): App\Services\Engineers\WorkedListQuery. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero class="ops-hero--control" :eyebrow="$texts['eyebrow']" title="Lista de informes" :subtitle="$texts['subtitle']">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            @if ($can['export'])
                <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="exportToExcel" wire:loading.attr="disabled" wire:target="exportToExcel" title="Excel com todos os informes dos filtros atuais">
                    <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
                </button>
            @endif
        </div>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Resumo da ADS no recorte">
        <x-ops.stat tone="green" label="Com ADS" :value="$fmt($summary['with_ads'])" icon="ri-checkbox-circle-line" :active="$ads === 'com'"
            wire:click.prevent="quickAds('com')" title="Filtrar informes com ADS entregue (inclui tácita e registro antigo)" />
        <x-ops.stat tone="amber" label="Sem ADS" :value="$fmt($summary['without_ads'])" icon="ri-time-line" :active="$ads === 'sem'"
            wire:click.prevent="quickAds('sem')" title="Filtrar informes ainda sem ADS" />
        <x-ops.stat tone="red" label="ADS em atraso" :value="$fmt($summary['overdue'])" icon="ri-alarm-warning-line" :active="$ads === 'atrasada'"
            wire:click.prevent="quickAds('atrasada')" title="Filtrar informes sem ADS com o prazo da ADS vencido" />
        <x-ops.stat tone="teal" label="ADS tácita" :value="$fmt($summary['tacit'])" icon="ri-file-shield-2-line" :active="$ads === 'tacita'"
            wire:click.prevent="quickAds('tacita')" title="Filtrar informes com ADS tácita" />
        <x-ops.stat tone="blue" label="Alteração no projeto" :value="$fmt($summary['changes'])" icon="ri-edit-box-line" :active="$this->filterValues('changes') === ['sim']"
            wire:click.prevent="quickChanges" title="Filtrar informes que mudaram o projeto" />
    </section>

    <section class="ops-toolbar" aria-label="Filtros dos informes">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Nota, ordem ou empreiteira…" label="Buscar informe">
                <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#informListMultiSearch" title="Buscar várias notas ou ordens de uma vez" aria-label="Buscar várias notas ou ordens">
                    <i class="ri-file-copy-line" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            @if ($can['situation'])
                <x-ops.segmented name="informListSituation" label="Situação do informe" wire:model.live="situacao" :options="\App\Services\Engineers\WorkedListQuery::SITUATIONS" />
            @endif

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Informado em</span>
            <div class="mp-presets" role="group" aria-label="Períodos rápidos">
                @foreach (\App\Services\Engineers\WorkedListQuery::PRESETS as $key => $label)
                    <button type="button" @class(['mp-preset', 'is-active' => $preset === $key]) wire:click="setPreset('{{ $key }}')" aria-pressed="{{ $preset === $key ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
            <label class="ops-toolbar-label" for="informListFrom">De</label>
            <input type="date" id="informListFrom" class="form-control form-control-sm w-auto" wire:model.lazy="dt_in">
            <label class="ops-toolbar-label" for="informListTo">Até</label>
            <input type="date" id="informListTo" class="form-control form-control-sm w-auto" wire:model.lazy="dt_out" min="{{ $dt_in }}">
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>

        @if ($this->hasListFilters() || $multiSearch)
            <div class="ops-toolbar-row">
                @if ($multiSearch)
                    <span class="ops-chip">
                        <span><strong>Busca em lote:</strong> {{ count($multiSearch) }} {{ count($multiSearch) === 1 ? 'item' : 'itens' }}</span>
                        <button type="button" class="btn-close" aria-label="Remover a busca em lote" wire:click="clearMultiSearch"></button>
                    </span>
                @endif
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Informes">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Informes finais</h2>
                <div class="mp-panel-sub">
                    {{ $fmt($lists->total()) }} {{ $lists->total() === 1 ? 'informe' : 'informes' }} · {{ \App\Services\Engineers\WorkedListQuery::SITUATIONS[$situacao] ?? 'Informados' }} · {{ $period }}.
                    Ordem: informado mais recentemente primeiro.
                </div>
            </div>
            <div class="mp-panel-sub" wire:loading.delay>Atualizando…</div>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="11" />

        <div wire:loading.delay.class="d-none">
            @if ($lists->isEmpty())
                <x-closure.empty-state icon="ri-file-list-3-line"
                    :title="$hasCriteria ? 'Nenhum informe com esses filtros' : 'Nenhum informe encontrado'"
                    :text="$hasCriteria ? 'Amplie o período, troque a situação ou limpe os filtros para ver mais informes.' : 'Quando uma empreiteira informar uma obra concluída, ela aparece aqui.'" />
                @if ($hasCriteria)
                    <div class="text-center pb-3">
                        <button type="button" class="btn btn-outline-secondary btn-sm btn-dash" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
                    </div>
                @endif
            @else
                <div class="ops-table-wrap">
                    <table class="table mp-table ops-table align-middle mb-0">
                        <colgroup>
                            <col style="width: 150px">
                            <col style="width: 120px">
                            <col style="width: 80px">
                            <col style="width: 120px">
                            <col style="width: 130px">
                            <col style="width: 190px">
                            <col style="width: 110px">
                            <col style="width: 110px">
                            <col style="width: 130px">
                            <col style="width: 130px">
                            <col style="width: 60px">
                            <col style="width: 130px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Situação</th>
                                <th>Nota/OV · rubrica</th>
                                <th>Tipo</th>
                                <th>Ordens</th>
                                <th>Local</th>
                                <th class="is-left">Empreiteira / Responsável</th>
                                <th>Informado em</th>
                                <th>Executado em</th>
                                <th>ADS</th>
                                <th>Detalhes</th>
                                <th>Arquivos</th>
                                <th><span class="visually-hidden">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lists as $report)
                                @php $adsInfo = $service->adsOf($report); @endphp
                                <tr wire:key="informe-{{ $report->id }}">
                                    <td>
                                        @if ($report->rejected)
                                            <x-ops.badge tone="red" icon="ri-arrow-go-back-line" label="Rejeitado" hint="Informe devolvido para correção" />
                                        @elseif ($report->current_status_label)
                                            <x-ops.badge :tone="$this->statusTone($report->current_status_class)" :label="$report->current_status_label" hint="Onde o informe está agora no fluxo" />
                                        @else
                                            <x-ops.badge tone="green" icon="ri-checkbox-circle-line" label="Informado" hint="Informe enviado" />
                                        @endif
                                    </td>
                                    <td><x-ops.note :note="$report->Note?->note ?? '—'" :sub="$report->Note?->rubrica ?: null" /></td>
                                    <td><x-ops.informe-tag :id="$report->id" :scopes="$report->finalScopeTags()" compact /></td>
                                    <td>
                                        @forelse ($report->Orders as $order)
                                            <div>{{ $order->ordem }}</div>
                                        @empty
                                            <span class="ops-empty">—</span>
                                        @endforelse
                                    </td>
                                    <td>
                                        @if ($report->Note?->lexp)
                                            {{ $report->Note->lexp }}
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td class="is-left">
                                        <div class="ops-person-name">{{ $report->Company?->name ?? 'Empreiteira não informada' }}</div>
                                        <div class="ops-person-sub">{{ $report->responsible ?: 'Responsável desconhecido' }}@if ($report->team) · {{ $report->team }} @endif</div>
                                    </td>
                                    <td><x-ops.date :date="$report->informed_at ?? $report->created_at" :time="true" hint="Quando o informe foi enviado" /></td>
                                    <td><x-ops.date :date="$report->date" hint="Data de execução da obra informada pela empreiteira" /></td>
                                    <td>
                                        <div class="ops-cell-stack is-center">
                                            <x-ops.badge :tone="$adsInfo['tone']" :label="$adsInfo['label']" hint="Situação da ADS do informe" />
                                            @if ($adsInfo['at'])
                                                <span class="ops-sub">em {{ $adsInfo['at']->format('d/m/Y') }}</span>
                                            @elseif ($adsInfo['due'])
                                                <span class="ops-sub">prazo {{ $adsInfo['due']->format('d/m/Y') }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1 justify-content-center">
                                            @if ($report->changes)
                                                <x-ops.badge sm tone="amber" label="Alteração" hint="O informe mudou o projeto" />
                                            @endif
                                            @if ($report->equipment_count)
                                                <x-ops.badge sm tone="muted" :label="$report->equipment_count . ' equip.'" hint="Equipamentos informados" />
                                            @endif
                                            @if ($report->returnwork_count)
                                                <x-ops.badge sm tone="red" :label="$report->returnwork_count . ' rej.'" hint="Vezes que o informe foi rejeitado" />
                                            @endif
                                            @if (!$report->changes && !$report->equipment_count && !$report->returnwork_count)
                                                <span class="ops-empty">—</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        @if ($report->Note?->Files?->isNotEmpty())
                                            <x-files.select-download-list :files="$report->Note->Files" :tacit-file-ids="$tacitFiles" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @if ($can['dossier'])
                                            <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click.prevent="$dispatchTo('engineers.inform-detail', 'open_inform', ['final', {{ $report->id }}])"><i class="ri-eye-line" aria-hidden="true"></i> Ver informe</button>
                                        @else
                                            <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click.prevent="$dispatchTo('partner.show.show-work-form', 'show_form', [{{ $report->id }}])"><i class="ri-eye-line" aria-hidden="true"></i> Ver informe</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-ops.pager :paginator="$lists" :per-page="$perPage" :sizes="\App\Http\Livewire\Engineers\Workedlist::PER_PAGE" />
            @endif
        </div>
    </section>

    @if ($can['dossier'])
        @livewire('engineers.inform-detail', key('inform-detail'))
    @else
        @livewire('partner.show.show-work-form', key('FormModdalShow'))
    @endif

    <div class="modal fade ops-modal" id="informListMultiSearch" tabindex="-1" aria-labelledby="informListMultiSearchTitle" aria-hidden="true" wire:ignore.self>
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Busca em massa</span>
                        <h5 class="modal-title" id="informListMultiSearchTitle">Buscar várias notas ou ordens</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <p class="ops-modal-note">Cole uma nota ou ordem por linha, ou separe por vírgula, ponto e vírgula ou espaço. A busca em lote usa o número inteiro.</p>
                    <label for="informListMultiSearchText" class="form-label text-uppercase">Notas ou ordens</label>
                    <textarea id="informListMultiSearchText" class="form-control" rows="8" wire:model="advanceSearch"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary btn-dash" wire:click.prevent="applyMultiSearch" data-bs-dismiss="modal"><i class="ri-search-line" aria-hidden="true"></i> Buscar</button>
                </div>
            </div>
        </div>
    </div>
</div>
