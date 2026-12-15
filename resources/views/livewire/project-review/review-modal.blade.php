@php
    $ctx      = $this->context;
    $orders   = $this->ordersSummary;
    $stats    = $this->findingStats;
    $origins  = \App\Http\Livewire\ProjectReview\ReviewModal::ORIGINS;
    $actions  = \App\Http\Livewire\ProjectReview\ReviewModal::ACTIONS;
@endphp

{{-- Modal da Análise de Projeto (componente próprio, separado da Lista para Analisar). Padrão ops-modal: docs/PADRAO_LISTAS_OPERACIONAIS.md §11.
     Aberto pelo evento `openProjectReview` ou pelo link da notificação (`?production=`, via wire:init). Estilo em resources/sass/ops/_project-review.scss. --}}
<div wire:init="openFromUrl">
    <div wire:ignore.self class="modal fade ops-modal pr-review" id="projectReviewModal" tabindex="-1" aria-labelledby="projectReviewModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    @if ($ctx)
                        <div class="pr-head">
                            <span class="modal-eyebrow">Análise de projeto · {{ $ctx['round'] }}ª rodada</span>
                            <h5 class="modal-title" id="projectReviewModalTitle">
                                {{ $ctx['isOv'] ? 'OV' : 'Nota' }} <span class="ops-note-line"><x-ops.copy :value="$ctx['note']" label="Nota/OV" /><span>{{ $ctx['note'] }}</span></span>
                                @if ($ctx['isReturn'])
                                    <x-ops.badge tone="amber" label="Retorno" hint="Já foi reprovada antes e voltou para análise" />
                                @else
                                    <x-ops.badge tone="muted" label="Inicial" hint="Primeira análise deste projeto" />
                                @endif
                                @if ($ctx['statusNow'])
                                    <x-ops.badge mono tone="blue" :label="'SAP ' . $ctx['statusNow']" hint="Status atual da nota no SAP" />
                                @endif
                                @unless ($ctx['pending'])
                                    <x-ops.badge tone="muted" icon="ri-lock-line" label="Já decidida" hint="Esta rodada já foi decidida; nada aqui altera a decisão" />
                                @endunless
                            </h5>
                            <div class="pr-head-meta">
                                <span><i class="ri-user-line" aria-hidden="true"></i><strong>{{ $ctx['drafter'] ?? '—' }}</strong> · {{ $ctx['company'] ?? '—' }}</span>
                                <span><i class="ri-tools-line" aria-hidden="true"></i>{{ $ctx['service'] ?? '—' }}</span>
                                <span><i class="ri-send-plane-line" aria-hidden="true"></i>Enviado em <strong>{{ $ctx['sentAt'] ? \Carbon\Carbon::parse($ctx['sentAt'])->format('d/m/Y H:i') : '—' }}</strong></span>
                                @if ($ctx['daysLeft'] !== null)
                                    <span><i class="ri-timer-line" aria-hidden="true"></i>Prazo real: <strong>{{ \App\Support\Ops\DateLabel::left($ctx['daysLeft']) }}</strong></span>
                                @endif
                            </div>
                        </div>
                    @else
                        <h5 class="modal-title" id="projectReviewModalTitle">Análise de projeto</h5>
                    @endif
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>

                <div class="modal-body">
                    @if ($ctx)
                        <div class="pr-grid">
                            {{-- CONTEXTO (consulta) --}}
                            <div class="pr-col">
                                <x-project-review.orders-card :orders="$orders" />

                                <details class="pr-card" open>
                                    <summary class="pr-card-head">
                                        <i class="ri-file-list-3-line" aria-hidden="true"></i>
                                        <h6 class="pr-card-title">Detalhe do encerramento</h6>
                                    </summary>
                                    <div class="pr-card-body">
                                        <dl class="pr-facts">
                                            <div><dt>Finalidade</dt><dd>{{ $ctx['purpose'] ?: '—' }}</dd></div>
                                            <div><dt>Conclusão</dt><dd>{{ $ctx['conclusion'] ?: '—' }}</dd></div>
                                        </dl>
                                        <p class="pr-subtitle mt-3">Informações</p>
                                        @if (filled($ctx['info']))
                                            <p class="pr-text">{{ $ctx['info'] }}</p>
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </div>
                                </details>

                                <x-project-review.files-card :files="$this->projectFiles" />

                                <x-project-review.chat-card :messages="$this->reviewMessages" />
                            </div>

                            {{-- APONTAMENTOS E PARECER (trabalho) --}}
                            <div class="pr-col">
                                <section class="pr-card" aria-labelledby="prFindingsTitle">
                                    <div class="pr-card-head">
                                        <i class="ri-checkbox-multiple-line" aria-hidden="true"></i>
                                        <h6 class="pr-card-title" id="prFindingsTitle">Apontamentos</h6>
                                        <span class="pr-card-aside">
                                            <x-ops.badge sm tone="muted" :label="$stats['total'] . ' no total'" hint="Itens apontados nesta análise" />
                                            <x-ops.badge sm tone="green" :label="$stats['conform'] . ' conformes'" hint="Marcados como corrigidos: não entram na reprovação" />
                                            <x-ops.badge sm :tone="$stats['pending'] ? 'red' : 'muted'" :label="$stats['pending'] . ' pendentes'" hint="Entram na reprovação" />
                                            <x-ops.badge sm :tone="$draftSavedAt ? 'blue' : 'muted'" icon="ri-draft-line" :label="$draftSavedAt ? 'Rascunho ' . $draftSavedAt : 'Sem rascunho'" hint="Última vez que o rascunho foi salvo" />
                                        </span>
                                    </div>
                                    <div class="pr-card-body">
                                        <p class="ops-modal-note">Escolha a ref, a categoria e a subcategoria e clique nos itens para apontar. Na rodada de retorno, marque como <strong>conforme</strong> o que foi corrigido: só os pendentes entram na reprovação.</p>

                                        <div class="pr-add">
                                            <div>
                                                <label class="form-label" for="prRef">Ref</label>
                                                <input id="prRef" type="text" class="form-control form-control-sm" wire:model.lazy="selectedPointLabel" placeholder="P1, Poste 10-15…" title="Referência textual que agrupa os apontamentos (ponto, poste, trecho)">
                                            </div>
                                            <div>
                                                <label class="form-label" for="prCategory">Categoria</label>
                                                <select id="prCategory" class="form-select form-select-sm" wire:model="selectedCategoryId">
                                                    <option value="">Selecione…</option>
                                                    @foreach ($categories as $cat)
                                                        <option value="{{ data_get($cat, 'id') }}">{{ data_get($cat, 'name') }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div>
                                                <label class="form-label" for="prSubcategory">Subcategoria</label>
                                                <select id="prSubcategory" class="form-select form-select-sm" wire:model="selectedSubcategoryId" @disabled(!$selectedCategoryId)>
                                                    <option value="">{{ $selectedCategoryId ? 'Selecione…' : 'Escolha a categoria' }}</option>
                                                    @foreach ($availableSubcategories as $sub)
                                                        <option value="{{ data_get($sub, 'id') }}">{{ data_get($sub, 'name') }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div>
                                                <label class="form-label" for="prAction">Movimento</label>
                                                <select id="prAction" class="form-select form-select-sm" wire:model="selectedActionType">
                                                    @foreach ($actions as $value => $action)
                                                        <option value="{{ $value }}">{{ $action['label'] }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div>
                                                <label class="form-label" for="prOrigin">Origem</label>
                                                <select id="prOrigin" class="form-select form-select-sm pr-origin tone-{{ $origins[$selectedOrigin]['tone'] ?? 'muted' }}" wire:model="selectedOrigin">
                                                    @foreach ($origins as $value => $origin)
                                                        <option value="{{ $value }}">{{ $origin['label'] }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>

                                        @if ($selectedSubcategoryId)
                                            @php $added = $this->addedItemIds; @endphp
                                            <div class="pr-items" x-data="{ q: '' }">
                                                <div class="pr-items-head">
                                                    <span class="pr-subtitle m-0">Itens da subcategoria</span>
                                                    @if ($availableItems->count() > 8)
                                                        <label class="visually-hidden" for="prItemSearch">Filtrar itens</label>
                                                        <input id="prItemSearch" type="search" class="form-control form-control-sm" x-model="q" placeholder="Filtrar itens…" autocomplete="off">
                                                    @endif
                                                    <button type="button" class="btn btn-outline-secondary btn-sm ms-auto" wire:click="addEmptySubcategory" title="Aponta a subcategoria sem um item específico (só observação)">
                                                        <i class="ri-add-line" aria-hidden="true"></i> Apontar sem item
                                                    </button>
                                                </div>
                                                @if ($availableItems->count())
                                                    <div class="pr-items-list">
                                                        @foreach ($availableItems as $item)
                                                            @php $isAdded = in_array((int) data_get($item, 'id'), $added, true); @endphp
                                                            <button type="button" class="pr-item" wire:key="pr-item-{{ data_get($item, 'id') }}"
                                                                x-show="!q || @js(mb_strtolower((string) data_get($item, 'name'))).includes(q.toLowerCase())"
                                                                wire:click="addItemToFindings({{ data_get($item, 'id') }})" @disabled($isAdded)
                                                                title="{{ $isAdded ? 'Já apontado com esta ref, origem e movimento' : 'Apontar ' . data_get($item, 'name') }}">
                                                                <span>{{ data_get($item, 'name') }}</span>
                                                                <i class="{{ $isAdded ? 'ri-check-line' : 'ri-add-circle-line' }}" aria-hidden="true"></i>
                                                            </button>
                                                        @endforeach
                                                    </div>
                                                @else
                                                    <p class="pr-hint">Esta subcategoria não tem itens ativos. Use "Apontar sem item".</p>
                                                @endif
                                            </div>
                                        @endif

                                        <div class="pr-toolbar">
                                            <label class="form-label m-0" for="prRefFilter">Mostrar ref</label>
                                            <select id="prRefFilter" class="form-select form-select-sm" wire:model="selectedPointFilter">
                                                <option value="">Todas</option>
                                                @foreach ($this->availablePointLabels as $pointLabel)
                                                    <option value="{{ $pointLabel }}">{{ $pointLabel }}</option>
                                                @endforeach
                                            </select>
                                            <span class="ops-sub">O mesmo item pode se repetir em refs diferentes.</span>
                                        </div>

                                        @if ($duplicateMode !== '')
                                            <div class="ops-modal-note pr-duplicate">
                                                <div>
                                                    <label class="form-label" for="prDuplicateRef">
                                                        Duplicar {{ ['row' => 'o item', 'subcategory' => 'a subcategoria', 'point' => 'a ref'][$duplicateMode] ?? '' }} para a ref
                                                    </label>
                                                    <input id="prDuplicateRef" type="text" class="form-control form-control-sm" wire:model.defer="duplicatePointLabel" wire:keydown.enter.prevent="confirmDuplicate" placeholder="P2, Trecho B…">
                                                </div>
                                                <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="cancelDuplicate">Cancelar</button>
                                                <button type="button" class="btn btn-primary btn-sm" wire:click="confirmDuplicate"><i class="ri-file-copy-line" aria-hidden="true"></i> Duplicar</button>
                                            </div>
                                        @endif

                                        @forelse ($findingsTree as $pointGroup)
                                            @php
                                                $refKey   = 'rename_' . md5($pointGroup['point_label']);
                                                $refLabel = addslashes($pointGroup['point_label']);
                                            @endphp
                                            <div class="pr-ref" wire:key="pr-ref-{{ $pointGroup['point_key'] }}">
                                                <div class="pr-ref-head">
                                                    <x-ops.badge sm tone="blue" label="Ref" />
                                                    <span class="pr-ref-name">{{ $pointGroup['point_label'] }}</span>
                                                    <div class="pr-group-actions">
                                                        <label class="visually-hidden" for="prRename-{{ $refKey }}">Novo nome da ref</label>
                                                        <input id="prRename-{{ $refKey }}" type="text" class="form-control form-control-sm" wire:model.defer="pointRenameInputs.{{ $refKey }}"
                                                            wire:keydown.enter.prevent="renamePointGroup('{{ $refLabel }}', '{{ $refKey }}')" placeholder="Renomear ref">
                                                        <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="renamePointGroup('{{ $refLabel }}', '{{ $refKey }}')" title="Salvar o novo nome desta ref">
                                                            <i class="ri-edit-line" aria-hidden="true"></i> Renomear
                                                        </button>
                                                        <button type="button" class="btn btn-outline-primary btn-sm" wire:click="requestDuplicatePointGroup('{{ $refLabel }}')" title="Copiar todos os apontamentos desta ref para outra ref">
                                                            <i class="ri-file-copy-line" aria-hidden="true"></i> Duplicar ref
                                                        </button>
                                                    </div>
                                                </div>

                                                <div class="pr-ref-body">
                                                    @foreach ($pointGroup['categories'] as $category)
                                                        @php $catOpen = !($collapsedCategories[$category['category_key']] ?? false); @endphp
                                                        <div class="pr-group" wire:key="pr-cat-{{ $category['category_key'] }}">
                                                            <div class="pr-group-head">
                                                                <button type="button" class="pr-toggle" wire:click="toggleCategoryGroup('{{ $category['category_key'] }}')" aria-expanded="{{ $catOpen ? 'true' : 'false' }}">
                                                                    <i class="ri-arrow-{{ $catOpen ? 'down' : 'right' }}-s-line" aria-hidden="true"></i>{{ $category['category_name'] }}
                                                                </button>
                                                                <span class="ops-sub">{{ count($category['subcategories']) }} {{ count($category['subcategories']) === 1 ? 'subcategoria' : 'subcategorias' }}</span>
                                                                <div class="pr-group-actions">
                                                                    <button type="button" class="btn btn-outline-danger btn-sm pr-icon-btn" wire:click="removeCategoryGroup('{{ $category['category_key'] }}')" title="Remover a categoria e todos os itens dela nesta ref" aria-label="Remover categoria {{ $category['category_name'] }}">
                                                                        <i class="ri-delete-bin-line" aria-hidden="true"></i>
                                                                    </button>
                                                                </div>
                                                            </div>

                                                            @if ($catOpen)
                                                                @foreach ($category['subcategories'] as $subcategory)
                                                                    @php $subOpen = !($collapsedSubcategories[$subcategory['subcategory_key']] ?? false); @endphp
                                                                    <div wire:key="pr-sub-{{ $subcategory['subcategory_key'] }}">
                                                                        <div class="pr-group-head is-sub">
                                                                            <button type="button" class="pr-toggle" wire:click="toggleSubcategoryGroup('{{ $subcategory['subcategory_key'] }}')" aria-expanded="{{ $subOpen ? 'true' : 'false' }}">
                                                                                <i class="ri-arrow-{{ $subOpen ? 'down' : 'right' }}-s-line" aria-hidden="true"></i>{{ $subcategory['subcategory_name'] }}
                                                                            </button>
                                                                            <div class="pr-group-actions">
                                                                                <button type="button" class="btn btn-outline-primary btn-sm pr-icon-btn" wire:click="requestDuplicateSubcategoryGroup('{{ $subcategory['subcategory_key'] }}')" title="Copiar a subcategoria para outra ref" aria-label="Duplicar subcategoria {{ $subcategory['subcategory_name'] }}">
                                                                                    <i class="ri-file-copy-line" aria-hidden="true"></i>
                                                                                </button>
                                                                                <button type="button" class="btn btn-outline-danger btn-sm pr-icon-btn" wire:click="removeSubcategoryGroup('{{ $subcategory['subcategory_key'] }}')" title="Remover a subcategoria e todos os itens dela nesta ref" aria-label="Remover subcategoria {{ $subcategory['subcategory_name'] }}">
                                                                                    <i class="ri-delete-bin-line" aria-hidden="true"></i>
                                                                                </button>
                                                                            </div>
                                                                        </div>

                                                                        @if ($subOpen)
                                                                            <table class="pr-findings">
                                                                                <colgroup>
                                                                                    <col>
                                                                                    <col style="width: 136px">
                                                                                    <col style="width: 70px">
                                                                                    <col style="width: 96px">
                                                                                    <col style="width: 32%">
                                                                                    <col style="width: 72px">
                                                                                </colgroup>
                                                                                <thead>
                                                                                    <tr><th>Item</th><th>Origem</th><th>Qtd.</th><th>Conforme</th><th>Observação</th><th><span class="visually-hidden">Ações</span></th></tr>
                                                                                </thead>
                                                                                <tbody>
                                                                                    @foreach ($subcategory['origins'] as $originGroup)
                                                                                        @foreach ($originGroup['rows'] as $row)
                                                                                            @php
                                                                                                $idx    = $row['index'];
                                                                                                $action = $actions[$row['action_type'] ?? ''] ?? null;
                                                                                                $origin = $origins[$row['origin']] ?? $origins['PROJETO'];
                                                                                            @endphp
                                                                                            <tr wire:key="pr-row-{{ $idx }}-{{ md5(json_encode([$row['item_id'], $row['origin'], $row['action_type'], $row['point_label']])) }}" @class(['is-conform' => !empty($findingRows[$idx]['is_conform'])])>
                                                                                                <td>
                                                                                                    <div class="pr-finding-item">
                                                                                                        @if ($row['item_name'])
                                                                                                            @if ($action)
                                                                                                                <x-ops.badge sm :tone="$action['tone']" :label="$action['label']" hint="Movimento do item" />
                                                                                                            @endif
                                                                                                            <span>{{ $row['item_name'] }}</span>
                                                                                                        @else
                                                                                                            <span class="ops-sub">Sem item (só observação)</span>
                                                                                                        @endif
                                                                                                    </div>
                                                                                                </td>
                                                                                                <td>
                                                                                                    <label class="visually-hidden" for="prRowOrigin-{{ $idx }}">Origem</label>
                                                                                                    <select id="prRowOrigin-{{ $idx }}" class="form-select form-select-sm pr-origin tone-{{ $origin['tone'] }}" wire:model="findingRows.{{ $idx }}.origin">
                                                                                                        @foreach ($origins as $value => $opt)
                                                                                                            <option value="{{ $value }}">{{ $opt['label'] }}</option>
                                                                                                        @endforeach
                                                                                                    </select>
                                                                                                </td>
                                                                                                <td>
                                                                                                    <label class="visually-hidden" for="prRowQty-{{ $idx }}">Quantidade</label>
                                                                                                    <input id="prRowQty-{{ $idx }}" type="number" min="1" class="form-control form-control-sm" wire:model.defer="findingRows.{{ $idx }}.quantity" @disabled(!$row['item_name'])>
                                                                                                </td>
                                                                                                <td>
                                                                                                    <div class="form-check form-switch m-0">
                                                                                                        <input class="form-check-input" type="checkbox" role="switch" id="prRowConform-{{ $idx }}" wire:model="findingRows.{{ $idx }}.is_conform">
                                                                                                        <label class="form-check-label ops-sub" for="prRowConform-{{ $idx }}">{{ !empty($findingRows[$idx]['is_conform']) ? 'Sim' : 'Não' }}</label>
                                                                                                    </div>
                                                                                                </td>
                                                                                                <td>
                                                                                                    <label class="visually-hidden" for="prRowNote-{{ $idx }}">Observação</label>
                                                                                                    <textarea id="prRowNote-{{ $idx }}" class="form-control form-control-sm" rows="1" wire:model.defer="findingRows.{{ $idx }}.note" placeholder="Observação"></textarea>
                                                                                                </td>
                                                                                                <td>
                                                                                                    <div class="pr-group-actions">
                                                                                                        <button type="button" class="btn btn-outline-primary btn-sm pr-icon-btn" wire:click="requestDuplicateFindingRow({{ $idx }})" title="Copiar o item para outra ref" aria-label="Duplicar item">
                                                                                                            <i class="ri-file-copy-line" aria-hidden="true"></i>
                                                                                                        </button>
                                                                                                        <button type="button" class="btn btn-outline-danger btn-sm pr-icon-btn" wire:click="removeFindingRow({{ $idx }})" title="Remover o item" aria-label="Remover item">
                                                                                                            <i class="ri-delete-bin-line" aria-hidden="true"></i>
                                                                                                        </button>
                                                                                                    </div>
                                                                                                </td>
                                                                                            </tr>
                                                                                        @endforeach
                                                                                    @endforeach
                                                                                </tbody>
                                                                            </table>
                                                                        @endif
                                                                    </div>
                                                                @endforeach
                                                            @endif
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @empty
                                            <div class="pr-empty">
                                                @if ($selectedPointFilter !== '')
                                                    Nenhum apontamento na ref {{ $selectedPointFilter }}.
                                                @else
                                                    Nenhum apontamento ainda. Sem pendências, aprove ou finalize a análise.
                                                @endif
                                            </div>
                                        @endforelse
                                    </div>
                                </section>

                                <section class="pr-card" aria-labelledby="prNoteTitle">
                                    <div class="pr-card-head">
                                        <i class="ri-quill-pen-line" aria-hidden="true"></i>
                                        <h6 class="pr-card-title" id="prNoteTitle">Parecer técnico</h6>
                                        <span class="pr-card-aside ops-sub">Obrigatório para aprovar com ressalvas</span>
                                    </div>
                                    <div class="pr-card-body">
                                        <label class="visually-hidden" for="prAnalystNote">Parecer técnico</label>
                                        <textarea id="prAnalystNote" class="form-control @error('analystNote') is-invalid @enderror" rows="4" wire:model.defer="analystNote"
                                            placeholder="Explique as ressalvas ou o motivo da reprovação. O desenhista vê este texto."></textarea>
                                        @error('analystNote')
                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </section>
                            </div>
                        </div>
                    @else
                        <div class="pr-loading">
                            <div class="spinner-border text-primary mb-3" role="status" aria-hidden="true"></div>
                            <div>Carregando a análise…</div>
                        </div>
                    @endif
                </div>

                <div class="modal-footer">
                    <div class="pr-footer-side">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Fechar</button>
                        <button type="button" class="btn btn-outline-primary" wire:click="saveDraftManually" wire:loading.attr="disabled" wire:target="saveDraftManually" @disabled(!$ctx || !$ctx['pending'])>
                            <i class="ri-save-3-line" aria-hidden="true"></i> Salvar rascunho
                        </button>
                    </div>

                    @if ($ctx && $ctx['pending'])
                        <div class="pr-footer-side">
                            @if ($confirmingFinalize)
                                <div class="pr-confirm" role="alert">
                                    <span>Concluir <strong>sem aprovar nem reprovar</strong>? A produção segue finalizada, sem liberação no SAP.</span>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="cancelFinalize">Cancelar</button>
                                    <button type="button" class="btn btn-dark btn-sm" wire:click="finalizeReview" wire:loading.attr="disabled" wire:target="finalizeReview"><i class="ri-flag-line" aria-hidden="true"></i> Sim, finalizar</button>
                                </div>
                            @else
                                <div @class(['pr-sap', 'is-invalid' => $errors->has('requiresSapRelease')]) title="Obrigatório para aprovar: a produção é liberada para finalização no SAP?">
                                    <span class="pr-sap-label">Liberar no SAP?</span>
                                    <x-ops.segmented name="prSapRelease" label="Precisa liberar no SAP" wire:model.defer="requiresSapRelease" :options="['SIM' => 'Sim', 'NAO' => 'Não']" />
                                </div>
                                @error('requiresSapRelease')
                                    <span class="ops-sub text-danger">Escolha se libera no SAP</span>
                                @enderror
                                <button type="button" class="btn btn-outline-dark" wire:click="askFinalize">
                                    <i class="ri-flag-line" aria-hidden="true"></i> Finalizar
                                </button>
                                <button type="button" class="btn btn-danger" wire:click="reject" wire:loading.attr="disabled" wire:target="reject" title="Reprova com os apontamentos pendentes">
                                    <i class="ri-close-circle-line" aria-hidden="true"></i> Reprovar
                                </button>
                                <button type="button" class="btn btn-outline-success" wire:click="approveWithRemarks" wire:loading.attr="disabled" wire:target="approveWithRemarks" title="Aprova com o parecer técnico como ressalva">
                                    <i class="ri-checkbox-circle-line" aria-hidden="true"></i> Aprovar com ressalvas
                                </button>
                                <button type="button" class="btn btn-success" wire:click="approve" wire:loading.attr="disabled" wire:target="approve">
                                    <i class="ri-checkbox-circle-fill" aria-hidden="true"></i> Aprovar
                                </button>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
