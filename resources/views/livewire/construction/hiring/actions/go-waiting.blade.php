{{-- Modal "Retorno interno" da Lista de Contratação. Padrão ops-modal, aberto por estado. --}}
<div>
    @if ($open)
        <x-ops.modal title="Retorno interno" eyebrow="Contratação · Lista de contratação" close="close" size="modal-xl">
            <p class="ops-modal-note">As obras marcadas vão para retorno interno no serviço escolhido e ficam em "Aguardando retorno interno" até a Contratação decidir. Se a obra já teve atividade nesse serviço, ela volta para o mesmo usuário.</p>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold text-uppercase small" for="goWaitingCategory">Motivo</label>
                    <select id="goWaitingCategory" class="form-select @error('category') is-invalid @enderror" wire:model.defer="category">
                        <option value="">Escolha o motivo…</option>
                        @foreach ($categories as $option)
                            <option value="{{ $option->value }}">{{ $option->info }}</option>
                        @endforeach
                    </select>
                    @error('category') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold text-uppercase small" for="goWaitingService">Serviço que resolve</label>
                    <select id="goWaitingService" class="form-select @error('service_s') is-invalid @enderror" wire:model="service_s">
                        <option value="">Escolha o serviço…</option>
                        @foreach ($services as $serv)
                            <option value="{{ $serv->uuid }}">{{ $serv->service }}</option>
                        @endforeach
                    </select>
                    @error('service_s') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold text-uppercase small" for="goWaitingComment">Mensagem</label>
                    <textarea id="goWaitingComment" class="form-control @error('comment') is-invalid @enderror" rows="4" wire:model.defer="comment" placeholder="Descreva o que precisa ser resolvido"></textarea>
                    @error('comment') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>

            <div class="ops-table-wrap">
                <table class="table mp-table ops-table align-middle mb-0">
                    <colgroup>
                        <col style="width: 140px">
                        <col style="width: 140px">
                        <col>
                        <col style="width: 25%">
                        <col style="width: 110px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Nota/OV</th>
                            <th>Rubrica</th>
                            <th class="is-left">Município</th>
                            <th class="is-left">Última atividade no serviço</th>
                            <th><span class="visually-hidden">Tirar</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($notes as $note)
                            @php $prod = $last->get($note->id); @endphp
                            <tr wire:key="go-waiting-{{ $note->id }}">
                                <td><x-ops.note :note="$note->note" /></td>
                                <td>{{ $note->rubrica ?: '—' }}</td>
                                <td class="is-left">{{ $note->lexp ?: '—' }}</td>
                                <td class="is-left">
                                    @if (!$service_s)
                                        <span class="ops-empty">Escolha o serviço</span>
                                    @elseif ($prod)
                                        <span class="d-block text-truncate">{{ $prod->User?->name ?? 'Desconhecido' }}</span>
                                        <span class="ops-sub">{{ $prod->completed_at ? 'concluída em ' . $prod->completed_at->format('d/m/Y') : 'sem conclusão' }}</span>
                                    @else
                                        <span class="ops-empty">Sem atividade anterior: o RI fica aguardando atribuição</span>
                                    @endif
                                </td>
                                <td><button type="button" class="btn btn-outline-danger btn-sm ops-action" wire:click="removeNote({{ $note->id }})"><i class="ri-close-line" aria-hidden="true"></i> Tirar</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="close">Cancelar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="send" wire:loading.attr="disabled" wire:target="send"
                    data-confirm="As {{ count($notes) }} obra(s) vão para retorno interno no serviço escolhido." data-confirm-title="Abrir retorno interno?" data-confirm-ok="Sim, enviar">
                    <i class="ri-arrow-go-back-line" aria-hidden="true"></i> Enviar para retorno interno
                </button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
