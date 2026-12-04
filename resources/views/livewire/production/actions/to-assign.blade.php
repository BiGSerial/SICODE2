{{-- Atribuir responsável (uma atividade ou várias), no padrão ops-modal (docs/PADRAO_LISTAS_OPERACIONAIS.md §11). Regras em ToAssign. --}}
<div>
    @if ($open)
        @php
            $first    = $productions->first();
            $service  = $first?->service?->service;
            $eligible = $split['eligible'];
            $excluded = $split['excluded'];
            $target   = $users->firstWhere('id', $userSelected);
            $count    = $eligible->count();
        @endphp

        <x-ops.modal :title="$mass ? 'Atribuir ' . $productions->count() . ' atividades' : 'Nota ' . ($first?->note?->note ?? '')"
            :eyebrow="'Atribuir responsável' . ($service ? ' · ' . $service : '')" close="close" size="{{ $mass ? 'modal-lg' : '' }}">

            @if ($mass)
                <div @class(['ops-modal-note', 'tone-amber' => $excluded->isNotEmpty()])>
                    <strong>{{ $count }}</strong> de {{ $productions->count() }} {{ $productions->count() === 1 ? 'selecionada vai' : 'selecionadas vão' }} para o responsável escolhido.
                    @if ($excluded->isNotEmpty())
                        <strong>{{ $excluded->count() }}</strong> {{ $excluded->count() === 1 ? 'fica' : 'ficam' }} de fora (motivo na lista).
                    @endif
                    Cada atividade mantém o próprio Retorno Interno.
                </div>

                <div class="ops-modal-card mb-3">
                    <div class="ops-modal-card-head tone-blue"><i class="ri-list-check-2" aria-hidden="true"></i> Atividades selecionadas</div>
                    @if ($productions->count() > 5)
                        <div class="ops-modal-meta">
                            <x-ops.search wire:model.live.debounce.400ms="rowSearch" placeholder="Buscar nota na lista" label="Buscar nota na lista de selecionadas" inputmode="numeric" />
                        </div>
                    @endif
                    <div class="table-responsive ops-modal-scroll">
                        <table class="table table-sm align-middle mb-0 ops-table">
                            <colgroup>
                                <col style="width: 130px"><col><col style="width: 130px"><col style="width: 150px">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>Nota</th>
                                    <th class="is-left">Responsável atual</th>
                                    <th>Status</th>
                                    <th>Na atribuição</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php($visible = $this->visibleRows($productions))
                                @forelse ($visible->take(\App\Http\Livewire\Production\Actions\ToAssign::LIST_LIMIT) as $production)
                                    @php($reason = $this->exclusionReason($production))
                                    <tr wire:key="assign-row-{{ $production->id }}">
                                        <td><span class="ops-note">{{ $production->note?->note ?? '—' }}</span></td>
                                        <td class="is-left">
                                            <span class="d-block text-truncate">{{ $production->user?->name ?? '—' }}</span>
                                            @if ($production->company)<span class="ops-sub text-truncate">{{ $production->company->name }}</span>@endif
                                        </td>
                                        <td><x-ops.badge sm :tone="\App\Support\Ops\Tone::forProductionStatus($production->status)" :label="$this->statusLabel($production)" /></td>
                                        <td>
                                            @if ($reason)
                                                <x-ops.badge sm tone="muted" icon="ri-close-circle-line" :label="'Fica de fora: ' . mb_strtolower($reason)" />
                                            @else
                                                <x-ops.badge sm tone="green" icon="ri-check-line" label="Vai ser atribuída" />
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-muted">Nenhuma nota selecionada com "{{ $rowSearch }}".</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if ($visible->count() > \App\Http\Livewire\Production\Actions\ToAssign::LIST_LIMIT)
                        <div class="ops-modal-meta">E mais {{ $visible->count() - \App\Http\Livewire\Production\Actions\ToAssign::LIST_LIMIT }} atividade(s); use a busca para achar uma nota. Todas contam no resumo acima.</div>
                    @endif
                </div>
            @elseif ($first)
                <div class="ops-modal-card mb-3">
                    <div class="ops-modal-card-head tone-blue"><i class="ri-file-list-3-line" aria-hidden="true"></i> Nota {{ $first->note?->note }}</div>
                    <div class="ops-modal-meta">
                        <span><i class="ri-map-pin-line" aria-hidden="true"></i>Município: <strong>{{ $first->note?->lexp ?: '—' }}</strong></span>
                        <span><i class="ri-price-tag-3-line" aria-hidden="true"></i>Rubrica: <strong>{{ $first->note?->rubrica ?: '—' }}</strong></span>
                        <span><i class="ri-file-text-line" aria-hidden="true"></i>Descrição: <strong>{{ $first->note?->material ?: '—' }}</strong></span>
                        <span><i class="ri-community-line" aria-hidden="true"></i>Grupo 4: <strong>{{ $first->note?->group4 ?: '—' }}</strong></span>
                        <span><i class="ri-user-line" aria-hidden="true"></i>Responsável atual: <strong>{{ $first->user?->name ?? '—' }}</strong> · {{ $this->statusLabel($first) }}</span>
                    </div>
                </div>
            @endif

            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="assign-company">Empresa</label>
                    <select id="assign-company" class="form-select form-select-sm" wire:model.live="companySelected">
                        <option value="">Escolha a empresa</option>
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}">{{ $company->name }}</option>
                        @endforeach
                    </select>
                    @error('companySelected')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="assign-user">Responsável</label>
                    @if ($companySelected)
                        <div class="mb-2">
                            <x-ops.search wire:model.live.debounce.400ms="userSearch" placeholder="Buscar responsável pelo nome" label="Buscar responsável pelo nome" />
                        </div>
                    @endif
                    <select id="assign-user" class="form-select form-select-sm" wire:model.live="userSelected" @disabled(!$companySelected)>
                        <option value="">{{ $companySelected ? ($users->isEmpty() ? ($userSearch !== '' ? 'Ninguém com "' . $userSearch . '"' : 'Nenhum usuário desta empresa habilitado na atividade') : 'Escolha o responsável (' . $users->count() . ')') : 'Escolha a empresa primeiro' }}</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                    @error('userSelected')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>
            </div>

            @if (!$mass)
                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" wire:model="ri" id="assign-ri">
                    <label class="form-check-label" for="assign-ri">Retorno Interno</label>
                </div>
            @elseif ($split['paused'] > 0)
                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" wire:model.live="includePaused" id="assign-paused">
                    <label class="form-check-label" for="assign-paused">{{ $split['paused'] === 1 ? 'Incluir a que está em pausa' : 'Incluir as ' . $split['paused'] . ' em pausa' }} (troca o responsável mesmo assim)</label>
                </div>
            @endif

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="close">Fechar</button>
                <button type="button" class="btn btn-primary btn-sm" wire:click="assign" wire:loading.attr="disabled" wire:target="assign" @disabled(!$count)
                    @if ($target) data-confirm="{{ $mass ? 'Atribuir ' . $count . ' atividade(s) a <strong>' . e($target->name) . '</strong>?' : 'Atribuir a nota <strong>' . e($first?->note?->note) . '</strong> a <strong>' . e($target->name) . '</strong>?' }}" data-confirm-title="Atribuir" data-confirm-ok="Atribuir" @endif>
                    <i class="ri-user-add-line" aria-hidden="true"></i> {{ $mass ? 'Atribuir ' . $count : 'Atribuir' }}
                </button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
