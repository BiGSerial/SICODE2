{{-- Cadastro completo da empresa, em seções. Padrão de modal: docs/PADRAO_LISTAS_OPERACIONAIS.md §11; regras: docs/admin/EMPRESAS.md. --}}
<div>
    @if ($open && $company)
        @php
            $eyebrow = $company->parent ? 'Unidade de ' . $company->parent->name : ($company->branches->isNotEmpty() ? 'Matriz' : 'Empresa');
            $counts  = [
                'enderecos' => $company->Address->count(),
                'depositos' => $company->Centerjobs->count(),
                'contratos' => $company->contracts->count(),
                'unidades'  => $company->branches->count(),
            ];
        @endphp

        <x-ops.modal tour="empresa-cadastro" :title="$company->getOriginal('name')" :eyebrow="$eyebrow" close="closeEditor" size="modal-xl modal-dialog-scrollable">
            <x-ops.modal-tabs :tabs="\App\Http\Livewire\Admin\Company\Action\Update::SECTIONS" :current="$section" :counts="$counts" label="Seções do cadastro" data-tour="empresa.secoes" />

            @if ($section === 'dados')
                <div class="ops-modal-box" data-tour="empresa.dados">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="companyName">Nome</label>
                            <input wire:model="company.name" type="text" @class(['form-control', 'is-invalid' => $errors->has('company.name')]) id="companyName" maxlength="255">
                            @error('company.name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="companyEmail">E-mail</label>
                            <input wire:model="company.email" type="email" @class(['form-control', 'is-invalid' => $errors->has('company.email')]) id="companyEmail" maxlength="255">
                            @error('company.email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="companyPhone">Telefone</label>
                            <input wire:model="company.telephone" type="text" @class(['form-control', 'is-invalid' => $errors->has('company.telephone')]) id="companyPhone" maxlength="30">
                            @error('company.telephone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="companyInactivity">Desativar usuário parado há (dias sem login)</label>
                            <input wire:model="company.partner_user_inactivity_days" type="number" min="1" max="3650" @class(['form-control', 'is-invalid' => $errors->has('company.partner_user_inactivity_days')]) id="companyInactivity">
                            @error('company.partner_user_inactivity_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text">Vazio = ninguém é desativado por inatividade.</div>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    @foreach (\App\Http\Livewire\Admin\Company\Action\Update::LOGOS as $i => [$column, $label])
                        <div class="col-md-6" wire:key="logo-{{ $i }}">
                            <div class="ops-modal-box ops-company-logo mb-0">
                                <span @class(['ops-logo is-large', 'is-light' => $i % 2 === 0])><img src="{{ $this->logoPreviewUrl($i) }}" alt="{{ $label }}"></span>
                                <div class="flex-grow-1 min-w-0">
                                    <label for="photo{{ $i }}" class="form-label">{{ $label }}</label>
                                    <input type="file" id="photo{{ $i }}" @class(['form-control form-control-sm', 'is-invalid' => $errors->has('photo' . $i)]) wire:model.live="photo{{ $i }}" accept="image/*">
                                    @error('photo' . $i)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($section === 'enderecos')
                <div class="ops-modal-section">
                    <div><h6>Endereços</h6><p>Locais de atuação da empresa. O primeiro aparece na lista.</p></div>
                    <button type="button" class="btn btn-primary btn-sm btn-dash" wire:click="addAddress"><i class="ri-add-line" aria-hidden="true"></i> Novo endereço</button>
                </div>
                @if ($newAddress !== null)
                    <div class="ops-modal-box">
                        <div class="row g-3">
                            <div class="col-md-5"><label class="form-label" for="addrStreet">Endereço</label><input type="text" class="form-control" id="addrStreet" wire:model="newAddress.street"></div>
                            <div class="col-md-2"><label class="form-label" for="addrComplement">Complemento</label><input type="text" class="form-control" id="addrComplement" wire:model="newAddress.complement"></div>
                            <div class="col-md-3">
                                <label class="form-label" for="addrCity">Município</label>
                                <input type="text" @class(['form-control', 'is-invalid' => $errors->has('newAddress.city')]) id="addrCity" wire:model="newAddress.city">
                                @error('newAddress.city')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="addrUf">UF</label>
                                <select @class(['form-select', 'is-invalid' => $errors->has('newAddress.uf')]) id="addrUf" wire:model="newAddress.uf">
                                    <option value="">Escolha</option>
                                    @foreach ($ufs as $uf)<option value="{{ $uf }}">{{ $uf }}</option>@endforeach
                                </select>
                                @error('newAddress.uf')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <div class="d-flex justify-content-end gap-2 mt-3">
                            <button type="button" class="btn btn-outline-secondary btn-sm btn-dash" wire:click="cancelAddress">Cancelar</button>
                            <button type="button" class="btn btn-primary btn-sm btn-dash" wire:click="saveAddress"><i class="ri-save-line" aria-hidden="true"></i> Salvar endereço</button>
                        </div>
                    </div>
                @endif
                @if ($company->Address->isEmpty())
                    <x-closure.empty-state icon="ri-map-pin-line" title="Nenhum endereço cadastrado" />
                @else
                    <div class="ops-modal-card"><div class="ops-table-wrap"><table class="ops-table">
                        <colgroup><col><col style="width: 30%"><col style="width: 80px"><col style="width: 130px"></colgroup>
                        <thead><tr><th class="is-left">Endereço</th><th class="is-left">Município</th><th>UF</th><th><span class="visually-hidden">Ações</span></th></tr></thead>
                        <tbody>
                            @foreach ($company->Address as $address)
                                <tr wire:key="address-{{ $address->id }}">
                                    <td class="is-left">{{ implode(', ', array_filter([$address->street, $address->complement])) ?: '—' }}</td>
                                    <td class="is-left">{{ $address->city ?: '—' }}</td>
                                    <td>{{ $address->uf ?: '—' }}</td>
                                    <td class="is-right"><button type="button" class="btn btn-outline-danger btn-sm ops-action" wire:click="removeAddress({{ $address->id }})" data-confirm="Remover este endereço?" data-confirm-title="Remover endereço" data-confirm-ok="Remover" data-confirm-danger><i class="ri-delete-bin-line" aria-hidden="true"></i> Remover</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div></div>
                @endif
            @endif

            @if ($section === 'depositos')
                <div class="ops-modal-section">
                    <div><h6>Centros e depósitos</h6><p>Vínculo da empresa com os centros de trabalho e depósitos do SAP.</p></div>
                    <button type="button" class="btn btn-primary btn-sm btn-dash" wire:click="addCenterjob"><i class="ri-add-line" aria-hidden="true"></i> Novo vínculo</button>
                </div>
                <p class="ops-modal-note">O centro de trabalho é o código da operação 0010 das Ordens. É por ele que o sistema sabe de que empresa é um depósito, por exemplo no bloqueio de depósito do Encerramento.</p>
                @if ($centerjob !== null)
                    <div class="ops-modal-box">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="cjCenterjob">Centro de trabalho</label>
                                <input type="text" @class(['form-control', 'is-invalid' => $errors->has('centerjob.centerjob')]) id="cjCenterjob" wire:model="centerjob.centerjob" placeholder="Ex.: ENGELCAC">
                                @error('centerjob.centerjob')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-3"><label class="form-label" for="cjCenter">Centro</label><input type="text" class="form-control" id="cjCenter" wire:model="centerjob.center" placeholder="Ex.: 5503"></div>
                            <div class="col-md-3"><label class="form-label" for="cjDeposit">Depósito</label><input type="text" class="form-control" id="cjDeposit" wire:model="centerjob.deposit" placeholder="Ex.: 5011"></div>
                        </div>
                        <div class="d-flex justify-content-end gap-2 mt-3">
                            <button type="button" class="btn btn-outline-secondary btn-sm btn-dash" wire:click="cancelCenterjob">Cancelar</button>
                            <button type="button" class="btn btn-primary btn-sm btn-dash" wire:click="saveCenterjob"><i class="ri-save-line" aria-hidden="true"></i> Salvar vínculo</button>
                        </div>
                    </div>
                @endif
                @if ($company->Centerjobs->isEmpty())
                    <x-closure.empty-state icon="ri-store-2-line" title="Nenhum centro ou depósito vinculado a esta empresa." />
                @else
                    <div class="ops-modal-card"><div class="ops-table-wrap"><table class="ops-table">
                        <colgroup><col><col style="width: 22%"><col style="width: 22%"><col style="width: 130px"></colgroup>
                        <thead><tr><th class="is-left">Centro de trabalho</th><th>Centro</th><th>Depósito</th><th><span class="visually-hidden">Ações</span></th></tr></thead>
                        <tbody>
                            @foreach ($company->Centerjobs as $cj)
                                <tr wire:key="centerjob-{{ $cj->id }}">
                                    <td class="is-left fw-bold">{{ $cj->centerjob ?: '—' }}</td>
                                    <td>{{ $cj->center ?: '—' }}</td>
                                    <td>{{ $cj->deposit ?: '—' }}</td>
                                    <td class="is-right"><button type="button" class="btn btn-outline-danger btn-sm ops-action" wire:click="removeCenterjob({{ $cj->id }})" data-confirm="Remover o vínculo com {{ $cj->centerjob }}?" data-confirm-title="Remover vínculo" data-confirm-ok="Remover" data-confirm-danger><i class="ri-delete-bin-line" aria-hidden="true"></i> Remover</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div></div>
                @endif
            @endif

            @if ($section === 'contratos')
                <div data-tour="empresa.contratos">
                    <div class="ops-modal-section">
                        <div><h6>Contratos e atividades</h6><p>As atividades liberadas aqui são as que podem ser dadas aos usuários da empresa.</p></div>
                        @unless ($showContractForm)
                            <button type="button" class="btn btn-primary btn-sm btn-dash" wire:click="newContract"><i class="ri-add-line" aria-hidden="true"></i> Novo contrato</button>
                        @endunless
                    </div>

                    @if ($showContractForm)
                        <div class="ops-modal-box">
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <label class="form-label" for="contractNumber">Número do contrato</label>
                                    <input type="text" @class(['form-control', 'is-invalid' => $errors->has('contractNumber')]) id="contractNumber" wire:model="contractNumber" maxlength="255">
                                    @error('contractNumber')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="contractDateEnd">Validade</label>
                                    <input type="date" @class(['form-control', 'is-invalid' => $errors->has('contractDateEnd')]) id="contractDateEnd" wire:model="contractDateEnd">
                                    @error('contractDateEnd')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-4">
                                    <span class="form-label d-block">Tipo</span>
                                    <div class="d-flex gap-3">
                                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="contractService" wire:model.live="contractService"><label class="form-check-label" for="contractService">Serviços</label></div>
                                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="contractConstruction" wire:model.live="contractConstruction"><label class="form-check-label" for="contractConstruction">Construção</label></div>
                                    </div>
                                    @error('contractService')<div class="text-danger small">{{ $message }}</div>@enderror
                                </div>
                            </div>

                            <div class="ops-modal-section mt-3">
                                <div>
                                    <h6>Atividades liberadas <x-ops.badge sm tone="teal" :label="count($contractSelectedServices) . ' ' . (count($contractSelectedServices) === 1 ? 'marcada' : 'marcadas')" /></h6>
                                    @error('contractSelectedServices')<p class="text-danger">{{ $message }}</p>@enderror
                                </div>
                                <x-ops.search wire:model.live.debounce.500ms="contractActivitySearch" placeholder="Buscar atividade" label="Buscar atividade" />
                            </div>
                            <div class="ops-company-grid">
                                @forelse ($activities as $activity)
                                    @php $on = in_array((string) $activity->id, array_map('strval', $contractSelectedServices), true); @endphp
                                    <div @class(['ops-company-activity', 'is-on' => $on]) wire:key="activity-{{ $activity->id }}">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" value="{{ $activity->id }}" wire:model.live="contractSelectedServices" id="activity{{ $activity->id }}">
                                            <label class="form-check-label fw-semibold" for="activity{{ $activity->id }}">{{ $activity->service }}</label>
                                        </div>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" wire:model="contractServiceDispatch.{{ $activity->id }}" id="dispatch{{ $activity->id }}" @disabled(!$on)>
                                            <label class="form-check-label small" for="dispatch{{ $activity->id }}">Permitir despacho</label>
                                        </div>
                                    </div>
                                @empty
                                    <span class="ops-person-sub">Nenhuma atividade encontrada.</span>
                                @endforelse
                            </div>
                            <div class="d-flex justify-content-end gap-2 mt-3">
                                <button type="button" class="btn btn-outline-secondary btn-sm btn-dash" wire:click="cancelContract">Cancelar</button>
                                <button type="button" class="btn btn-primary btn-sm btn-dash" wire:click="saveContract" wire:loading.attr="disabled" wire:target="saveContract"><i class="ri-save-line" aria-hidden="true"></i> Salvar contrato</button>
                            </div>
                        </div>
                    @endif

                    @if ($company->contracts->isEmpty())
                        <x-closure.empty-state icon="ri-file-text-line" title="Nenhum contrato cadastrado" text="Sem contrato, a empresa não tem atividade para liberar aos usuários." />
                    @else
                        <div class="ops-modal-card"><div class="ops-table-wrap"><table class="ops-table">
                            <colgroup><col style="width: 20%"><col style="width: 130px"><col style="width: 150px"><col><col style="width: 210px"></colgroup>
                            <thead><tr><th class="is-left">Contrato</th><th>Validade</th><th>Tipo</th><th class="is-left">Atividades</th><th><span class="visually-hidden">Ações</span></th></tr></thead>
                            <tbody>
                                @foreach ($company->contracts->sortByDesc(fn ($c) => $c->date_end ?? '9999-12-31') as $contract)
                                    @php $names = $contract->services->map(fn ($s) => $s->service . ($s->pivot->dispatch ? ' (despacha)' : '')); @endphp
                                    <tr wire:key="contract-{{ $contract->id }}">
                                        <td class="is-left fw-bold">{{ $contract->number }}</td>
                                        <td><x-ops.date :date="$contract->date_end" due :tone="\App\Support\Ops\ContractTerm::tone($contract->date_end)" /></td>
                                        <td>{{ implode(' e ', array_filter([$contract->service ? 'Serviços' : null, $contract->construction ? 'Construção' : null])) ?: '—' }}</td>
                                        <td class="is-left"><span class="small" title="{{ $names->implode(', ') }}">{{ $names->take(4)->implode(', ') ?: '—' }}@if ($names->count() > 4) e mais {{ $names->count() - 4 }}@endif</span></td>
                                        <td class="is-right">
                                            <div class="d-inline-flex gap-1">
                                                <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click="editContract({{ $contract->id }})"><i class="ri-edit-2-line" aria-hidden="true"></i> Editar</button>
                                                <button type="button" class="btn btn-outline-danger btn-sm ops-action" wire:click="removeContract({{ $contract->id }})" data-confirm="O contrato {{ $contract->number }} sai do cadastro e não dá para desfazer." data-confirm-title="Remover contrato" data-confirm-ok="Remover" data-confirm-danger><i class="ri-delete-bin-line" aria-hidden="true"></i> Remover</button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div></div>
                    @endif
                </div>
            @endif

            @if ($section === 'unidades')
                <div class="ops-modal-section">
                    <div><h6>Unidades</h6><p>{{ $company->parent ? 'Esta empresa é unidade de ' . $company->parent->name . '. A unidade nova entra na mesma matriz.' : 'Filiais e regionais da empresa, cada uma com o próprio contrato.' }}</p></div>
                    <button type="button" class="btn btn-primary btn-sm btn-dash" wire:click="newBranch"><i class="ri-add-line" aria-hidden="true"></i> Nova unidade</button>
                </div>
                @if ($showBranchForm)
                    <div class="ops-modal-box">
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label class="form-label" for="branchName">Nome da unidade</label>
                                <input type="text" @class(['form-control', 'is-invalid' => $errors->has('branchName')]) id="branchName" wire:model="branchName">
                                @error('branchName')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="branchEmail">E-mail</label>
                                <input type="email" @class(['form-control', 'is-invalid' => $errors->has('branchEmail')]) id="branchEmail" wire:model="branchEmail">
                                @error('branchEmail')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-3"><label class="form-label" for="branchTelephone">Telefone</label><input type="text" class="form-control" id="branchTelephone" wire:model="branchTelephone"></div>
                        </div>
                        <div class="d-flex justify-content-end gap-2 mt-3">
                            <button type="button" class="btn btn-outline-secondary btn-sm btn-dash" wire:click="cancelBranch">Cancelar</button>
                            <button type="button" class="btn btn-primary btn-sm btn-dash" wire:click="saveBranch"><i class="ri-save-line" aria-hidden="true"></i> Salvar unidade</button>
                        </div>
                    </div>
                @endif
                <div class="ops-modal-box">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-4"><label class="form-label" for="branchSearch">Empresa já cadastrada</label><input type="search" class="form-control" id="branchSearch" wire:model.live.debounce.500ms="branchSearch" placeholder="Nome ou e-mail"></div>
                        <div class="col-md-5">
                            <label class="form-label" for="branchAttach">Associar como unidade</label>
                            <select class="form-select" id="branchAttach" wire:model.live="branchAttachId">
                                <option value="">{{ $branchCandidates->isEmpty() ? 'Nenhuma empresa livre' : 'Escolha a empresa' }}</option>
                                @foreach ($branchCandidates as $candidate)
                                    <option value="{{ $candidate->id }}">{{ $candidate->name }} · {{ $candidate->email }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 d-grid"><button type="button" class="btn btn-outline-primary btn-dash" wire:click="attachExistingBranch" @disabled(!$branchAttachId)><i class="ri-links-line" aria-hidden="true"></i> Associar</button></div>
                    </div>
                </div>
                @if ($company->branches->isEmpty())
                    <x-closure.empty-state icon="ri-git-branch-line" title="Nenhuma unidade cadastrada" />
                @else
                    <div class="ops-modal-card"><div class="ops-table-wrap"><table class="ops-table">
                        <colgroup><col><col style="width: 24%"><col style="width: 110px"><col style="width: 110px"><col style="width: 240px"></colgroup>
                        <thead><tr><th class="is-left">Unidade</th><th class="is-left">Município</th><th>Contratos</th><th>Atividades</th><th><span class="visually-hidden">Ações</span></th></tr></thead>
                        <tbody>
                            @foreach ($company->branches as $branch)
                                <tr wire:key="branch-{{ $branch->id }}">
                                    <td class="is-left"><div class="ops-person"><span class="ops-logo"><img src="{{ $branch->logo_url }}" alt=""></span><span class="ops-person-name">{{ $branch->name }} @if ($branch->trashed())<x-ops.badge sm tone="red" label="Inativa" />@endif</span></div></td>
                                    <td class="is-left">{{ $branch->Address->first()?->city ?: '—' }}</td>
                                    <td>{{ $branch->contracts->count() }}</td>
                                    <td>{{ $branch->contracts->flatMap->services->unique('id')->count() }}</td>
                                    <td class="is-right">
                                        <div class="d-inline-flex gap-1">
                                            @unless ($branch->trashed())
                                                <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click="openModal('{{ $branch->id }}')"><i class="ri-edit-2-line" aria-hidden="true"></i> Editar</button>
                                            @endunless
                                            <button type="button" class="btn btn-outline-secondary btn-sm ops-action" wire:click="detachBranch('{{ $branch->id }}')" data-confirm="{{ $branch->name }} deixa de ser unidade e vira uma empresa separada." data-confirm-title="Desassociar unidade" data-confirm-ok="Desassociar"><i class="ri-link-unlink" aria-hidden="true"></i> Desassociar</button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div></div>
                @endif
            @endif

            @if ($section === 'permissoes')
                <div class="ops-modal-section">
                    <div><h6>O que a parceira pode usar</h6><p>É o teto para os administradores da empresa{{ $company->parent ? ' e vale para ' . $company->parent->name . ' e todas as unidades' : '' }}.</p></div>
                    @unless ($partnerGrantConfigured)
                        <x-ops.badge tone="amber" label="Tudo liberado" hint="Nenhuma restrição gravada até agora. Ao mudar algo aqui e salvar, passa a valer o que estiver marcado." />
                    @endunless
                </div>
                <div class="ops-company-grid">
                    @foreach ($partnerPermissionCatalog as $groupKey => $group)
                        <div class="ops-modal-box mb-0" wire:key="permission-{{ $groupKey }}">
                            <div class="ops-company-perm-head">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="perm_{{ $groupKey }}" wire:model="partnerGrantPermissions.{{ $this->permissionInputKey($groupKey) }}">
                                    <label class="form-check-label fw-bold" for="perm_{{ $groupKey }}">{{ $group['label'] }}</label>
                                </div>
                                <button type="button" class="ops-company-link" wire:click="setGroupPermissions('{{ $groupKey }}', true)">Marcar todas</button>
                                <button type="button" class="ops-company-link" wire:click="setGroupPermissions('{{ $groupKey }}', false)">Desmarcar todas</button>
                            </div>
                            @foreach ($group['items'] as $permissionKey => $label)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="perm_{{ $this->permissionInputKey($permissionKey) }}" wire:model="partnerGrantPermissions.{{ $this->permissionInputKey($permissionKey) }}">
                                    <label class="form-check-label small" for="perm_{{ $this->permissionInputKey($permissionKey) }}">{{ $label }}</label>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($section === 'massa')
                @php $summary = $registrationValidation['summary'] ?? []; @endphp
                <div class="ops-modal-section">
                    <div><h6>Cadastrar usuários por ficha</h6><p>Baixe a ficha, preencha e envie. O sistema confere tudo antes de gravar.</p></div>
                    <button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="downloadUserRegistrationWorkbook" wire:loading.attr="disabled" wire:target="downloadUserRegistrationWorkbook"><i class="ri-file-excel-2-line" aria-hidden="true"></i> Baixar ficha</button>
                </div>
                <div class="ops-modal-box">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-8">
                            <label class="form-label" for="registrationWorkbook">Ficha preenchida</label>
                            <input type="file" @class(['form-control', 'is-invalid' => $errors->has('registrationWorkbook')]) id="registrationWorkbook" wire:model.live="registrationWorkbook" accept=".xlsx,.xls">
                            @error('registrationWorkbook')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4 d-grid"><button type="button" class="btn btn-primary btn-dash" wire:click="processUserRegistrationWorkbook" wire:loading.attr="disabled" wire:target="processUserRegistrationWorkbook,registrationWorkbook"><i class="ri-shield-check-line" aria-hidden="true"></i> Conferir ficha</button></div>
                    </div>
                </div>
                @if ($registrationValidation)
                    <div class="ops-modal-box">
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            <x-ops.badge tone="green" :label="'Usuários válidos: ' . ($summary['users_valid'] ?? 0)" />
                            <x-ops.badge tone="red" :label="'Usuários com erro: ' . ($summary['users_invalid'] ?? 0)" />
                            <x-ops.badge tone="green" :label="'Filiais válidas: ' . ($summary['units_valid'] ?? 0)" />
                            <x-ops.badge tone="red" :label="'Filiais com erro: ' . ($summary['units_invalid'] ?? 0)" />
                        </div>
                        <div class="d-flex flex-wrap justify-content-end gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm btn-dash" wire:click="exportUserRegistrationErrors" @disabled(!($summary['users_invalid'] ?? 0) && !($summary['units_invalid'] ?? 0))><i class="ri-file-warning-line" aria-hidden="true"></i> Baixar inconsistências</button>
                            <button type="button" class="btn btn-primary btn-sm btn-dash" wire:click="confirmUserRegistrationWorkbook" @disabled(!($summary['users_valid'] ?? 0) && !($summary['units_valid'] ?? 0))><i class="ri-check-line" aria-hidden="true"></i> Gravar os válidos</button>
                        </div>
                    </div>
                @endif
                @if ($issued)
                    {{-- Criados pela ficha: mande a cada pessoa o próprio acesso. --}}
                    <div class="ops-modal-box">
                        <p class="ops-modal-note mb-2"><strong>{{ count($issued) }} usuário(s) criado(s)</strong>, cada um com uma senha temporária própria, trocada no primeiro acesso. Depois, o acesso continua no menu “⋮” de cada um em Usuários.</p>
                        <x-users.issued-list :issued="$issued" copy-all />
                    </div>
                @endif
            @endif

            <x-slot name="footer">
                @if ($unsaved && !in_array($section, ['dados', 'permissoes'], true))
                    <span class="ops-person-sub me-auto"><i class="ri-error-warning-line" aria-hidden="true"></i> Há alterações em Dados ou Permissões ainda não salvas.</span>
                @endif
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="closeEditor">Fechar</button>
                @if ($unsaved || in_array($section, ['dados', 'permissoes'], true))
                    <button type="button" class="btn btn-primary btn-dash" wire:click="save" wire:loading.attr="disabled" wire:target="save,photo0,photo1,photo2,photo3" data-tour="empresa.salvar"><i class="ri-save-line" aria-hidden="true"></i> Salvar alterações</button>
                @endif
            </x-slot>
        </x-ops.modal>
    @endif
</div>
