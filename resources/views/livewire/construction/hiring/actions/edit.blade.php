{{-- Modal de edição/recontratação da Contratação (padrão .ops-modal, docs/PADRAO_LISTAS_OPERACIONAIS.md §11). Aberto por
     "À contratar" e "Obras contratadas" (eventos edit_hiring / edit_hiring_bulk). Confirmação no SweetAlert2 (data-confirm). --}}
<div>
    <div wire:ignore.self class="modal fade ops-modal" id="modal_edit_hiring" tabindex="-1" aria-labelledby="modalEditHiringTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content closure-dash ops-list">
                <div class="modal-header">
                    <div>
                        @if ($isBulk)
                            <span class="modal-eyebrow">Contratação · edição em massa</span>
                            <h5 class="modal-title" id="modalEditHiringTitle">{{ count($ids) }} {{ count($ids) === 1 ? 'viabilidade selecionada' : 'viabilidades selecionadas' }}</h5>
                        @elseif ($viability)
                            <span class="modal-eyebrow">Contratação · editar viabilidade</span>
                            <h5 class="modal-title" id="modalEditHiringTitle">Nota/OV {{ $viability->Note?->note ?? '—' }}</h5>
                        @else
                            <span class="modal-eyebrow">Contratação</span>
                            <h5 class="modal-title" id="modalEditHiringTitle">Editar viabilidade</h5>
                        @endif
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>

                <div class="modal-body">
                    @if (!$isBulk && $viability)
                        <div class="ops-modal-card mb-3">
                            <div class="ops-modal-card-head tone-teal"><i class="ri-file-list-3-line" aria-hidden="true"></i> Dados da nota</div>
                            <div class="ops-modal-meta">
                                <div><i class="ri-hashtag" aria-hidden="true"></i>Nota/OV <strong>{{ $viability->Note?->note ?? '—' }}</strong> · status SAP <strong>{{ $viability->Note?->nstats ?: '—' }}</strong></div>
                                <div><i class="ri-information-line" aria-hidden="true"></i>Situação <strong>{{ $viability->Note?->status ?: '—' }}</strong></div>
                                <div><i class="ri-map-pin-line" aria-hidden="true"></i>Município <strong>{{ $viability->Note?->lexp ?: '—' }}</strong> · rubrica <strong>{{ $viability->Note?->rubrica ?: '—' }}</strong></div>
                                <div><i class="ri-archive-line" aria-hidden="true"></i>Material <strong>{{ $viability->Note?->material ?: '—' }}</strong></div>
                                <div><i class="ri-building-4-line" aria-hidden="true"></i>Parceira atual <strong>{{ $viability->Company?->name ?? '—' }}</strong></div>
                                <div><i class="ri-user-settings-line" aria-hidden="true"></i>Responsável atual <strong>{{ $viability->Engineer ? $viability->Engineer->name . ' (' . $viability->Engineer->email . ')' : '—' }}</strong></div>
                            </div>
                        </div>
                    @endif

                    <label class="form-label">Ação</label>
                    <div class="mb-2">
                        <x-ops.segmented name="hiringEditAction" label="Ação da viabilidade" wire:model.live="newsend" :options="['0' => 'Alterar destino', '1' => 'Recontratação']" />
                    </div>
                    <p class="ops-modal-note">
                        @if ($newsend)
                            Recontratação: cria um novo envio para a parceira, com prazo reiniciado. A viabilidade anterior e o histórico ficam sem alteração.
                        @else
                            Alterar destino: troca a parceira e o responsável da viabilidade aberta. Viabilidade já concluída só muda por Recontratação.
                        @endif
                        @if ($isBulk)
                            Todas as selecionadas recebem a mesma parceira e o mesmo responsável.
                        @endif
                    </p>

                    <div class="row g-3">
                        <div class="col-12 col-lg-6">
                            <label class="form-label" for="hiringEditCompany">Parceira</label>
                            <select id="hiringEditCompany" class="form-select form-select-sm @error('companyS') is-invalid @enderror" wire:model.live="companyS">
                                <option value="">—</option>
                                @foreach ($companies as $company)
                                    <option value="{{ $company->id }}">{{ $company->name }}</option>
                                @endforeach
                            </select>
                            @error('companyS')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-12 col-lg-6">
                            <label class="form-label" for="hiringEditUser">Responsável</label>
                            <select id="hiringEditUser" class="form-select form-select-sm @error('user_s') is-invalid @enderror" wire:model.live="user_s">
                                <option value="">—</option>
                                @foreach ($users as $user)
                                    <option value="{{ $user->id }}">{{ $user->name }}</option>
                                @endforeach
                            </select>
                            @error('user_s')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary" wire:click="alter_viability" wire:loading.attr="disabled" wire:target="alter_viability"
                        data-confirm="{{ $this->confirmHtml }}"
                        data-confirm-title="{{ $newsend ? ($isBulk ? 'Recontratar as selecionadas?' : 'Recontratar a viabilidade?') : ($isBulk ? 'Alterar as selecionadas?' : 'Alterar a viabilidade?') }}"
                        data-confirm-ok="{{ $newsend ? 'Sim, recontratar' : 'Sim, alterar' }}">
                        @if ($newsend)
                            <i class="ri-repeat-line" aria-hidden="true"></i> {{ $isBulk ? 'Recontratar selecionadas' : 'Recontratar' }}
                        @else
                            <i class="ri-save-3-line" aria-hidden="true"></i> {{ $isBulk ? 'Alterar selecionadas' : 'Salvar alteração' }}
                        @endif
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
