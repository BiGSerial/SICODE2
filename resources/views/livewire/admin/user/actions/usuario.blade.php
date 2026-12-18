{{-- Cadastro/edição de usuário: assistente "Novo usuário" (confere duplicidade antes de criar) e edição em abas. docs/admin/USUARIOS.md --}}
<div>
    @if ($open && $user)
        @php
            $steps       = $this->steps();
            $stepKeys    = array_keys($steps);
            $stepIndex   = array_search($step, $stepKeys, true);
            $isEdit      = $mode === 'edit';
            $isLast      = $step === end($stepKeys);
            $isSuperAdm  = (bool) auth()->user()->superadm;
            $editorLocks = (array) data_get(auth()->user(), 'permission_locks', []);
            $title       = $done['title'] ?? match ($mode) {
                'reactivate' => 'Reativar cadastro · ' . $user->name,
                'edit'       => $user->name ?: 'Editar usuário',
                default      => 'Novo usuário',
            };
            $modelMode   = $mode === 'create' && $step === 'identify' ? 'wire:model.live.debounce.500ms' : 'wire:model';
        @endphp

        <x-ops.modal :title="$title" eyebrow="Usuários" close="closeAll" size="modal-xl modal-dialog-scrollable">
            @if ($done)
                {{-- Pronto: carimbo de acesso para mandar pelo Teams. --}}
                <div class="ops-users-done">
                    <i class="ri-checkbox-circle-line ops-users-done-icon" aria-hidden="true"></i>
                    <p class="ops-modal-note mb-3">Copie o acesso abaixo e mande para <strong>{{ $done['name'] }}</strong> (Teams ou e-mail).</p>
                    <pre class="ops-users-stamp">{{ $done['access'] }}</pre>
                    <button type="button" class="btn btn-primary btn-dash" data-ops-copy="{{ $done['access'] }}" data-ops-copy-message="Acesso copiado. Cole no Teams.">
                        <i class="ri-file-copy-line" aria-hidden="true"></i> Copiar acesso
                    </button>
                </div>
            @else
                <nav class="ops-users-steps" aria-label="{{ $isEdit ? 'Seções do cadastro' : 'Passos do cadastro' }}">
                    @foreach ($steps as $key => $label)
                        @php $pos = array_search($key, $stepKeys, true); @endphp
                        <button type="button" wire:click="goTo('{{ $key }}')" @class([
                            'ops-users-step',
                            'is-current' => $key === $step,
                            'is-done'    => !$isEdit && $pos < $stepIndex,
                        ]) @disabled(!$isEdit && $pos > $stepIndex) @if ($key === $step) aria-current="step" @endif>
                            @unless ($isEdit)<span class="ops-users-step-n">{{ $pos + 1 }}</span>@endunless
                            {{ $label }}
                        </button>
                    @endforeach
                </nav>

                @if ($mode === 'reactivate')
                    <p class="ops-modal-note"><i class="ri-history-line" aria-hidden="true"></i>
                        Você está <strong>reativando o cadastro antigo</strong> (removido em {{ optional($user->deleted_at)->format('d/m/Y') }}): histórico, produções e hierarquia continuam ligados à pessoa.
                        Confira a empresa, o contrato e os acessos de agora. O e-mail e a empresa anteriores ficam no histórico.</p>
                @endif

                {{-- 1. Quem é --}}
                @if ($step === 'identify')
                    <div class="row g-3">
                        <div class="{{ $mode === 'create' ? 'col-lg-7' : 'col-12' }}">
                            @if ($mode === 'create')
                                <p class="ops-modal-note">Comece por quem é a pessoa. Enquanto você digita, o sistema procura cadastros parecidos, inclusive de quem saiu ou mudou de empresa.</p>
                            @endif
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label" for="userName">NOME COMPLETO</label>
                                    <input id="userName" type="text" class="form-control @error('user.name') is-invalid @enderror" {{ $modelMode }}="user.name" autocomplete="off">
                                    @error('user.name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label" for="userEmail">E-MAIL</label>
                                    <input id="userEmail" type="email" class="form-control @error('user.email') is-invalid @enderror" {{ $modelMode }}="user.email" autocomplete="off">
                                    @error('user.email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="userRegistration">MATRÍCULA</label>
                                    <input id="userRegistration" type="text" class="form-control @error('user.Registration') is-invalid @enderror" {{ $modelMode }}="user.Registration" autocomplete="off">
                                    @error('user.Registration')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                        </div>

                        @if ($mode === 'create')
                            <div class="col-lg-5">
                                <div class="ops-modal-card ops-users-live">
                                    <div class="ops-users-live-head"><i class="ri-user-search-line" aria-hidden="true"></i> Cadastros parecidos</div>
                                    @if ($candidates === [] && $hiddenMatches === 0)
                                        <p class="ops-person-sub mb-0">{{ trim((string) $user->name) === '' ? 'Digite o nome para conferir.' : 'Nenhum cadastro parecido até agora.' }}</p>
                                    @else
                                        <ul class="list-unstyled mb-2">
                                            @foreach (array_slice($candidates, 0, 4) as $c)
                                                <li class="ops-users-live-item">
                                                    <x-ops.badge sm :tone="$c['tone']" :label="$c['label']" />
                                                    <span class="ops-person-name">{{ $c['name'] }}</span>
                                                    <span class="ops-person-sub">{{ $c['company'] ?? 'Sem empresa' }}{{ $c['removed'] ? ' · removido em ' . $c['removed_at'] : '' }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                        @if ($hiddenMatches > 0)
                                            <p class="ops-person-sub mb-1">E {{ $hiddenMatches }} em empresa fora do seu alcance.</p>
                                        @endif
                                        <p class="ops-person-sub mb-0">Você confere no próximo passo.</p>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- 2. Conferir parecidos --}}
                @if ($step === 'review')
                    <p class="ops-modal-note">Antes de criar, confira se a pessoa <strong>já tem cadastro</strong>. Quem saiu e voltou, ou mudou de empresa, deve ter o cadastro antigo reaproveitado: assim o histórico continua dela.</p>

                    <div class="ops-users-candidates">
                        @foreach ($candidates as $c)
                            <article class="ops-modal-card ops-users-candidate" wire:key="cand-{{ $c['id'] }}">
                                <header class="ops-users-candidate-head">
                                    <div class="min-w-0">
                                        <div class="ops-person-name">{{ $c['name'] }}</div>
                                        <div class="ops-person-sub">{{ $c['email'] ?: 'sem e-mail' }}@if ($c['registration']) · Matrícula {{ $c['registration'] }}@endif</div>
                                    </div>
                                    <x-ops.badge :tone="$c['tone']" :label="$c['label']" />
                                </header>
                                <div class="ops-users-reasons">
                                    @foreach ($c['reasons'] as $reason)
                                        <span class="ops-users-reason"><i class="ri-check-line" aria-hidden="true"></i> {{ $reason }}</span>
                                    @endforeach
                                </div>
                                <dl class="ops-modal-meta ops-users-facts">
                                    <div><dt>Empresa</dt><dd>{{ $c['company'] ?? 'Sem empresa' }}{{ $c['contract'] ? ' · contrato ' . $c['contract'] : '' }}</dd></div>
                                    <div><dt>Situação</dt><dd>{{ $c['removed'] ? 'Removido em ' . $c['removed_at'] : 'Com acesso' }}</dd></div>
                                    <div><dt>Último acesso</dt><dd>{{ $c['last_seen'] ?? 'Nunca acessou' }}</dd></div>
                                    <div><dt>Atividades</dt><dd>{{ $c['activities'] ?: '—' }}</dd></div>
                                </dl>
                                <div class="text-end">
                                    <button type="button" class="btn {{ $c['removed'] ? 'btn-success' : 'btn-outline-primary' }} btn-sm btn-dash" wire:click="useExisting('{{ $c['id'] }}')">
                                        @if ($c['removed'])
                                            <i class="ri-user-follow-line" aria-hidden="true"></i> É esta pessoa: reativar
                                        @else
                                            <i class="ri-edit-2-line" aria-hidden="true"></i> É esta pessoa: editar o cadastro
                                        @endif
                                    </button>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    @if ($hiddenMatches > 0)
                        <p class="ops-modal-note ops-users-warn"><i class="ri-lock-line" aria-hidden="true"></i>
                            Há {{ $hiddenMatches }} {{ $hiddenMatches === 1 ? 'cadastro' : 'cadastros' }} que provavelmente {{ $hiddenMatches === 1 ? 'é' : 'são' }} a mesma pessoa em empresa que você não administra.
                            Peça à administração EDP para transferir em vez de criar outro.</p>
                    @endif

                    <div class="ops-modal-card ops-users-new">
                        <div class="ops-person-name mb-1">Nenhum destes é a pessoa</div>
                        @if ($this->hasProbableCandidate())
                            <label class="form-label" for="dupJustification">POR QUE É OUTRA PESSOA? (OBRIGATÓRIO)</label>
                            <textarea id="dupJustification" rows="2" class="form-control @error('duplicateJustification') is-invalid @enderror" wire:model="duplicateJustification"
                                placeholder="Ex.: homônimo, outra matrícula e outra área; confirmado com o gestor."></textarea>
                            @error('duplicateJustification')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @else
                            <p class="ops-person-sub mb-0">São só parecidos. Se não for ninguém daqui, continue para criar.</p>
                        @endif
                        <div class="text-end mt-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm btn-dash" wire:click="declareNew"><i class="ri-user-add-line" aria-hidden="true"></i> Criar cadastro novo</button>
                        </div>
                    </div>
                @endif

                {{-- 3. Empresa e contrato --}}
                @if ($step === 'company')
                    <div class="row g-3">
                        <div class="col-lg-6">
                            <label class="form-label" for="userCompany">EMPRESA</label>
                            <select id="userCompany" class="form-select @error('user.company_id') is-invalid @enderror" wire:model.live="user.company_id">
                                <option value="">Selecione a empresa</option>
                                @foreach ($companyList ?? [] as $cList)
                                    <option wire:key="listCompany_{{ $cList->id }}" value="{{ $cList->id }}">{{ $cList->name }}</option>
                                @endforeach
                            </select>
                            @error('user.company_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-lg-4">
                            <label class="form-label" for="userContract">CONTRATO</label>
                            <select id="userContract" class="form-select @error('contract') is-invalid @enderror" wire:model.live="contract">
                                <option value="">Nenhum contrato (opcional)</option>
                                @foreach ($contractList ?? [] as $cList)
                                    <option value="{{ $cList->id }}">{{ $cList->number }} · {{ $cList->company?->name }} · {{ $cList->services->count() }} atividades</option>
                                @endforeach
                            </select>
                            @error('contract')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-lg-2 d-grid align-items-end">
                            <button type="button" class="btn btn-outline-primary btn-dash" wire:click="applyContractServices" @disabled(!$contract) title="Libera todas as atividades do contrato">
                                <i class="ri-magic-line" aria-hidden="true"></i> Aplicar atividades
                            </button>
                        </div>
                    </div>
                    @if ($contract && $contractActivities->count())
                        <div class="ops-users-tags mt-3">
                            <span class="ops-person-sub">Atividades do contrato:</span>
                            @foreach ($contractActivities as $activity)
                                <x-ops.badge sm tone="muted" :label="$activity->service" />
                            @endforeach
                        </div>
                    @endif
                @endif

                {{-- 4. Perfis --}}
                @if ($step === 'profiles')
                    @if ($isSuperAdm)
                        <p class="ops-modal-note">A caixinha à direita de cada perfil <strong>trava</strong> a permissão: um admin comum não consegue mudá-la.</p>
                    @elseif (collect($editorLocks)->contains(true))
                        <p class="ops-modal-note ops-users-warn">Algumas permissões estão travadas pelo administrador principal.</p>
                    @endif

                    @foreach ($this->permissionGroups() as $groupLabel => $permissions)
                        <div class="ops-users-group">
                            <div class="ops-users-group-title">{{ $groupLabel }}</div>
                            <div class="row g-2">
                                @foreach ($permissions as $permission)
                                    @php
                                        $key      = $permission['key'];
                                        $disabled = (!$isSuperAdm && ($editorLocks[$key] ?? false)) || ($key === 'superadm' && !$isSuperAdm);
                                    @endphp
                                    <div class="col-md-4">
                                        <div @class(['ops-users-perm', 'is-disabled' => $disabled])>
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" id="perm_{{ $key }}" wire:model="user.{{ $key }}" @disabled($disabled)>
                                                <label class="form-check-label" for="perm_{{ $key }}">{{ $permission['label'] }}</label>
                                            </div>
                                            @if ($isSuperAdm)
                                                <input class="form-check-input" type="checkbox" id="lock_{{ $key }}" wire:model="user.permission_locks.{{ $key }}" title="Travar para admin comum" aria-label="Travar {{ $permission['label'] }}">
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                @endif

                {{-- 5. Atividades e regiões --}}
                @if ($step === 'access')
                    @php $hasAvailableServices = $serviceList && $serviceList->count(); @endphp
                    <div class="ops-users-group">
                        <div class="ops-users-group-title">Atividades liberadas</div>
                        <div class="row g-2 mb-2">
                            <div class="col-md-9">
                                <select class="form-select" wire:model="serviceSelect" @disabled(!$hasAvailableServices) aria-label="Atividade">
                                    <option value="">{{ $hasAvailableServices ? 'Selecione a atividade' : ($contract ? 'Contrato sem atividade cadastrada' : 'Escolha um contrato no passo Empresa') }}</option>
                                    @foreach ($serviceList ?? [] as $sList)
                                        <option value="{{ $sList->uuid }}">{{ $sList->service }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 d-grid">
                                <button type="button" class="btn btn-outline-primary btn-dash" wire:click="addService" @disabled(!$hasAvailableServices)><i class="ri-add-line" aria-hidden="true"></i> Adicionar</button>
                            </div>
                        </div>
                        <table class="table mp-table align-middle mb-0">
                            <tbody>
                                @if ($user->exists && $user->ToServices->count())
                                    @foreach ($user->ToServices as $toService)
                                        <tr wire:key="service_single_{{ $toService->id }}">
                                            <td>{{ $toService->Service?->service ?? '—' }}@if ($toService->Service?->folder === \App\Services\WorkSchedules\WorkScheduleActivity::FOLDER)<div class="ops-person-sub">Executar ou Despachar: programa as obras das bases de construção associadas</div>@endif</td>
                                            <td><label class="form-check mb-0"><input class="form-check-input" type="checkbox" wire:click.prevent="ServiceOption({{ $toService->id }}, 'service')" @checked($toService->service)> Executar</label></td>
                                            <td><label class="form-check mb-0"><input class="form-check-input" type="checkbox" wire:click.prevent="ServiceOption({{ $toService->id }}, 'dispatch')" @checked($toService->dispatch)> Despachar</label></td>
                                            <td class="text-end"><button type="button" class="btn btn-outline-danger btn-sm" wire:click="removeService({{ $toService->id }})"><i class="ri-delete-bin-line" aria-hidden="true"></i> Tirar</button></td>
                                        </tr>
                                    @endforeach
                                @elseif (count($temporaryServices))
                                    @php $scheduleActivity = \App\Services\WorkSchedules\WorkScheduleActivity::service()?->uuid; @endphp
                                    @foreach ($temporaryServices as $index => $tempService)
                                        <tr wire:key="service_tmp_{{ $index }}">
                                            <td>{{ $serviceNames[$tempService['service_id']] ?? '—' }}@if ($scheduleActivity && $tempService['service_id'] === $scheduleActivity)<div class="ops-person-sub">Executar ou Despachar: programa as obras das bases de construção associadas</div>@endif</td>
                                            <td><label class="form-check mb-0"><input class="form-check-input" type="checkbox" wire:model="temporaryServices.{{ $index }}.service"> Executar</label></td>
                                            <td><label class="form-check mb-0"><input class="form-check-input" type="checkbox" wire:model="temporaryServices.{{ $index }}.dispatch"> Despachar</label></td>
                                            <td class="text-end"><button type="button" class="btn btn-outline-danger btn-sm" wire:click="removeService({{ $index }})"><i class="ri-delete-bin-line" aria-hidden="true"></i> Tirar</button></td>
                                        </tr>
                                    @endforeach
                                @else
                                    <tr><td colspan="4" class="ops-person-sub">Nenhuma atividade liberada (opcional).</td></tr>
                                @endif
                            </tbody>
                        </table>
                    </div>

                    <div class="row g-3">
                        <div class="col-lg-6">
                            <div class="ops-users-group">
                                <div class="ops-users-group-title">Empresas sob responsabilidade</div>
                                @if ($user->exists)
                                    <div class="row g-2 mb-2">
                                        <div class="col-9">
                                            <select class="form-select" wire:model="companySelect" aria-label="Empresa sob responsabilidade">
                                                <option value="">Selecione a empresa</option>
                                                @foreach ($companyList ?? [] as $cList)
                                                    <option value="{{ $cList->id }}">{{ $cList->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-3 d-grid">
                                            <button type="button" class="btn btn-outline-primary btn-dash" wire:click="addCompany"><i class="ri-add-line" aria-hidden="true"></i> Adicionar</button>
                                        </div>
                                    </div>
                                    <table class="table mp-table align-middle mb-0">
                                        <tbody>
                                            @forelse ($user->Companies as $toCompany)
                                                <tr wire:key="company-list-{{ $toCompany->id }}">
                                                    <td>{{ $toCompany->name ?: 'Desconhecida' }}</td>
                                                    <td class="text-end"><button type="button" class="btn btn-outline-danger btn-sm" wire:click="removeCompany('{{ $toCompany->id }}')"><i class="ri-delete-bin-line" aria-hidden="true"></i> Tirar</button></td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="2" class="ops-person-sub">Nenhuma empresa vinculada.</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                @else
                                    <p class="ops-person-sub mb-0">Disponível depois de criar o usuário (em “Editar”).</p>
                                @endif
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <div class="ops-users-group">
                                <div class="ops-users-group-title">Bases de construção</div>
                                <div class="row g-2 mb-2">
                                    <div class="col-md-5">
                                        <select class="form-select" wire:model.live="regionGroupSelect" aria-label="Região">
                                            <option value="">Região</option>
                                            @foreach ($regionGroupList as $regionOption)
                                                <option value="{{ $regionOption }}">{{ $regionOption }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <select class="form-select" wire:model.live="baseConstructionSelect" @disabled(!$regionGroupSelect) aria-label="Base de construção">
                                            <option value="">Base</option>
                                            @foreach ($baseConstructionList as $baseOption)
                                                <option value="{{ $baseOption }}">{{ $baseOption }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-3 d-grid">
                                        <button type="button" class="btn btn-outline-primary btn-dash" wire:click="addRegion"><i class="ri-add-line" aria-hidden="true"></i> Adicionar</button>
                                    </div>
                                </div>
                                <table class="table mp-table align-middle mb-0">
                                    <tbody>
                                        @forelse ($temporaryRegions as $selectedRegion)
                                            <tr wire:key="user-regional-{{ md5($selectedRegion) }}">
                                                <td>{{ $selectedRegion }}</td>
                                                <td class="text-end"><button type="button" class="btn btn-outline-danger btn-sm" wire:click="removeRegion('{{ addslashes($selectedRegion) }}')"><i class="ri-delete-bin-line" aria-hidden="true"></i> Tirar</button></td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="2" class="ops-person-sub">Nenhuma base vinculada.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                @endif

                {{-- 6. Revisão --}}
                @if ($step === 'summary')
                    @php
                        $chosenRoles = collect($this->permissionGroups())->flatten(1)->filter(fn ($p) => (bool) $user->{$p['key']})->pluck('label');
                        $companyName = collect($companyList ?? [])->firstWhere('id', $user->company_id)?->name;
                        $contractNum = collect($contractList ?? [])->firstWhere('id', $contract)?->number;
                        $activityCnt = $user->exists ? $user->ToServices->count() : count($temporaryServices);
                    @endphp
                    <p class="ops-modal-note">Confira antes de {{ $mode === 'reactivate' ? 'reativar' : 'criar' }}. A senha inicial é temporária, gerada só para esta pessoa; no fim você copia o acesso para mandar à pessoa.</p>
                    <dl class="ops-modal-meta ops-users-facts ops-users-summary">
                        <div><dt>Nome</dt><dd>{{ $user->name }}</dd></div>
                        <div><dt>E-mail</dt><dd>{{ $user->email }}</dd></div>
                        <div><dt>Matrícula</dt><dd>{{ $user->Registration ?: '—' }}</dd></div>
                        <div><dt>Empresa</dt><dd>{{ $companyName ?? '—' }}</dd></div>
                        <div><dt>Contrato</dt><dd>{{ $contractNum ?? 'Sem contrato' }}</dd></div>
                        <div><dt>Perfis</dt><dd>{{ $chosenRoles->implode(', ') ?: 'Nenhum' }}</dd></div>
                        <div><dt>Atividades</dt><dd>{{ $activityCnt ?: 'Nenhuma' }}</dd></div>
                        <div><dt>Bases</dt><dd>{{ implode(', ', $temporaryRegions) ?: 'Nenhuma' }}</dd></div>
                        @if ($notDuplicate && $duplicateJustification !== '')
                            <div><dt>Justificativa</dt><dd>{{ $duplicateJustification }}</dd></div>
                        @endif
                    </dl>
                    @error('duplicateJustification')<p class="ops-modal-note ops-users-warn">{{ $message }}</p>@enderror
                @endif
            @endif

            <x-slot name="footer">
                @if ($done)
                    <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="closeAll">Fechar</button>
                @else
                    @if ($user->exists)
                        <button type="button" class="btn btn-outline-primary btn-dash me-auto" data-ops-copy="{{ $accessText }}" data-ops-copy-message="Acesso de {{ $user->name }} copiado. Cole no Teams.">
                            <i class="ri-file-copy-line" aria-hidden="true"></i> Copiar acesso
                        </button>
                        @if ($isEdit)
                            <button type="button" class="btn btn-outline-warning btn-dash" wire:click="resetPassword" title="Gera uma senha temporária nova ao salvar">
                                <i class="ri-key-2-line" aria-hidden="true"></i> Redefinir senha
                            </button>
                        @endif
                    @endif

                    <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="closeAll">Cancelar</button>

                    @if (!$isEdit && $stepIndex > 0)
                        <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="back"><i class="ri-arrow-left-line" aria-hidden="true"></i> Voltar</button>
                    @endif

                    @if ($isEdit)
                        <button type="button" class="btn btn-primary btn-dash" wire:click="Save" wire:loading.attr="disabled"><i class="ri-save-line" aria-hidden="true"></i> Salvar</button>
                    @elseif ($isLast)
                        <button type="button" class="btn btn-primary btn-dash" wire:click="Save" wire:loading.attr="disabled">
                            <i class="ri-user-follow-line" aria-hidden="true"></i> {{ $mode === 'reactivate' ? 'Reativar usuário' : 'Criar usuário' }}
                        </button>
                    @elseif ($step !== 'review')
                        <button type="button" class="btn btn-primary btn-dash" wire:click="next" wire:loading.attr="disabled">Continuar <i class="ri-arrow-right-line" aria-hidden="true"></i></button>
                    @endif
                @endif
            </x-slot>
        </x-ops.modal>
    @endif
</div>
