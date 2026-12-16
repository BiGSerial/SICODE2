{{-- Alterar usuários em massa (aberto pela barra de seleção da Gestão de Usuários). docs/admin/USUARIOS.md --}}
<div>
    @if ($open && $users)
        @php
            $serviceNames = \App\Models\Service::query()->whereIn('uuid', collect($temporaryServices)->pluck('service_id')->filter())->pluck('service', 'uuid')->all();
        @endphp
        <x-ops.modal title="Alterar em massa" eyebrow="Usuários" close="closeAll" size="modal-xl modal-dialog-scrollable">
                    @if ($this->users)
                        <div class="ops-users-group">
                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <div>
                                    <strong>Usuários afetados:</strong> {{ $users->count() }}
                                </div>
                                <x-ops.badge tone="amber" label="Usuários removidos são ignorados ao salvar" />
                            </div>
                        </div>

                        <div class="ops-users-group">
                            <div class="ops-users-group-title">Dados gerais</div>
                            <div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label text-uppercase">Empresa</label>
                                        <select class="form-select" wire:model="company">
                                            <option value="">Selecione a empresa</option>
                                            @if ($companyList)
                                                @foreach ($companyList as $cList)
                                                    <option value="{{ $cList->id }}">{{ $cList->name }}</option>
                                                @endforeach
                                            @endif
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label text-uppercase">Contrato</label>
                                        <select class="form-select" wire:model="contract">
                                            <option value="">Nenhum contrato (opcional)</option>
                                            @if ($contractList)
                                                @foreach ($contractList as $cList)
                                                    <option value="{{ $cList->id }}">{{ $cList->number }} · {{ $cList->company?->name }} · {{ $cList->services->count() }} atividades</option>
                                                @endforeach
                                            @endif
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="ops-users-group">
                            <div class="ops-users-group-title d-flex justify-content-between align-items-center">
                                <span>Permissões</span>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="changePermission" wire:model.defer="changePermission">
                                    <label class="form-check-label" for="changePermission">Aplicar alterações de permissão</label>
                                </div>
                            </div>
                            <div>
                                <div class="row g-2">
                                    <div class="col-md-3"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="massSuperadm" wire:model.defer="permissions.superadm"><label class="form-check-label" for="massSuperadm">Super Admin</label></div></div>
                                    <div class="col-md-3"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="massAdmin" wire:model.defer="permissions.admin"><label class="form-check-label" for="massAdmin">Admin</label></div></div>
                                    <div class="col-md-3"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="massManagement" wire:model.defer="permissions.management"><label class="form-check-label" for="massManagement">Gerente</label></div></div>
                                    <div class="col-md-3"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="massEngineer" wire:model.defer="permissions.engineer"><label class="form-check-label" for="massEngineer">Engenheiro</label></div></div>
                                    <div class="col-md-3"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="massResponsible" wire:model.defer="permissions.responsible"><label class="form-check-label" for="massResponsible">Responsável</label></div></div>
                                    <div class="col-md-3"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="massOperator" wire:model.defer="permissions.operator"><label class="form-check-label" for="massOperator">Operador</label></div></div>
                                    <div class="col-md-3"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="massUser" wire:model.defer="permissions.user"><label class="form-check-label" for="massUser">Usuário</label></div></div>
                                    <div class="col-md-3"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="massBtzero" wire:model.defer="permissions.btzero"><label class="form-check-label" for="massBtzero">BTzero</label></div></div>
                                    <div class="col-md-4"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="massOnlypartner" wire:model.defer="permissions.onlyparner"><label class="form-check-label" for="massOnlypartner">Empreiteira</label></div></div>
                                    @if (Auth()->user()->superadm)
                                        <div class="col-md-3"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="massAnalyst" wire:model.defer="permissions.analyst"><label class="form-check-label" for="massAnalyst">Analista</label></div></div>
                                        <div class="col-md-3"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="contractMass" wire:model.defer="permissions.contract"><label class="form-check-label" for="contractMass">Contratado</label></div></div>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="ops-users-group">
                            <div class="ops-users-group-title">Atividade principal para aplicar a todos</div>
                            <div>
                                @php
                                    $hasAvailableServices = $this->serviceList && $this->serviceList->count();
                                @endphp
                                <div class="row g-2 mb-3">
                                    <div class="col-md-9">
                                        <select class="form-select" wire:model.defer="serviceSelect" @disabled(!$hasAvailableServices)>
                                            <option value="">{{ $hasAvailableServices ? 'Selecione atividade' : 'Contrato sem atividade cadastrada' }}</option>
                                            @if ($this->serviceList)
                                                @foreach ($this->serviceList as $sList)
                                                    <option value="{{ $sList->uuid }}">{{ $sList->service }}</option>
                                                @endforeach
                                            @endif
                                        </select>
                                    </div>
                                    <div class="col-md-3 d-grid">
                                        <button type="button" class="btn btn-success" wire:click="addService" @disabled(!$hasAvailableServices)><i class="ri-check-line"></i> Definir</button>
                                    </div>
                                </div>

                                <div class="table-responsive">
                                    <table class="table table-sm align-middle">
                                        <tbody>
                                            @if (count($this->temporaryServices))
                                                @foreach ($this->temporaryServices as $index => $tempService)
                                                    @php $service = $serviceNames[$tempService['service_id']] ?? null; @endphp
                                                    @if ($service)
                                                        <tr wire:key="service_list_{{ $index }}">
                                                            <td>{{ $service }}</td>
                                                            <td><x-ops.badge sm tone="muted" label="Executar: perfil Usuário/Operador/Admin" /></td>
                                                            <td><x-ops.badge sm tone="muted" label="Despachar: perfil Operador/Admin" /></td>
                                                            <td class="text-end"><button type="button" class="btn btn-outline-danger btn-sm" wire:click="removeService({{ $index }})"><i class="ri-delete-bin-line" aria-hidden="true"></i> Tirar</button></td>
                                                        </tr>
                                                    @endif
                                                @endforeach
                                            @else
                                                <tr>
                                                    <td colspan="4" class="text-center text-muted">Sem atividade principal definida</td>
                                                </tr>
                                            @endif
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    @endif

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="closeAll">Cancelar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="Save" wire:loading.attr="disabled"
                    data-confirm="Alterar <strong>{{ $users->count() }}</strong> {{ $users->count() === 1 ? 'usuário' : 'usuários' }} com estes dados?" data-confirm-title="Alterar em massa" data-confirm-ok="Alterar" data-confirm-icon="warning">
                    <i class="ri-save-line" aria-hidden="true"></i> Salvar
                </button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
