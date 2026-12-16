{{-- AGUARDANDO RETORNO INTERNO (Contratação): lista operacional, padrão em docs/PADRAO_LISTAS_OPERACIONAIS.md.
     Só os RIs que a Contratação enviou (espera aberta na Lista de Contratação).
     Consulta única: App\Services\Hiring\HiringReturnQuery; linha: HiringReturnRowPresenter; regras: HiringReturnService. --}}
<div class="closure-dash my-panel ops-list" x-data="opsSelection()">

    <x-ops.hero :eyebrow="'Contratação · ' . $service->service" title="Aguardando retorno interno"
        subtitle="Obras que a Contratação mandou para retorno interno (RI). Enquanto está em resolução, atualize o pedido se algo mudou; depois de resolvido, envie para a viabilidade ou devolva para correção.">
        <div class="d-flex flex-wrap gap-2 justify-content-end">
            <x-ops.legend />
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="exportToExcel" wire:loading.attr="disabled" wire:target="exportToExcel">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </x-ops.hero>

    <section class="ops-toolbar" aria-label="Filtros da lista">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar por nota, OV ou ordem…" label="Buscar">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#hiringReturnMulti" title="Buscar várias notas ou ordens de uma vez" aria-label="Buscar várias notas ou ordens">
                    <i class="ri-file-copy-line" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="hiringReturnType" label="Tipo de nota" wire:model.live="typeNote" :options="['1' => 'Nota', '2' => 'OV', '' => 'Ambos']" />

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar tudo</button>
            @endif
        </div>

        <div class="ops-toolbar-row" data-tour="cri.situacao">
            <span class="ops-toolbar-label">Situação</span>
            <x-ops.segmented name="hiringReturnState" label="Situação do retorno" wire:model.live="state" :options="['' => 'Todas'] + $states" />
            @if ($multiSearch)
                <button type="button" class="ops-chip" wire:click="clearMultiSearch" title="Remover a busca por várias notas">
                    {{ count($multiSearch) }} notas/ordens na busca <i class="ri-close-line" aria-hidden="true"></i>
                </button>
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
    </section>

    <section class="mp-panel" aria-label="Retornos internos da Contratação">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Retornos internos da Contratação</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'retorno' : 'retornos' }}@if ($hasCriteria) com os filtros atuais @endif · mais antigos primeiro</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="10" />

        <div wire:loading.delay.class="d-none">
            @if ($rows->isEmpty())
                <div class="mp-panel-body">
                    <x-closure.empty-state icon="ri-arrow-go-back-line"
                        :title="$hasCriteria ? 'Nenhum retorno interno com esses filtros' : 'Nenhum retorno interno aguardando'"
                        :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais retornos.' : 'Quando a Contratação mandar uma obra para retorno interno, ela aparece aqui até a decisão final.'" />
                    @if ($hasCriteria)
                        <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button></div>
                    @endif
                </div>
            @else
                <div class="ops-table-wrap">
                    <table class="table mp-table ops-table align-middle mb-0">
                        <colgroup>
                            <col style="width: 40px">
                            <col style="width: 166px">
                            <col style="width: 112px">
                            <col style="width: 82px">
                            <col style="width: 150px">
                            <col style="width: 160px">
                            <col style="width: 100px">
                            <col style="width: 96px">
                            <col style="width: 156px">
                            <col style="width: 132px">
                            <col style="width: 190px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>
                                    <input class="form-check-input" type="checkbox" :checked="pageChecked()" @change="togglePage($event.target.checked)" aria-label="Marcar todas as linhas concluídas da página" title="Só os retornos concluídos podem ser marcados para a viabilidade">
                                </th>
                                <x-ops.sort-th label="Nota/OV" :dir="$this->sortDir('note')" action="sortBy('note')" />
                                <th class="is-left">Enviado por</th>
                                <th class="text-center">Arquivos</th>
                                <x-ops.sort-th label="Local" :dir="$this->sortDir('lexp')" action="sortBy('lexp')" hint="Ordenar pelo município" />
                                <x-ops.sort-th label="Serviço · categoria" :dir="$this->sortDir('category')" action="sortBy('category')" hint="Ordenar pela categoria" />
                                <x-ops.sort-th label="Enviado" :dir="$this->sortDir('created_at')" action="sortBy('created_at')" hint="Ordenar pela data de envio (padrão: mais antigo primeiro)" />
                                <th>Em atividade</th>
                                <th>Situação</th>
                                <th class="is-left">Responsável</th>
                                <th><span class="visually-hidden">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr wire:key="hiring-ri-{{ $row['id'] }}" @class(['ops-row-' . $row['state'] => $row['state'] !== 'free'])>
                                    <td>
                                        @if ($row['canViabilize'])
                                            <input class="form-check-input" type="checkbox" data-ops-row value="{{ $row['id'] }}" wire:model="selected" @change="recount()" aria-label="Selecionar a nota {{ $row['note'] }}">
                                        @endif
                                    </td>
                                    <td>
                                        <x-ops.note data-tour="ri.nota" :note="$row['note']" kind="ri" :tone="$row['cycle'] > 1 ? 'green' : 'blue'" wire:click.prevent="openReturn({{ $row['id'] }})"
                                            :hint="'RI #' . $row['ri'] . ($row['cycle'] > 1 ? ' · ' . $row['cycle'] . 'º ciclo' : '') . ' – clique para ver o pedido, a conversa e o histórico'" :sub="$row['orders'] ? implode(' · ', array_slice($row['orders'], 0, 2)) . (count($row['orders']) > 2 ? ' +' . (count($row['orders']) - 2) : '') : null">
                                            @if ($row['express'])
                                                <x-ops.badge sm tone="red" icon="ri-fire-line" label="Expressa" :hint="'Nota expressa: prazo de execução de ' . $row['expressDays'] . ' dias'" />
                                            @endif
                                        </x-ops.note>
                                    </td>
                                    <td class="is-left">
                                        <span class="d-block text-truncate" title="{{ $row['requester'] }}">{{ $row['requester'] ?: '—' }}</span>
                                    </td>
                                    <td class="text-center">
                                        @if ($row['files']->isNotEmpty())
                                            <x-files.select-download-list :files="$row['files']" :tacit-file-ids="$tacitFiles" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="fw-semibold d-block text-truncate" title="{{ $row['city'] }}">{{ $row['city'] ?: '—' }}</span>
                                        <span class="ops-sub text-truncate">{{ $row['rubrica'] ?: '—' }}@if ($row['centers']) · {{ implode(', ', $row['centers']) }}@endif</span>
                                    </td>
                                    <td>
                                        <span class="fw-semibold d-block text-truncate" title="{{ $row['service'] }}">{{ $row['service'] ?: '—' }}</span>
                                        <span class="ops-sub text-truncate" title="{{ $row['category'] }}">{{ $row['category'] ?: '—' }}</span>
                                        @if ($row['complements'])
                                            <x-ops.badge sm tone="amber" icon="ri-add-circle-line" :label="$row['complements'] === 1 ? 'Pedido atualizado' : 'Pedido atualizado ' . $row['complements'] . 'x'" hint="O pedido recebeu complemento: clique no RI para ler" />
                                        @endif
                                    </td>
                                    <td><x-ops.date :date="$row['sentAt']" time hint="Quando a obra foi para retorno interno" /></td>
                                    <td><x-ops.badge :tone="$row['resolved'] ? 'green' : 'muted'" :label="$row['activeFor'] ?? '—'" :hint="$row['resolved'] ? 'Tempo que o retorno levou para ser resolvido' : 'Tempo desde o envio do retorno'" /></td>
                                    <td>
                                        <div class="ops-cell-stack is-center">
                                            <x-ops.badge :tone="$row['statusTone']" :label="$row['status']"
                                                :hint="match (true) {
                                                    $row['cancelled'] => 'O despacho do serviço cancelou o retorno: envie para a viabilidade, ou cancele a espera e abra outro',
                                                    $row['resolved']  => 'O serviço resolveu o retorno: agora a decisão é da Contratação',
                                                    $row['breached']  => 'O prazo do serviço para resolver o retorno venceu',
                                                    default           => 'Situação do retorno no serviço',
                                                }" />
                                            @if ($row['resolvedAt'])
                                                <span class="ops-sub">em {{ $row['resolvedAt']->format('d/m/Y') }}</span>
                                            @elseif ($row['dueAt'])
                                                <span class="ops-sub" title="Prazo do serviço para resolver o retorno">{{ $row['breached'] ? 'venceu em' : 'prazo' }} {{ $row['dueAt']->format('d/m/Y') }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="is-left">
                                        @if ($row['responsible'])
                                            <span class="fw-semibold d-block text-truncate" title="{{ $row['responsible'] }}">{{ $row['responsible'] }}</span>
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @php $takesOver = (string) $row['requesterId'] !== (string) auth()->id(); @endphp
                                        <div class="ops-actions" role="group" aria-label="Ações do retorno interno" data-tour="cri.acoes">
                                            @if ($row['canGiveBack'])
                                                <x-ops.act primary class="btn-outline-primary" icon="ri-arrow-go-back-line" label="Devolver"
                                                    wire:click.prevent="giveBack({{ $row['id'] }})"
                                                    :data-confirm="$takesOver ? 'Quem acompanha este retorno é ' . e($row['requester'] ?: 'outra pessoa') . '. Ao continuar, você passa a acompanhar e a receber os avisos dele.' : null"
                                                    data-confirm-title="Assumir o acompanhamento?" data-confirm-ok="Sim, continuar" />
                                            @elseif ($row['canUpdate'])
                                                <x-ops.act primary class="btn-outline-primary" icon="ri-edit-2-line" label="Atualizar pedido"
                                                    wire:click.prevent="updateRequest({{ $row['id'] }})"
                                                    :data-confirm="$takesOver ? 'Quem acompanha este retorno é ' . e($row['requester'] ?: 'outra pessoa') . '. Ao continuar, você passa a acompanhar e a receber os avisos dele.' : null"
                                                    data-confirm-title="Assumir o acompanhamento?" data-confirm-ok="Sim, continuar" />
                                            @endif
                                            <x-ops.act :primary="!$row['canGiveBack'] && !$row['canUpdate']" class="btn-outline-danger" icon="ri-close-circle-line" label="Cancelar"
                                                wire:click.prevent="cancel({{ $row['id'] }})"
                                                :data-confirm="$row['resolved']
                                                    ? 'O retorno da obra ' . $row['note'] . ' já voltou do serviço: ele é encerrado e a obra sai desta lista sem ir para a viabilidade.'
                                                    : 'O retorno da obra ' . $row['note'] . ' é cancelado: sai da pilha de quem resolve, que é avisado, e a obra sai desta lista. O histórico fica guardado.'"
                                                data-confirm-title="Cancelar o retorno interno?" data-confirm-ok="Sim, cancelar" data-confirm-danger />
                                        </div>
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
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="viabilizeSelected" wire:loading.attr="disabled" wire:target="viabilizeSelected"
                title="Só os retornos já resolvidos seguem para a viabilidade">
                <i class="ri-send-plane-line" aria-hidden="true"></i> Enviar para viabilidade
            </button>
            <button type="button" class="btn btn-outline-light btn-sm btn-dash" wire:click.prevent="copyToExcel"><i class="ri-file-copy-2-line" aria-hidden="true"></i> Copiar para Excel</button>
            <button type="button" class="btn btn-outline-light btn-sm btn-dash" wire:click.prevent="exportToExcel(true)"><i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar selecionadas</button>
        </x-ops.selection-bar>
    </div>

    {{-- Busca por várias notas ou ordens (cola direto do Excel). --}}
    <div wire:ignore.self class="modal fade ops-modal" id="hiringReturnMulti" tabindex="-1" aria-labelledby="hiringReturnMultiTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Busca em massa</span>
                        <h5 class="modal-title" id="hiringReturnMultiTitle">Várias notas ou ordens</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <p class="ops-modal-note">Informe um valor por linha, ou separe por vírgula ou ponto e vírgula. Colar direto do Excel também funciona.</p>
                    <label class="form-label fw-semibold text-uppercase small" for="hiringReturnMultiText">Notas ou ordens</label>
                    <textarea class="form-control" id="hiringReturnMultiText" rows="10" wire:model="advanceSearch"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary btn-dash" wire:click="buscarMulti"><i class="ri-search-line" aria-hidden="true"></i> Buscar</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modais (cada um é um componente com raiz própria). --}}
    @livewire('construction.hiring.actions.waitinghiring', key('hiring-return-viabilize'))
</div>
