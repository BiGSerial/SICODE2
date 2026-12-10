{{-- Medição → RI para a Fiscalização (módulo de Retorno Interno, docs/ri/PLANO_RI.md). --}}
<div>
    @if ($production)
        <x-ops.modal close="close" eyebrow="RI para a Fiscalização" :title="'Nota/OV ' . $production->Note?->note" size="modal-lg">
            @if ($active)
                <div class="ops-modal-note">
                    Já existe o <strong>RI #{{ $active->ref->id }}</strong> aberto para esta atividade ({{ $active->effectiveStatus->label() }}).
                    Para pedir mais, complemente o pedido nele.
                </div>
                <a class="btn btn-outline-primary btn-sm" href="{{ route('internal_returns.show', $active->ref->id) }}"><i class="ri-eye-line" aria-hidden="true"></i> Abrir o RI #{{ $active->ref->id }}</a>
            @else
                <div class="ops-modal-note">
                    O RI vai para o fiscal que atendeu a Nota/OV (ou para o despacho da Fiscalização, se ele não estiver ativo), com prazo.
                    Sua atividade fica <strong>pausada aguardando o RI</strong> (conta como parada; o motivo aparece no status). Quando o fiscal
                    entregar, confira e valide: a atividade volta para a sua pilha para continuar.
                </div>

                @if ($types->isNotEmpty())
                    <label class="form-label text-uppercase small fw-bold" for="pay-ri-type">Tipo de solicitação</label>
                    <select id="pay-ri-type" class="form-select mb-3" wire:model.defer="requestTypeId">
                        <option value="">Selecione…</option>
                        @foreach ($types as $type)
                            <option value="{{ $type->id }}">{{ $type->name }}{{ $type->requires_file ? ' (exige anexo)' : '' }}</option>
                        @endforeach
                    </select>
                @endif

                <label class="form-label text-uppercase small fw-bold" for="pay-ri-msg">O que a Fiscalização precisa corrigir</label>
                <textarea id="pay-ri-msg" rows="4" maxlength="5000" class="form-control" wire:model.defer="message" placeholder="Descreva o que está errado ou faltando…"></textarea>

                <label class="form-label text-uppercase small fw-bold mt-3" for="pay-ri-files">Anexos</label>
                <input id="pay-ri-files" type="file" multiple class="form-control form-control-sm" wire:model="attachments">
            @endif

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="close">Fechar</button>
                @if (!$active)
                    <button type="button" class="btn btn-primary" wire:click="submit" wire:loading.attr="disabled"><i class="ri-send-plane-line" aria-hidden="true"></i> Abrir RI</button>
                @endif
            </x-slot>
        </x-ops.modal>
    @endif
</div>
