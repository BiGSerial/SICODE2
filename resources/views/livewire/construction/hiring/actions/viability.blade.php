{{-- Modal "Enviar para viabilidade" da Lista de Contratação (padrão .ops-modal, docs/PADRAO_LISTAS_OPERACIONAIS.md §11).
     Aberto por estado (`$open`); a confirmação do envio é do SweetAlert2 (`data-confirm`). Uma raiz só. --}}
<div>
    @if ($open)
        <x-ops.modal title="Enviar para viabilidade" eyebrow="Contratação de obras" close="closeAll" size="modal-xl">
            <p class="ops-modal-note">
                Escolha a empreiteira e o responsável que vão receber as obras. <strong>Contratar</strong> já marca a obra como contratada;
                <strong>Reter</strong> grava a viabilidade sem enviar (fica só visível para a parceira). Obras sem arquivo de projeto podem receber os projetos aqui.
            </p>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold text-uppercase small" for="viabCompany">Empreiteira</label>
                    <select id="viabCompany" class="form-select @error('company_id') is-invalid @enderror" wire:model.live="company_id">
                        <option value="">Selecione…</option>
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}">{{ $company->name }}</option>
                        @endforeach
                    </select>
                    @error('company_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold text-uppercase small" for="viabResponsible">Responsável</label>
                    <select id="viabResponsible" class="form-select @error('responsible_id') is-invalid @enderror" wire:model.live="responsible_id" @disabled(!$company_id)>
                        <option value="">{{ $company_id ? 'Selecione…' : 'Escolha a empreiteira primeiro' }}</option>
                        @foreach ($responsibles as $responsible)
                            <option value="{{ $responsible->id }}">{{ $responsible->name }}</option>
                        @endforeach
                    </select>
                    @error('responsible_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <div class="ops-table-wrap">
                <table class="table mp-table ops-table align-middle mb-0">
                    <colgroup>
                        <col style="width: 90px">
                        <col style="width: 80px">
                        <col style="width: 120px">
                        <col style="width: 120px">
                        <col style="width: 120px">
                        <col style="width: 150px">
                        <col>
                        <col style="width: 110px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th title="Marca a obra como contratada já no envio">Contratar</th>
                            <th title="Grava a viabilidade sem enviar à parceira">Reter</th>
                            <th>Nota/OV</th>
                            <th>Ordens</th>
                            <th>Rubrica</th>
                            <th class="is-left">Município</th>
                            <th class="is-left">Projetos</th>
                            <th><span class="visually-hidden">Ação</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($notes as $note)
                            <tr wire:key="viab-note-{{ $note->id }}">
                                <td><input type="checkbox" class="form-check-input" wire:model="choices.{{ $note->id }}.contratar" aria-label="Contratar a nota {{ $note->note }}"></td>
                                <td><input type="checkbox" class="form-check-input" wire:model="choices.{{ $note->id }}.reter" aria-label="Reter a nota {{ $note->note }}"></td>
                                <td><x-ops.note :note="$note->note" /></td>
                                <td>
                                    @forelse ($note->orders as $order)
                                        <div>{{ $order->ordem }}</div>
                                    @empty
                                        <x-ops.badge sm tone="red" label="Sem ordem aberta" hint="A obra precisa de ordem aberta para ir à viabilidade" />
                                    @endforelse
                                </td>
                                <td>{{ $note->rubrica ?: '—' }}</td>
                                <td class="is-left">{{ $note->lexp ?: '—' }}</td>
                                <td class="is-left">
                                    @if ($note->files->isNotEmpty())
                                        @foreach ($note->files as $file)
                                            <div class="text-truncate" title="{{ $file->file_name }}">{{ $file->file_name }}</div>
                                        @endforeach
                                    @else
                                        @foreach ($uploads[$note->id] ?? [] as $index => $upload)
                                            <div class="d-flex align-items-center gap-1" wire:key="viab-up-{{ $note->id }}-{{ $index }}">
                                                <span class="text-truncate" title="{{ $upload->getClientOriginalName() }}">{{ $upload->getClientOriginalName() }}</span>
                                                <button type="button" class="btn btn-link btn-sm p-0" wire:click="removeNoteUpload({{ $note->id }}, {{ $index }})" aria-label="Remover o arquivo">
                                                    <i class="ri-close-line" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        @endforeach
                                        <input type="file" class="form-control form-control-sm @error('uploads.' . $note->id . '.*') is-invalid @enderror"
                                            wire:model.live="uploads.{{ $note->id }}" multiple aria-label="Projetos da nota {{ $note->note }}">
                                        <div class="form-text">Projeto (vira PROJETO_DESE_{{ $note->note }}…).</div>
                                        @foreach ($errors->get('uploads.' . $note->id . '.*') as $messages)
                                            @foreach ((array) $messages as $message)
                                                <div class="invalid-feedback d-block">{{ $message }}</div>
                                            @endforeach
                                        @endforeach
                                    @endif
                                </td>
                                <td>
                                    <button type="button" class="btn btn-outline-danger btn-sm" wire:click="removeViability({{ $note->id }})">
                                        <i class="ri-delete-bin-line" aria-hidden="true"></i> Remover
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="closeAll">Fechar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="toViability" wire:loading.attr="disabled" wire:target="toViability,uploads"
                    @disabled(!$company_id || !$responsible_id)
                    data-confirm="Enviar <strong>{{ count($noteIds) }}</strong> {{ count($noteIds) === 1 ? 'obra' : 'obras' }} para <strong>{{ e($companyName) }}</strong>?<br>Responsável: <strong>{{ e($responsibleName) }}</strong>"
                    data-confirm-title="Enviar para viabilidade?" data-confirm-ok="Sim, enviar">
                    <i class="ri-send-plane-line" aria-hidden="true"></i> Enviar para viabilidade
                </button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
