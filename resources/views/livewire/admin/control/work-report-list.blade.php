@php
    use App\Http\Livewire\Admin\Control\WorkReportList;
    use App\Services\WorkReports\WorkReportDataQuality;

    $hasCriteria = $this->hasCriteria();
    $issuesTotal = array_sum($checkCounts);
@endphp

{{-- CONTROLE DE DADOS → INFORME DE OBRA. Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md, variante de controle (§10): sem cor de situação
     na linha; aprovação e conferência são cartões-filtro. Regras de conferência em App\Services\WorkReports\WorkReportDataQuality;
     linha pronta em WorkReportControlRowPresenter. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero
        class="ops-hero--control"
        eyebrow="Controle de dados · Informe de obra"
        title="Informes de obra"
        subtitle="Confira e corrija os informes finais: aprovação, ordens, escopo, produções, ADS e arquivos. Os cartões mostram o que precisa de atenção.">
        <span class="ops-mode-pill" title="Correção administrativa: as alterações valem direto no informe."><i class="ri-shield-check-line" aria-hidden="true"></i> Controle de dados</span>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Aprovação dos informes">
        <x-ops.stat tone="teal" label="Informes" :value="number_format($approvalCounts['total'], 0, ',', '.')" icon="ri-file-list-3-line"
            :active="$approval === ''" wire:click.prevent="toggleApproval('')" title="Todos os informes do recorte" />
        @foreach (WorkReportList::APPROVALS as $key => $def)
            <x-ops.stat :tone="$def['tone']" :label="$def['label']" :value="number_format($approvalCounts[$key], 0, ',', '.')" :icon="$def['icon']"
                :active="$approval === $key" wire:click.prevent="toggleApproval('{{ $key }}')" wire:key="approval-{{ $key }}" :title="'Filtrar: ' . mb_strtolower($def['label'])" />
        @endforeach
    </section>

    <section class="ops-stats is-checks" aria-label="Conferência de dados">
        <span class="ops-toolbar-label" title="Inconsistências nos informes ativos do recorte">
            <i class="ri-stethoscope-line" aria-hidden="true"></i> Conferência
        </span>
        @if ($issuesTotal === 0)
            <x-ops.badge tone="green" icon="ri-check-double-line" label="Nenhuma inconsistência no recorte" hint="Todos os informes ativos passaram nas regras de conferência." />
        @endif
        @foreach (WorkReportDataQuality::CHECKS as $key => $def)
            @if ($checkCounts[$key] > 0 || $check === $key)
                <x-ops.stat :tone="$def['tone']" :label="$def['label']" :value="number_format($checkCounts[$key], 0, ',', '.')" :icon="$def['icon']"
                    :active="$check === $key" wire:click.prevent="toggleCheck('{{ $key }}')" wire:key="check-{{ $key }}" :title="$def['hint']" />
            @endif
        @endforeach
    </section>

    <section class="ops-toolbar" aria-label="Busca e filtros">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar nota, ordem, DD, informante, responsável ou nº do informe…" label="Buscar informes">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#buscar_multi_workreport" title="Buscar vários de uma vez" aria-label="Buscar vários de uma vez">
                    <i class="ri-list-check-2" aria-hidden="true"></i>
                </button>
            </x-ops.search>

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
                            <span title="{{ implode(', ', $multiSearch) }}"><strong>Busca em massa:</strong> {{ count($multiSearch) }} {{ count($multiSearch) === 1 ? 'valor' : 'valores' }}</span>
                            <button type="button" class="btn-close" aria-label="Remover busca em massa" wire:click="clearMultiSearch"></button>
                        </span>
                    </div>
                @endif
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif

        @if ($missing)
            <div class="ops-notice ops-notice--warn" role="status">
                <i class="ri-search-eye-line" aria-hidden="true"></i>
                <strong>{{ count($missing) }} {{ count($missing) === 1 ? 'valor não encontrado' : 'valores não encontrados' }}:</strong>
                <x-ops.copy :value="implode(', ', $missing)" label="Nota/OV" /><span>{{ implode(', ', $missing) }}</span>
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Informes de obra">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Informes</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'informe' : 'informes' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="10" />

        @if ($rows->isEmpty())
            <div class="mp-panel-body">
                <x-closure.empty-state
                    :title="$hasCriteria ? 'Nenhum informe para os filtros escolhidos' : 'Nenhum informe de obra cadastrado'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais informes.' : 'Os informes finais enviados pelas parceiras aparecem aqui.'"
                    icon="ri-file-list-3-line" />
                @if ($hasCriteria)
                    <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                @endif
            </div>
        @else
            <div class="ops-table-wrap" wire:loading.delay.class="d-none">
                <table class="table ops-table">
                    <colgroup>
                        @foreach ([104, 120, 200, 180, 110, 104, 110, 110, 160, 196, 60] as $w)
                            <col style="width: {{ $w }}px">
                        @endforeach
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Informe</th>
                            <th>Nota</th>
                            <th class="is-left">Empresa / usuário</th>
                            <th class="is-left">Informante / responsável</th>
                            <th>DD / equipe</th>
                            <th>Data da obra</th>
                            <th>Informado</th>
                            <th>Aprovação</th>
                            <th>Situação no fluxo</th>
                            <th class="is-left">Conferência</th>
                            <th><span class="visually-hidden">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="wr-{{ $row['id'] }}">
                                <td>
                                    <x-ops.informe-tag compact class="ops-clickable" :id="$row['id']" :scopes="$row['scopes']" :canceled="$row['canceled']"
                                        wire:click="$dispatchTo('admin.control.work-report-edit', 'getInfoResponse', [{{ $row['id'] }}])" />
                                </td>
                                <td>
                                    @if ($row['note'])
                                        <x-ops.copy :value="$row['note']" label="Nota/OV" /><span class="fw-semibold">{{ $row['note'] }}</span>
                                    @else
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>
                                <td class="is-left">
                                    <span class="fw-semibold d-block text-truncate" title="{{ $row['company'] }}">{{ $row['company'] ?: '—' }}</span>
                                    <span class="ops-sub d-block text-truncate" title="{{ $row['user'] }}">{{ $row['user'] ?: '—' }}</span>
                                </td>
                                <td class="is-left">
                                    <span class="d-block text-truncate" title="Informante: {{ $row['informer'] }}">{{ $row['informer'] ?: '—' }}</span>
                                    <span class="ops-sub d-block text-truncate" title="Responsável: {{ $row['responsible'] }}">{{ $row['responsible'] ?: '—' }}</span>
                                </td>
                                <td>
                                    <span class="d-block">{{ $row['dd'] ?: '—' }}</span>
                                    @if ($row['team'])
                                        <span class="ops-sub d-block text-truncate" title="Equipe">{{ $row['team'] }}</span>
                                    @endif
                                </td>
                                <td><x-ops.date :date="$row['date']" hint="Data da obra informada pela parceira" /></td>
                                <td><x-ops.date :date="$row['informedAt']" time hint="Quando o informe foi enviado" /></td>
                                <td>
                                    <div class="ops-cell-stack is-center">
                                        <x-ops.badge :tone="$row['approval']['tone']" :label="$row['approval']['label']" :hint="$row['approval']['hint']" />
                                        @if ($row['retry'])
                                            <x-ops.badge sm tone="blue" label="Reenvio" hint="Informe reenviado depois de rejeitado" />
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    @if ($row['flow'])
                                        <x-ops.badge :tone="$row['flow']['tone']" :label="$row['flow']['label']" :hint="$row['flow']['hint']" />
                                    @else
                                        <span class="ops-empty">—</span>
                                    @endif
                                </td>
                                <td class="is-left">
                                    @if ($row['canceled'])
                                        <span class="ops-sub">Fora da conferência</span>
                                    @elseif ($row['issues'])
                                        <div class="ops-cell-stack">
                                            @foreach ($row['issues'] as $issue)
                                                <x-ops.badge sm class="ops-clickable" :tone="$issue['tone']" :icon="$issue['icon']" :label="$issue['label']" :hint="$issue['hint'] . ' Clique para corrigir.'"
                                                    wire:click="$dispatchTo('admin.control.work-report-edit', 'getInfoResponse', [{{ $row['id'] }}, '{{ $issue['tab'] }}'])" />
                                            @endforeach
                                        </div>
                                    @else
                                        <x-ops.badge sm tone="green" icon="ri-check-line" label="OK" hint="Passou em todas as regras de conferência" />
                                    @endif
                                </td>
                                <td>
                                    <div class="dropdown ops-row-actions">
                                        <button class="btn btn-outline-secondary btn-sm ops-row-menu dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Ações do informe {{ $row['id'] }}"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li><a class="dropdown-item" href="#" wire:click.prevent="$dispatchTo('admin.control.work-report-edit', 'getInfoResponse', [{{ $row['id'] }}])"><i class="ri-edit-2-line align-middle"></i> Abrir no editor</a></li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li><a class="dropdown-item text-danger" href="#" wire:click.prevent="askRemove({{ $row['id'] }})"><i class="ri-delete-bin-2-line align-middle"></i> Remover informe</a></li>
                                        </ul>
                                    </div>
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
    <div wire:ignore.self class="modal fade ops-modal" id="buscar_multi_workreport" tabindex="-1" aria-labelledby="wrBuscarMultiLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <h1 class="modal-title" id="wrBuscarMultiLabel">
                        <span class="modal-eyebrow">Busca</span>
                        Buscar em massa
                    </h1>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <div class="ops-modal-note">Notas, ordens, DDs ou números de informe. O que não for encontrado aparece num aviso acima da lista.</div>
                    <label class="form-label" for="wrAdvancedSearch">Valores</label>
                    <textarea class="form-control" id="wrAdvancedSearch" rows="8" wire:model="advancedSearch" wire:keydown.ctrl.enter="buscarMulti"
                        placeholder="Um por linha, ou separados por espaço, vírgula ou ponto e vírgula."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" wire:click="buscarMulti"><i class="ri-search-line" aria-hidden="true"></i> Aplicar busca</button>
                </div>
            </div>
        </div>
    </div>

    @if ($summary = $this->removeSummary)
        <x-ops.modal close="cancelRemove" eyebrow="Remover informe" :title="'Informe #' . $summary['id'] . ($summary['note'] ? ' · Nota ' . $summary['note'] : '')">
            <div class="ops-warning mb-3">
                <i class="ri-error-warning-line" aria-hidden="true"></i>
                A remoção é definitiva. Se o informe só não vale mais, prefira cancelá-lo no fluxo de cancelamento.
            </div>
            <div class="ops-modal-card tone-red">
                <div class="ops-modal-card-head"><i class="ri-delete-bin-2-line" aria-hidden="true"></i> Sai junto com o informe</div>
                <div class="ops-modal-meta">
                    <span><i class="ri-node-tree"></i>Vínculo com <strong>{{ $summary['orders'] }}</strong> {{ $summary['orders'] === 1 ? 'ordem' : 'ordens' }} (as ordens ficam)</span>
                    <span><i class="ri-tools-line"></i><strong>{{ $summary['equipment'] }}</strong> equipamento(s) e <strong>{{ $summary['meeters'] }}</strong> medidor(es)</span>
                    <span><i class="ri-arrow-go-back-line"></i><strong>{{ $summary['returns'] }}</strong> retorno(s) de obra</span>
                    <span><i class="ri-survey-line"></i>{{ $summary['ads'] ? 'O formulário ADS' : 'Sem formulário ADS' }}</span>
                </div>
            </div>
            @if ($summary['productions'] || $summary['files'])
                <div class="ops-modal-note mt-3 mb-0">
                    @if ($summary['productions'])
                        <strong>{{ $summary['productions'] }}</strong> vínculo(s) de produção apontam para este informe e podem impedir a remoção.
                    @endif
                    @if ($summary['files'])
                        <strong>{{ $summary['files'] }}</strong> arquivo(s) anexado(s) perdem o vínculo com o informe.
                    @endif
                </div>
            @endif
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="cancelRemove">Cancelar</button>
                <button type="button" class="btn btn-danger" wire:click="confirmRemove" wire:loading.attr="disabled"><i class="ri-delete-bin-2-line" aria-hidden="true"></i> Remover informe</button>
            </x-slot>
        </x-ops.modal>
    @endif

    @livewire('admin.control.work-report-edit', key('admin-workreport-edit'))
</div>
