<div>
    @if ($order)
        <x-ops.modal tour="enc-antecipar" title="Despachar para antecipar" :eyebrow="'Nota ' . ($order->Note?->note ?? '—') . ' · Ordem ' . $order->ordem" close="close" size="modal-lg">
            <p class="ops-sub mb-3">Vira um RI do Encerramento, já na pilha do usuário escolhido. A Ordem não fica travada: quem a assumir no Encerramento acompanha e valida a entrega.</p>
            <div class="row g-2 mb-3" data-tour="antecipar.quem">
                <div class="col-md-6">
                    <label class="form-label text-uppercase small fw-bold" for="ahead-company">Empresa <span class="text-danger">*</span></label>
                    <select id="ahead-company" class="form-select" wire:model="companyId">
                        <option value="">{{ $companies->isEmpty() ? 'Nenhum usuário atende a atividade' : 'Selecione…' }}</option>
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}">{{ $company->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label text-uppercase small fw-bold" for="ahead-user">Quem vai resolver <span class="text-danger">*</span></label>
                    <select id="ahead-user" class="form-select @error('userId') is-invalid @enderror" wire:model.defer="userId" @disabled($companyId === '')>
                        <option value="">{{ $companyId === '' ? 'Escolha a empresa primeiro…' : 'Selecione…' }}</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                    @error('userId') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
            <x-ri.category-picker data-tour="antecipar.categoria" class="mb-3" :categories="$this->riCategories" :subcategories="$this->riSubcategories" />
            <label class="form-label text-uppercase small fw-bold" for="ahead-message">O que precisa ser resolvido <span class="text-danger">*</span></label>
            <textarea data-tour="antecipar.texto" id="ahead-message" rows="4" maxlength="2000" class="form-control @error('message') is-invalid @enderror" wire:model.defer="message"></textarea>
            @error('message') <div class="invalid-feedback">{{ $message }}</div> @enderror
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="close">Cancelar</button>
                <button type="button" class="btn btn-primary" wire:click="submit" wire:loading.attr="disabled" wire:target="submit"><i class="ri-send-plane-line" aria-hidden="true"></i> Despachar</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
