{{-- LISTA DE CONTRATAÇÃO (construction.main): lista operacional. Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md.
     Marque as obras e envie para a viabilidade ou para o retorno interno pela barra de seleção. Linha pronta em
     App\Services\Hiring\HiringListRowPresenter; consulta única em App\Services\Hiring\HiringListQuery. --}}
<div class="closure-dash my-panel ops-list" x-data="opsSelection()">

    <x-ops.hero eyebrow="Contratação de obras" :title="'Lista de ' . mb_strtolower($serviceName)"
        subtitle="Obras liberadas para contratar: marque as que devem seguir e envie para a viabilidade ou abra um retorno interno.">
        <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="export_excel" wire:loading.attr="disabled" wire:target="export_excel"
            title="Gera o Excel com as ordens das obras marcadas ou, sem seleção, de toda a lista com os filtros atuais">
            <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
        </button>
    </x-ops.hero>

    <section class="ops-toolbar" aria-label="Filtros da lista">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.debounce.500ms="search" placeholder="Buscar por nota, ordem, município ou rubrica…" label="Buscar">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#hiringMulti" title="Buscar várias notas ou ordens de uma vez" aria-label="Buscar várias notas ou ordens">
                    <i class="ri-file-copy-line" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="hiringType" label="Tipo de nota" wire:model="typeNote" :options="['1' => 'Nota', '2' => 'OV', '' => 'Ambos']" />

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
            @if ($multiSearch)
                <button type="button" class="ops-chip" wire:click="clearMultiSearch" title="Remover a busca por várias notas ou ordens">
                    {{ count($multiSearch) }} notas/ordens na busca @if ($allCentersOn) · todos os centros @endif <i class="ri-close-line" aria-hidden="true"></i>
                </button>
            @endif
        </div>

        @if ($this->hasListFilters())
            <div class="ops-toolbar-row">
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Lista de contratação">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Obras para contratar</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'obra' : 'obras' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="12" />

        <div wire:loading.delay.class="d-none">
            @if ($lists->isEmpty())
                <x-closure.empty-state icon="ri-inbox-line"
                    :title="$hasCriteria ? 'Nenhuma obra com esses filtros' : 'Sem obras para contratar'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais obras.' : 'Quando uma obra estiver liberada para a contratação (OV 46 a 51 ou nota em VIAB, com a operação 0010 aberta), ela aparece aqui.'" />
                @if ($hasCriteria)
                    <div class="text-center pb-4">
                        <button type="button" class="btn btn-outline-primary btn-sm" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
                    </div>
                @endif
            @else
                <div class="ops-table-wrap">
                    <table class="table mp-table ops-table align-middle mb-0">
                        <colgroup>
                            <col style="width: 44px">
                            <col style="width: 130px">
                            <col style="width: 120px">
                            <col style="width: 70px">
                            <col style="width: 110px">
                            <col style="width: 120px">
                            <col style="width: 140px">
                            <col style="width: 80px">
                            <col style="width: 80px">
                            <col style="width: 140px">
                            <col style="width: 130px">
                            <col style="width: 110px">
                            <col style="width: 140px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th data-tour="contr.marcar">
                                    <input class="form-check-input" type="checkbox" :checked="pageChecked()" @change="togglePage($event.target.checked)" aria-label="Marcar todas as obras livres da página">
                                </th>
                                <th>Nota/OV</th>
                                <th>Ordens</th>
                                <th class="text-center">Arquivos</th>
                                <th>Rubrica</th>
                                <th title="Tipo (grupo 5 e prioridade) e material">Tipo</th>
                                <th class="is-left">Município</th>
                                <th title="Status do sistema de cada ordem aberta">Status ordem</th>
                                <th title="Nota: centro de trabalho; OV: status">Status OV/nota</th>
                                <th title="Status e centro de trabalho da operação 0010 de cada ordem">Op. 0010</th>
                                <th title="Vencimento da nota e dias que faltam">Prazo restante</th>
                                <th title="Dias da viabilidade contra o prazo (7 dias + concedidos)">Dias em viab.</th>
                                <th>Situação</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr wire:key="hiring-{{ $row['id'] }}" @class(['ops-row-' . $row['state'] => $row['state'] !== 'free'])>
                                    <td>
                                        <input class="form-check-input" type="checkbox" data-ops-row value="{{ $row['id'] }}" wire:model.defer="selected"
                                            @disabled($row['blocked']) @change="recount()"
                                            @if ($row['blocked']) title="Obra em viabilidade ou em retorno interno: não pode ser marcada" @endif
                                            aria-label="Selecionar a nota {{ $row['note'] }}">
                                    </td>
                                    <td>
                                        <x-ops.note :note="$row['note']">
                                            @if ($row['pze25'])
                                                <x-ops.badge sm tone="red" icon="ri-fire-line" label="Expressa 25" hint="Nota expressa: prazo de execução de 25 dias" />
                                            @endif
                                            @if ($row['is45'])
                                                <x-ops.badge sm tone="red" icon="ri-fire-line" label="Expressa" hint="Nota expressa: prazo de execução de 45 dias" />
                                            @endif
                                        </x-ops.note>
                                    </td>
                                    <td>
                                        @forelse ($row['orders'] as $order)
                                            <div class="ops-note-line"><x-ops.copy :value="$order['ordem']" label="ordem" /><span>{{ $order['ordem'] }}</span></div>
                                        @empty
                                            <span class="ops-empty">—</span>
                                        @endforelse
                                    </td>
                                    <td class="text-center">
                                        @php $files = $notesById[$row['id']]->Files ?? collect(); @endphp
                                        @if ($files->isNotEmpty())
                                            <x-files.select-download-list :files="$files" :tacit-file-ids="$tacitFileIds" :allow-tacit="true" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td>{{ $row['rubrica'] ?: '—' }}</td>
                                    <td>
                                        <div class="ops-cell-stack is-center">
                                            <span>{{ $row['type'] ?: '—' }}</span>
                                            @if ($row['material'])
                                                <span class="ops-sub" title="Material">{{ $row['material'] }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="is-left"><span class="d-block text-truncate" title="{{ $row['city'] }}">{{ $row['city'] ?: '—' }}</span></td>
                                    <td>
                                        @forelse ($row['orders'] as $order)
                                            <div><x-ops.badge sm mono tone="muted" :label="$order['status'] ?: '—'" :hint="'Status do sistema da ordem ' . $order['ordem']" /></div>
                                        @empty
                                            <span class="ops-empty">—</span>
                                        @endforelse
                                    </td>
                                    <td>{{ $row['noteStatus'] !== '' ? $row['noteStatus'] : '—' }}</td>
                                    <td>
                                        @forelse ($row['orders'] as $order)
                                            <div class="ops-cell-stack is-center">
                                                <span>
                                                    @if ($order['opStatus'] !== '')
                                                        <x-ops.badge sm mono :tone="str_starts_with($order['opStatus'], 'ABER') ? 'green' : 'muted'" :label="$order['opStatus']" :hint="'Status da operação 0010 da ordem ' . $order['ordem']" />
                                                    @else
                                                        <span class="ops-empty">—</span>
                                                    @endif
                                                </span>
                                                @if ($order['center'] !== '')
                                                    <span class="ops-sub" title="Centro de trabalho da operação 0010">{{ $order['center'] }}</span>
                                                @endif
                                            </div>
                                        @empty
                                            <span class="ops-empty">—</span>
                                        @endforelse
                                    </td>
                                    <td><x-ops.prazo :left="$row['daysLeft']" source="days_left" /></td>
                                    <td>
                                        @if ($row['viabDays'])
                                            <x-ops.badge :tone="$row['viabDays']['tone']" :label="$row['viabDays']['label']" :hint="$row['viabDays']['hint']" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($row['situation'])
                                            <x-ops.badge :tone="$row['situation']['tone']" :label="$row['situation']['label']" :hint="$row['situation']['hint']" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-ops.pager :paginator="$lists" :per-page="$perPage" :sizes="[25, 50, 100, 250, 500]" />
            @endif
        </div>
    </section>

    <div wire:ignore>
        <x-ops.selection-bar>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="sendToViability" wire:loading.attr="disabled" wire:target="sendToViability">
                <i class="ri-send-plane-line" aria-hidden="true"></i> Enviar para viabilidade
            </button>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="sendToInternalReturn" wire:loading.attr="disabled" wire:target="sendToInternalReturn">
                <i class="ri-arrow-go-back-line" aria-hidden="true"></i> Retorno interno
            </button>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="export_excel" wire:loading.attr="disabled" wire:target="export_excel">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar selecionadas
            </button>
        </x-ops.selection-bar>
    </div>

    {{-- Busca por várias notas ou ordens (cola direto do Excel). --}}
    <div wire:ignore.self class="modal fade ops-modal" id="hiringMulti" tabindex="-1" aria-labelledby="hiringMultiTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Busca em massa</span>
                        <h5 class="modal-title" id="hiringMultiTitle">Várias notas ou ordens</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <p class="ops-modal-note">Informe um número de nota ou de ordem por linha, ou separe por vírgula ou ponto e vírgula. Colar direto do Excel também funciona.</p>
                    <label class="form-label fw-semibold text-uppercase small" for="hiringMultiText">Notas ou ordens</label>
                    <textarea class="form-control" id="hiringMultiText" rows="10" wire:model.defer="advanceSearch"></textarea>
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" id="hiringAllCenters" wire:model.defer="allCenters">
                        <label class="form-check-label" for="hiringAllCenters">Exibir em todos os centros</label>
                        <div class="form-text">Mostra as notas/ordens buscadas mesmo fora das regras da lista (centro, status, viabilidade, retorno interno e aprovação). Basta ter ordem aberta.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary btn-dash" wire:click="buscarMulti"><i class="ri-search-line" aria-hidden="true"></i> Buscar</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modais das ações em lote: recebem os ids das Notas por `getNotes` e avisam `closeAll`/`refresh_list` ao terminar. --}}
    @livewire('construction.hiring.actions.viability', key('Viability-modal'))
    @livewire('construction.hiring.actions.go-waiting', key('go-waiting'))
</div>
