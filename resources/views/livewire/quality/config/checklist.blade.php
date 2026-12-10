@php
    $tone = fn (?string $severity) => $severity === 'Grave' ? 'red' : 'amber';
    $fmt  = fn (int $n) => number_format($n, 0, ',', '.');
@endphp

{{-- CHECKLIST EDP (Qualidade → Configuração). Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md. --}}
<div class="closure-dash my-panel ops-list quality-config">

    <x-ops.hero eyebrow="Qualidade · Configuração" :title="'Checklist EDP'"
        :subtitle="$template->name . ' · versão ' . $template->version . '. O N1 responde no preenchimento e o N2 confere na revisão. Mudanças valem para os próximos checklists; os já abertos mantêm os itens de quando foram criados.'">
        <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="create"><i class="ri-add-line" aria-hidden="true"></i> Novo item</button>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Resumo do checklist">
        <x-ops.stat tone="teal" icon="ri-list-check-2" label="Itens ativos" :value="$fmt($stats['active'])" :active="$status === 'active' && !$this->hasCriteria()" wire:click="clearFilters" />
        <x-ops.stat tone="red" icon="ri-error-warning-line" label="Graves para o N1" :value="$fmt($stats['graveN1'])" title="Itens ativos que o N1 vê como Grave ao preencher" />
        <x-ops.stat tone="red" icon="ri-shield-check-line" label="Graves para o N2" :value="$fmt($stats['graveN2'])" title="Itens ativos que o N2 vê como Grave ao revisar" />
        <x-ops.stat tone="muted" icon="ri-eye-off-line" label="Inativos" :value="$fmt($stats['inactive'])" :active="$status === 'inactive'" wire:click="$set('status', 'inactive')" title="Itens que não entram nos próximos checklists" />
    </section>

    <section class="ops-toolbar" aria-label="Filtros do checklist">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.debounce.500ms="search" placeholder="Buscar por código ou pergunta…" label="Buscar item" />

            <select class="form-select form-select-sm quality-config-select" wire:model="section" aria-label="Seção">
                <option value="">Todas as seções</option>
                @foreach ($template->Sections as $option)
                    <option value="{{ $option->id }}">{{ $option->name }}</option>
                @endforeach
            </select>

            <x-ops.segmented name="checklistStatus" label="Situação" wire:model="status" :options="['active' => 'Ativos', 'inactive' => 'Inativos', 'all' => 'Todos']" />

            <span class="ops-toolbar-spacer"></span>

            @if ($this->hasCriteria())
                <button type="button" class="ops-chips-clear" wire:click="clearFilters"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>
    </section>

    @forelse ($sections as $block)
        <section class="mp-panel mb-3" aria-label="{{ $block['section']->name }}" wire:key="sec-{{ $block['section']->id }}">
            <div class="mp-panel-head">
                <div>
                    <h2 class="mp-panel-title">{{ $block['section']->name }}</h2>
                    <div class="mp-panel-sub">
                        @if ($block['rows']->count() !== $block['total']) {{ $block['rows']->count() }} de @endif{{ $block['total'] }} {{ $block['total'] === 1 ? 'item' : 'itens' }}
                    </div>
                </div>
                <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click="create({{ $block['section']->id }})"><i class="ri-add-line" aria-hidden="true"></i> Item nesta seção</button>
            </div>

            @if ($block['rows']->isEmpty())
                <x-closure.empty-state icon="ri-list-check-2" title="Nenhum item nesta seção" text="Use “Item nesta seção” para cadastrar." />
            @else
                <div class="table-responsive">
                    <table class="table mp-table align-middle mb-0">
                        <colgroup>
                            <col style="width: 110px">
                            <col>
                            <col style="width: 150px">
                            <col style="width: 150px">
                            <col style="width: 110px">
                            <col style="width: 110px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Pergunta</th>
                                <th title="Gravidade que o N1 vê ao preencher o checklist">Gravidade N1</th>
                                <th title="Gravidade que o N2 vê ao revisar o checklist">Gravidade N2</th>
                                <th>Ativo</th>
                                <th><span class="visually-hidden">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($block['rows'] as $item)
                                <tr wire:key="item-{{ $item->id }}" @class(['quality-config-off' => !$item->active])>
                                    <td><x-ops.badge sm mono tone="teal" :label="$item->code" /></td>
                                    <td class="quality-config-question">{{ $item->question }}</td>
                                    <td><x-ops.badge :tone="$tone($item->severity_sp)" :label="$item->severity_sp" /></td>
                                    <td><x-ops.badge :tone="$tone($item->severity_qa)" :label="$item->severity_qa" /></td>
                                    <td>
                                        <span class="form-check form-switch quality-config-switch mb-0" title="{{ $item->active ? 'Ativo: entra nos próximos checklists. Clique para desativar.' : 'Inativo. Clique para ativar.' }}">
                                            <input class="form-check-input" type="checkbox" role="switch" @checked($item->active) wire:click="toggleActive({{ $item->id }})" aria-label="Ativo: {{ $item->code }}">
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click="edit({{ $item->id }})"><i class="ri-edit-2-line" aria-hidden="true"></i> Editar</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @empty
        <section class="mp-panel">
            <x-closure.empty-state icon="ri-search-line" title="Nenhum item com esses filtros" text="Ajuste ou limpe os filtros para ver os itens." />
        </section>
    @endforelse

    @if ($editing)
        <x-ops.modal eyebrow="Checklist EDP" :title="$editId ? 'Editar ' . ($form['code'] ?? 'item') : 'Novo item'" close="close" size="modal-lg">
            <p class="ops-modal-note">Vale para os próximos checklists. Os que já foram abertos continuam com a pergunta e a gravidade de quando foram criados.</p>

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label text-uppercase small fw-bold" for="chk-section">Seção</label>
                    <select id="chk-section" class="form-select @error('form.section') is-invalid @enderror" wire:model.defer="form.section">
                        @foreach ($template->Sections as $option)
                            <option value="{{ $option->id }}">{{ $option->name }}</option>
                        @endforeach
                    </select>
                    @error('form.section')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label text-uppercase small fw-bold" for="chk-code">Código</label>
                    <input id="chk-code" type="text" maxlength="20" class="form-control @error('form.code') is-invalid @enderror" placeholder="EDP-74" wire:model.defer="form.code">
                    @error('form.code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label text-uppercase small fw-bold" for="chk-order">Posição</label>
                    <input id="chk-order" type="number" min="0" class="form-control" wire:model.defer="form.sort_order" title="Ordem em que o item aparece no checklist">
                </div>
                <div class="col-12">
                    <label class="form-label text-uppercase small fw-bold" for="chk-question">Pergunta</label>
                    <textarea id="chk-question" rows="4" maxlength="5000" class="form-control @error('form.question') is-invalid @enderror" placeholder="O que o N1 deve conferir na obra?" wire:model.defer="form.question"></textarea>
                    @error('form.question')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label text-uppercase small fw-bold d-block">Gravidade para o N1 <span class="quality-hint text-lowercase">ao preencher</span></label>
                    <x-ops.segmented name="chkSeverityN1" label="Gravidade para o N1" wire:model.defer="form.severity_sp" :options="['Grave' => 'Grave', 'Atenção' => 'Atenção']" />
                </div>
                <div class="col-md-6">
                    <label class="form-label text-uppercase small fw-bold d-block">Gravidade para o N2 <span class="quality-hint text-lowercase">ao revisar</span></label>
                    <x-ops.segmented name="chkSeverityN2" label="Gravidade para o N2" wire:model.defer="form.severity_qa" :options="['Grave' => 'Grave', 'Atenção' => 'Atenção']" />
                </div>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="chk-active" wire:model.defer="form.active">
                        <label class="form-check-label" for="chk-active">Ativo <span class="quality-hint">entra nos próximos checklists</span></label>
                    </div>
                </div>
            </div>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="close">Fechar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="save" wire:loading.attr="disabled" wire:target="save"><i class="ri-save-line" aria-hidden="true"></i> Salvar</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
