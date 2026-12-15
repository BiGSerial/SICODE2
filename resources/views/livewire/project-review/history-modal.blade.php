@php
    $origins = \App\Http\Livewire\ProjectReview\ReviewModal::ORIGINS;
    $actions = \App\Http\Livewire\ProjectReview\ReviewModal::ACTIONS;
@endphp

{{-- Detalhe de uma análise do Histórico (componente project-review.history-modal). Padrão ops-modal; estilo em resources/sass/ops/_project-review.scss. --}}
<div>
    <div wire:ignore.self class="modal fade ops-modal pr-review" id="historyProjectReviewModal" tabindex="-1" aria-labelledby="historyProjectReviewModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    @if ($production && $cycle)
                        @php $dec = $decisionOf($cycle->decision); @endphp
                        <div class="pr-head">
                            <span class="modal-eyebrow">Histórico da análise · {{ $cycles->count() }} {{ $cycles->count() === 1 ? 'rodada' : 'rodadas' }}</span>
                            <h5 class="modal-title" id="historyProjectReviewModalTitle">
                                {{ (int) ($production->Note->type_note ?? 0) === 2 ? 'OV' : 'Nota' }}
                                <span class="ops-note-line"><x-ops.copy :value="$production->Note->note ?? ''" label="Nota/OV" /><span>{{ $production->Note->note ?? '—' }}</span></span>
                                <x-ops.badge :tone="$dec['tone']" :icon="$dec['icon']" :label="$cycle->round_number . 'ª rodada · ' . $dec['label']" hint="Rodada aberta abaixo" />
                                @if ($production->Note->nstats ?? null)
                                    <x-ops.badge mono tone="blue" :label="'SAP ' . $production->Note->nstats" hint="Status atual da nota no SAP" />
                                @endif
                            </h5>
                            <div class="pr-head-meta">
                                <span><i class="ri-user-line" aria-hidden="true"></i><strong>{{ $production->User->name ?? '—' }}</strong> · {{ $production->Company->name ?? '—' }}</span>
                                <span><i class="ri-tools-line" aria-hidden="true"></i>{{ $production->Service->service ?? '—' }}</span>
                                <span><i class="ri-send-plane-line" aria-hidden="true"></i>Enviado em <strong>{{ $cycle->submitted_at ? \Carbon\Carbon::parse($cycle->submitted_at)->format('d/m/Y H:i') : '—' }}</strong></span>
                                <span><i class="ri-check-double-line" aria-hidden="true"></i>Decidido em <strong>{{ $cycle->decided_at ? \Carbon\Carbon::parse($cycle->decided_at)->format('d/m/Y H:i') : '—' }}</strong>@if ($cycle->DecidedBy) por <strong>{{ $cycle->DecidedBy->name }}</strong>@endif</span>
                            </div>
                        </div>
                    @else
                        <h5 class="modal-title" id="historyProjectReviewModalTitle">Histórico da análise</h5>
                    @endif
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>

                <div class="modal-body">
                    @if ($production && $cycle)
                        <div class="pr-grid">
                            <div class="pr-col">
                                <details class="pr-card" open>
                                    <summary class="pr-card-head">
                                        <i class="ri-git-commit-line" aria-hidden="true"></i>
                                        <h6 class="pr-card-title">Rodadas e laudos</h6>
                                    </summary>
                                    <div class="pr-card-body">
                                        <ol class="pr-rounds">
                                            @foreach ($cycles as $c)
                                                @php $d = $decisionOf($c->decision); $isOpen = (int) $c->id === (int) $cycle->id; @endphp
                                                <li wire:key="pr-round-{{ $c->id }}">
                                                    <button type="button" @class(['pr-round', 'is-active' => $isOpen]) wire:click="selectCycle({{ $c->id }})" aria-pressed="{{ $isOpen ? 'true' : 'false' }}">
                                                        <span class="pr-round-head">
                                                            <strong>{{ $c->round_number }}ª rodada</strong>
                                                            <x-ops.badge sm :tone="$d['tone']" :label="$d['label']" />
                                                            <span class="ops-sub ms-auto">{{ $c->decided_at ? \Carbon\Carbon::parse($c->decided_at)->format('d/m/Y H:i') : 'sem decisão' }}</span>
                                                        </span>
                                                        <span class="ops-sub">{{ $c->DecidedBy->name ?? 'Sem analista' }}</span>
                                                        @if (filled($c->analyst_note))
                                                            <span class="pr-round-note">{{ $c->analyst_note }}</span>
                                                        @endif
                                                    </button>
                                                </li>
                                            @endforeach
                                        </ol>
                                    </div>
                                </details>

                                <x-project-review.orders-card :orders="$orders" />

                                <details class="pr-card">
                                    <summary class="pr-card-head">
                                        <i class="ri-file-list-3-line" aria-hidden="true"></i>
                                        <h6 class="pr-card-title">Detalhe do encerramento</h6>
                                    </summary>
                                    <div class="pr-card-body">
                                        <dl class="pr-facts">
                                            <div><dt>Finalidade</dt><dd>{{ $production->Analise->preresult ?? '—' }}</dd></div>
                                            <div><dt>Conclusão</dt><dd>{{ $production->Analise->conclusion ?? '—' }}</dd></div>
                                        </dl>
                                        <p class="pr-subtitle mt-3">Informações</p>
                                        @if (filled($production->Analise->info ?? null))
                                            <p class="pr-text">{{ $production->Analise->info }}</p>
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </div>
                                </details>

                                <x-project-review.files-card :files="$this->projectFiles" />
                                <x-project-review.chat-card :messages="$this->reviewMessages" :can-reply="$this->canReply" locked-text="Produção concluída: a conversa fica só para consulta." />
                            </div>

                            <div class="pr-col">
                                <section class="pr-card" aria-labelledby="prHistFindingsTitle">
                                    <div class="pr-card-head">
                                        <i class="ri-checkbox-multiple-line" aria-hidden="true"></i>
                                        <h6 class="pr-card-title" id="prHistFindingsTitle">Apontamentos da {{ $cycle->round_number }}ª rodada</h6>
                                        <span class="pr-card-aside">
                                            @if ($this->canEdit)
                                                @if ($editing)
                                                    <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="cancelEdit">Cancelar</button>
                                                    <button type="button" class="btn btn-success btn-sm" wire:click="saveEdit" wire:loading.attr="disabled" wire:target="saveEdit"><i class="ri-save-3-line" aria-hidden="true"></i> Salvar correção</button>
                                                @else
                                                    <button type="button" class="btn btn-outline-primary btn-sm" wire:click="startEdit" title="Corrigir os apontamentos gravados desta rodada (fica registrado na timeline)"><i class="ri-edit-line" aria-hidden="true"></i> Corrigir apontamentos</button>
                                                @endif
                                            @else
                                                <x-ops.badge sm tone="muted" icon="ri-lock-line" label="Somente leitura" hint="Rodada aprovada ou finalizada não pode ser alterada" />
                                            @endif
                                        </span>
                                    </div>
                                    <div class="pr-card-body">
                                        @if ($editing)
                                            <p class="ops-modal-note">Correção das pendências gravadas desta rodada. Ao salvar, as pendências são substituídas e a alteração fica na timeline da nota; os itens conferidos como conformes continuam gravados.</p>

                                            <div class="pr-add">
                                                <div>
                                                    <label class="form-label" for="prHistRef">Ref</label>
                                                    <input id="prHistRef" type="text" class="form-control form-control-sm" wire:model.defer="selectedPointLabel" placeholder="P1, Poste 10-15…">
                                                </div>
                                                <div>
                                                    <label class="form-label" for="prHistCategory">Categoria</label>
                                                    <select id="prHistCategory" class="form-select form-select-sm" wire:model="selectedCategoryId">
                                                        <option value="">Selecione…</option>
                                                        @foreach ($this->categories as $cat)
                                                            <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="form-label" for="prHistSubcategory">Subcategoria</label>
                                                    <select id="prHistSubcategory" class="form-select form-select-sm" wire:model="selectedSubcategoryId" @disabled(!$selectedCategoryId)>
                                                        <option value="">{{ $selectedCategoryId ? 'Selecione…' : 'Escolha a categoria' }}</option>
                                                        @foreach ($this->availableSubcategories as $sub)
                                                            <option value="{{ $sub->id }}">{{ $sub->name }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="form-label" for="prHistAction">Movimento</label>
                                                    <select id="prHistAction" class="form-select form-select-sm" wire:model.defer="selectedActionType">
                                                        @foreach ($actions as $value => $action)
                                                            <option value="{{ $value }}">{{ $action['label'] }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="form-label" for="prHistOrigin">Origem</label>
                                                    <select id="prHistOrigin" class="form-select form-select-sm" wire:model.defer="selectedOrigin">
                                                        @foreach ($origins as $value => $origin)
                                                            <option value="{{ $value }}">{{ $origin['label'] }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            </div>

                                            @if ($selectedSubcategoryId)
                                                <div class="pr-items">
                                                    <div class="pr-items-head">
                                                        <span class="pr-subtitle m-0">Itens da subcategoria</span>
                                                        <button type="button" class="btn btn-outline-secondary btn-sm ms-auto" wire:click="addEmptySubcategory"><i class="ri-add-line" aria-hidden="true"></i> Apontar sem item</button>
                                                    </div>
                                                    @if ($this->availableItems->count())
                                                        <div class="pr-items-list">
                                                            @foreach ($this->availableItems as $item)
                                                                <button type="button" class="pr-item" wire:key="pr-hist-item-{{ $item->id }}" wire:click="addItem({{ $item->id }})">
                                                                    <span>{{ $item->name }}</span><i class="ri-add-circle-line" aria-hidden="true"></i>
                                                                </button>
                                                            @endforeach
                                                        </div>
                                                    @else
                                                        <p class="pr-hint">Esta subcategoria não tem itens ativos. Use "Apontar sem item".</p>
                                                    @endif
                                                </div>
                                            @endif

                                            <div class="pr-table-wrap mt-3">
                                                <table class="pr-findings">
                                                    <colgroup><col style="width: 110px"><col><col style="width: 120px"><col style="width: 70px"><col style="width: 130px"><col style="width: 28%"><col style="width: 44px"></colgroup>
                                                    <thead><tr><th>Ref</th><th>Subcategoria · item</th><th>Movimento</th><th>Qtd.</th><th>Origem</th><th>Observação</th><th><span class="visually-hidden">Remover</span></th></tr></thead>
                                                    <tbody>
                                                        @forelse ($editRows as $idx => $row)
                                                            <tr wire:key="pr-hist-edit-{{ $idx }}-{{ md5(json_encode([$row['subcategory_id'], $row['item_id']])) }}">
                                                                <td><input type="text" class="form-control form-control-sm" wire:model.defer="editRows.{{ $idx }}.point_label" aria-label="Ref"></td>
                                                                <td><div class="pr-finding-item"><span class="fw-semibold">{{ $row['subcategory_name'] }}</span>@if ($row['item_name'])<span class="ops-sub">{{ $row['item_name'] }}</span>@endif</div></td>
                                                                <td>
                                                                    <select class="form-select form-select-sm" wire:model.defer="editRows.{{ $idx }}.action_type" aria-label="Movimento">
                                                                        @foreach ($actions as $value => $action)
                                                                            <option value="{{ $value }}">{{ $action['label'] }}</option>
                                                                        @endforeach
                                                                    </select>
                                                                </td>
                                                                <td><input type="number" min="1" class="form-control form-control-sm" wire:model.defer="editRows.{{ $idx }}.quantity" aria-label="Quantidade"></td>
                                                                <td>
                                                                    <select class="form-select form-select-sm" wire:model.defer="editRows.{{ $idx }}.origin" aria-label="Origem">
                                                                        @foreach ($origins as $value => $origin)
                                                                            <option value="{{ $value }}">{{ $origin['label'] }}</option>
                                                                        @endforeach
                                                                    </select>
                                                                </td>
                                                                <td><textarea class="form-control form-control-sm" rows="1" wire:model.defer="editRows.{{ $idx }}.note" aria-label="Observação"></textarea></td>
                                                                <td>
                                                                    <button type="button" class="btn btn-outline-danger btn-sm pr-icon-btn" wire:click="removeRow({{ $idx }})" title="Remover o apontamento" aria-label="Remover apontamento"><i class="ri-delete-bin-line" aria-hidden="true"></i></button>
                                                                </td>
                                                            </tr>
                                                        @empty
                                                            <tr><td colspan="7" class="ops-empty py-3">Sem apontamentos. Adicione itens acima.</td></tr>
                                                        @endforelse
                                                    </tbody>
                                                </table>
                                            </div>
                                        @elseif ($tree)
                                            @if (count($refs) > 1)
                                                <div class="pr-toolbar mt-0">
                                                    <label class="form-label m-0" for="prHistRefFilter">Mostrar ref</label>
                                                    <select id="prHistRefFilter" class="form-select form-select-sm" wire:model="refFilter">
                                                        <option value="">Todas</option>
                                                        @foreach ($refs as $ref)
                                                            <option value="{{ $ref }}">{{ $ref }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            @endif

                                            @foreach ($tree as $refGroup)
                                                <div class="pr-ref" wire:key="pr-hist-ref-{{ md5($refGroup['ref']) }}">
                                                    <div class="pr-ref-head">
                                                        <x-ops.badge sm tone="blue" label="Ref" />
                                                        <span class="pr-ref-name">{{ $refGroup['ref'] }}</span>
                                                        <span class="ops-sub ms-auto">
                                                            {{ $refGroup['count'] }} {{ $refGroup['count'] === 1 ? 'pendência' : 'pendências' }}@if ($refGroup['conform']) · {{ $refGroup['conform'] }} {{ $refGroup['conform'] === 1 ? 'conforme' : 'conformes' }}@endif
                                                        </span>
                                                    </div>
                                                    <div class="pr-ref-body">
                                                        @foreach ($refGroup['categories'] as $category)
                                                            <details class="pr-group" open>
                                                                <summary class="pr-group-head">
                                                                    <span class="pr-toggle"><i class="ri-arrow-down-s-line" aria-hidden="true"></i>{{ $category['name'] }}</span>
                                                                    <span class="ops-sub ms-auto">{{ $category['count'] }}</span>
                                                                </summary>
                                                                @foreach ($category['subcategories'] as $subcategory)
                                                                    <div class="pr-group-head is-sub"><span class="pr-toggle">{{ $subcategory['name'] }}</span></div>
                                                                    <table class="pr-findings">
                                                                        <colgroup><col><col style="width: 70px"><col style="width: 130px"><col style="width: 38%"></colgroup>
                                                                        <thead><tr><th>Item</th><th>Qtd.</th><th>Origem</th><th>Observação</th></tr></thead>
                                                                        <tbody>
                                                                            @foreach ($subcategory['rows'] as $f)
                                                                                @php $action = $actions[$f['action'] ?? ''] ?? null; $origin = $origins[$f['origin']] ?? $origins['PROJETO']; @endphp
                                                                                <tr @class(['is-conform' => $f['conform']])>
                                                                                    <td>
                                                                                        <div class="pr-finding-item">
                                                                                            @if ($f['conform'])<x-ops.badge sm tone="green" icon="ri-check-line" label="Conforme" hint="Item conferido pelo analista e considerado conforme (não é pendência)" />@endif
                                                                                            @if ($f['item'])
                                                                                                @if ($action)<x-ops.badge sm :tone="$action['tone']" :label="$action['label']" hint="Movimento do item" />@endif
                                                                                                <span>{{ $f['item'] }}</span>
                                                                                            @else
                                                                                                <span class="ops-sub">Sem item (só observação)</span>
                                                                                            @endif
                                                                                        </div>
                                                                                    </td>
                                                                                    <td>{{ $f['quantity'] ?? '—' }}</td>
                                                                                    <td><x-ops.badge sm :tone="$origin['tone']" :label="$origin['label']" hint="Origem do apontamento" /></td>
                                                                                    <td>{{ $f['note'] ?: '—' }}</td>
                                                                                </tr>
                                                                            @endforeach
                                                                        </tbody>
                                                                    </table>
                                                                @endforeach
                                                            </details>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            @endforeach
                                        @else
                                            <div class="pr-empty">Nenhum apontamento registrado nesta rodada.</div>
                                        @endif
                                    </div>
                                </section>
                            </div>
                        </div>
                    @else
                        <div class="pr-loading">
                            <div class="spinner-border text-primary mb-3" role="status" aria-hidden="true"></div>
                            <div>Carregando o histórico…</div>
                        </div>
                    @endif
                </div>

                <div class="modal-footer">
                    <div class="pr-footer-side">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Fechar</button>
                    </div>
                    @if ($production)
                        <div class="pr-footer-side">
                            @if ($confirmingReopen)
                                <div class="pr-confirm" role="alert">
                                    <span>Voltar a nota como <strong>pendente</strong> para a Lista para analisar, desfazendo a última decisão?</span>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="cancelReopen">Cancelar</button>
                                    <button type="button" class="btn btn-danger btn-sm" wire:click="confirmReopen" wire:loading.attr="disabled" wire:target="confirmReopen"><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Sim, retornar</button>
                                </div>
                            @else
                                <button type="button" class="btn btn-outline-danger" wire:click="askReopen"><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Retornar para análise</button>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
