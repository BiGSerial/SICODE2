{{-- "Abrir RI" de qualquer atividade (modal global; docs/ri/PLANO_RI.md). --}}
<div>
    @if ($production)
        <x-ops.modal tour="ri-pedir" close="close" :eyebrow="'Retorno interno · ' . $production->Service?->service" :title="'Nota/OV ' . $production->Note?->note" size="modal-lg">
            <div class="ops-modal-note">
                O RI vai para quem atendeu a Nota/OV na atividade escolhida (ou para o despacho dela). Sua atividade fica
                <strong>pausada</strong> até a entrega; depois você confere, valida e continua.
            </div>

            <label class="form-label text-uppercase small fw-bold" for="ri-req-service">Devolver para</label>
            <select data-tour="pedir.destino" id="ri-req-service" class="form-select mb-3 @error('service_s') is-invalid @enderror" wire:model.live="service_s">
                @if ($targets->count() !== 1)
                    <option value="">Escolha a atividade…</option>
                @endif
                @foreach ($targets as $target)
                    <option value="{{ $target->uuid }}">{{ $target->service }}</option>
                @endforeach
            </select>
            @error('service_s') <div class="text-danger small mb-3">{{ $message }}</div> @enderror

            <x-ri.category-picker data-tour="pedir.categoria" class="mb-3" :categories="$this->riCategories" :subcategories="$this->riSubcategories" />

            <label class="form-label text-uppercase small fw-bold" for="ri-req-msg">O que precisa ser corrigido</label>
            <textarea data-tour="pedir.texto" id="ri-req-msg" rows="4" maxlength="5000" class="form-control @error('message') is-invalid @enderror" wire:model="message" placeholder="Descreva o que está errado ou faltando…"></textarea>
            @error('message') <div class="text-danger small mt-1">{{ $message }}</div> @enderror

            <label class="form-label text-uppercase small fw-bold mt-3" for="ri-req-files">Anexos</label>
            <input id="ri-req-files" type="file" multiple class="form-control form-control-sm" wire:model.live="attachments">
            @error('attachments') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
            @error('attachments.*') <div class="text-danger small mt-1">{{ $message }}</div> @enderror

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="close">Fechar</button>
                <button type="button" class="btn btn-primary" wire:click="submit" wire:loading.attr="disabled"><i class="ri-send-plane-line" aria-hidden="true"></i> Abrir RI</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
