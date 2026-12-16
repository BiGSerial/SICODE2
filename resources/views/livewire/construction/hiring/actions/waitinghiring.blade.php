{{-- Modal "Enviar para viabilidade" (Aguardando retorno interno da Contratação). Padrão ops-modal, aberto por estado. --}}
<div>
    @if ($open)
        <x-ops.modal title="Enviar para viabilidade" eyebrow="Contratação · Retorno interno resolvido" close="close" size="modal-xl">
            <p class="ops-modal-note">As obras abaixo tiveram o retorno interno resolvido. Escolha a empreiteira e o responsável; o retorno é validado, a espera da Contratação é concluída e a obra segue para a viabilidade com as ordens abertas.</p>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold text-uppercase small" for="hiringViabCompany">Empreiteira</label>
                    <select id="hiringViabCompany" class="form-select @error('company_id') is-invalid @enderror" wire:model="company_id">
                        <option value="">Escolha a empreiteira…</option>
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}">{{ $company->name }}</option>
                        @endforeach
                    </select>
                    @error('company_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold text-uppercase small" for="hiringViabResponsible">Responsável</label>
                    <select id="hiringViabResponsible" class="form-select @error('responsible_id') is-invalid @enderror" wire:model.defer="responsible_id" @disabled(!$company_id)>
                        <option value="">{{ $company_id ? 'Escolha o responsável…' : 'Escolha a empreiteira primeiro' }}</option>
                        @foreach ($responsibles as $responsible)
                            <option value="{{ $responsible->id }}">{{ $responsible->name }}</option>
                        @endforeach
                    </select>
                    @error('responsible_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>

            <div class="ops-table-wrap">
                <table class="table mp-table ops-table align-middle mb-0">
                    <colgroup>
                        <col style="width: 90px">
                        <col style="width: 80px">
                        <col style="width: 130px">
                        <col style="width: 150px">
                        <col>
                        <col style="width: 30%">
                        <col style="width: 110px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th title="Já marca a viabilidade como contratada">Contratar</th>
                            <th title="Cria a viabilidade sem enviar para a parceira">Reter</th>
                            <th>Nota/OV</th>
                            <th>Ordens abertas</th>
                            <th class="is-left">Local</th>
                            <th class="is-left">Projeto</th>
                            <th><span class="visually-hidden">Remover</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $id => $item)
                            @php $waiting = $waitings->get($id); $note = $waiting?->Note; @endphp
                            <tr wire:key="hiring-viab-{{ $id }}">
                                <td><input class="form-check-input" type="checkbox" wire:model.defer="items.{{ $id }}.contratar" aria-label="Contratar a obra {{ $note?->note }}"></td>
                                <td><input class="form-check-input" type="checkbox" wire:model.defer="items.{{ $id }}.reter" aria-label="Reter a obra {{ $note?->note }}"></td>
                                <td>
                                    @if ($waiting)
                                        <x-ops.note :note="$note?->note" />
                                    @else
                                        <x-ops.badge tone="red" label="Saiu da lista" hint="Este retorno não está mais na lista; remova-o do envio" />
                                    @endif
                                </td>
                                <td>
                                    @forelse ($note?->Orders ?? [] as $order)
                                        <div>{{ $order->ordem }}</div>
                                    @empty
                                        <x-ops.badge tone="red" label="Sem ordem aberta" />
                                    @endforelse
                                </td>
                                <td class="is-left">
                                    <span class="d-block text-truncate">{{ $note?->lexp ?: '—' }}</span>
                                    <span class="ops-sub">{{ $note?->rubrica ?: '—' }}</span>
                                </td>
                                <td class="is-left">
                                    @if ($note && $note->Files->isNotEmpty())
                                        @foreach ($note->Files as $file)
                                            <div class="text-truncate" title="{{ $file->file_name }}"><i class="ri-file-line" aria-hidden="true"></i> {{ $file->file_name }}</div>
                                        @endforeach
                                    @else
                                        <input type="file" class="form-control form-control-sm @error('uploads.' . $id . '.*') is-invalid @enderror" wire:model="uploads.{{ $id }}" multiple aria-label="Anexar projeto da obra {{ $note?->note }}">
                                        @error('uploads.' . $id . '.*') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        <span class="ops-sub">Obra sem arquivo de projeto: anexe para enviar junto.</span>
                                    @endif
                                </td>
                                <td>
                                    <button type="button" class="btn btn-outline-danger btn-sm ops-action" wire:click="removeItem({{ $id }})"><i class="ri-close-line" aria-hidden="true"></i> Tirar</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="close">Cancelar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="send" wire:loading.attr="disabled" wire:target="send,uploads"
                    data-confirm="As {{ count($items) }} obra(s) seguem para a viabilidade e saem da espera da Contratação." data-confirm-title="Enviar para viabilidade?" data-confirm-ok="Sim, enviar">
                    <i class="ri-send-plane-line" aria-hidden="true"></i> Enviar para viabilidade
                </button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
