{{-- Empresa nova: só o necessário para existir. Ao salvar, o cadastro completo abre nos contratos (docs/admin/EMPRESAS.md). --}}
<div>
    @if ($open)
        <x-ops.modal title="Nova empresa" eyebrow="Empresas" close="closeCreate" size="modal-lg modal-dialog-scrollable">
            <p class="ops-modal-note">Preencha quem é a empresa. Ao salvar, o cadastro abre em "Contratos e atividades" para você continuar.</p>

            <div class="ops-modal-box">
                <div class="form-check form-switch mb-0">
                    <input wire:model="isBranch" class="form-check-input" type="checkbox" id="isBranch" role="switch">
                    <label class="form-check-label fw-semibold" for="isBranch">É unidade de uma empresa já cadastrada</label>
                </div>
                @if ($isBranch)
                    <div class="mt-3">
                        <label class="form-label" for="parent_id">Matriz</label>
                        <select wire:model="parent_id" id="parent_id" @class(['form-select', 'is-invalid' => $errors->has('parent_id')])>
                            <option value="">Escolha a matriz</option>
                            @foreach ($parentCompanies as $parentCompany)
                                <option value="{{ $parentCompany->id }}">{{ $parentCompany->name }}</option>
                            @endforeach
                        </select>
                        @error('parent_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                @endif
            </div>

            <div class="ops-modal-box">
                <div class="ops-modal-section"><h6>Identificação</h6></div>
                <div class="row g-3">
                    <div class="col-12">
                        <label for="newName" class="form-label">Nome</label>
                        <input wire:model.lazy="name" type="text" @class(['form-control', 'is-invalid' => $errors->has('name')]) id="newName" maxlength="255" autocomplete="off">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-7">
                        <label for="newEmail" class="form-label">E-mail</label>
                        <input wire:model.lazy="email" type="email" @class(['form-control', 'is-invalid' => $errors->has('email')]) id="newEmail" placeholder="contato@empresa.com.br" maxlength="255" autocomplete="off">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-5">
                        <label for="newTelephone" class="form-label">Telefone (opcional)</label>
                        <input wire:model.lazy="telephone" type="text" inputmode="tel" @class(['form-control', 'is-invalid' => $errors->has('telephone')]) id="newTelephone" placeholder="(27) 99999-9999" maxlength="20" autocomplete="off">
                        @error('telephone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>

            <div class="ops-modal-box mb-0">
                <div class="ops-modal-section"><h6>Endereço principal (opcional)</h6></div>
                <div class="row g-3">
                    <div class="col-md-8">
                        <label for="newStreet" class="form-label">Endereço</label>
                        <input wire:model.defer="street" type="text" class="form-control" id="newStreet" maxlength="255" autocomplete="off">
                    </div>
                    <div class="col-md-4">
                        <label for="newComplement" class="form-label">Complemento</label>
                        <input wire:model.defer="complement" type="text" class="form-control" id="newComplement" maxlength="255" autocomplete="off">
                    </div>
                    <div class="col-md-8">
                        <label for="newCity" class="form-label">Município</label>
                        <input wire:model.defer="city" type="text" class="form-control" id="newCity" maxlength="255" autocomplete="off">
                    </div>
                    <div class="col-md-4">
                        <label for="newUf" class="form-label">UF</label>
                        <select wire:model.defer="uf" id="newUf" class="form-select">
                            <option value="">Escolha</option>
                            @foreach ($ufs as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="closeCreate">Cancelar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="save" wire:loading.attr="disabled" wire:target="save"><i class="ri-save-line" aria-hidden="true"></i> Salvar e continuar</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
