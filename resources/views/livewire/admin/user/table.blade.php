@php
    $presFilter    = $this->filterValues('presence');
    $confirmAction = $confirming['action'] ?? null;
    $panelTitle    = ['active' => 'Usuários com acesso', 'deleted' => 'Usuários removidos', 'all' => 'Todos os usuários'][$tab] ?? 'Usuários';
@endphp

{{-- GESTÃO DE USUÁRIOS (lista de controle). Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md §10; regras: docs/admin/USUARIOS.md. --}}
<div class="closure-dash my-panel ops-list ops-control" x-data="opsSelection()">

    <x-ops.hero class="ops-hero--control" eyebrow="Administração · Cadastros" title="Gestão de usuários"
        subtitle="Quem acessa o sistema, com qual perfil, empresa e atividades. Antes de cadastrar, o assistente confere se a pessoa já existe.">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            <button type="button" class="btn btn-light btn-sm btn-dash" data-tour="usu.senhas" wire:click="askPending" title="Gera e lista as senhas de quem ainda não trocou a temporária (no recorte da lista)">
                <i class="ri-key-2-line" aria-hidden="true"></i> Senhas de quem não trocou
            </button>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="export" wire:loading.attr="disabled" wire:target="export">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
            <button type="button" class="btn btn-primary btn-sm btn-dash" data-tour="usu.novo" wire:click="newUser">
                <i class="ri-user-add-line" aria-hidden="true"></i> Novo usuário
            </button>
        </div>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Resumo dos usuários">
        <x-ops.stat tone="teal" label="Com acesso" :value="number_format($counts['active'], 0, ',', '.')" icon="ri-team-line" :active="$tab === 'active' && $presFilter === []"
            wire:click.prevent="setTab('active')" title="Mostrar quem tem acesso" />
        <x-ops.stat tone="green" label="Online agora" :value="number_format($counts['online'], 0, ',', '.')" icon="ri-wifi-line" :active="$tab === 'active' && $presFilter === ['online']"
            wire:click.prevent="quickPresence('online')" title="Filtrar quem está conectado" />
        <x-ops.stat tone="amber" label="Nunca acessaram" :value="number_format($counts['never'], 0, ',', '.')" icon="ri-user-unfollow-line" :active="$tab === 'active' && $presFilter === ['never']"
            wire:click.prevent="quickPresence('never')" title="Filtrar quem ainda não entrou no sistema" />
        <x-ops.stat tone="red" label="Removidos" :value="number_format($counts['deleted'], 0, ',', '.')" icon="ri-forbid-line" :active="$tab === 'deleted'"
            wire:click.prevent="setTab('deleted')" title="Ver quem saiu: dá para reativar o cadastro antigo" />
    </section>

    <section class="ops-toolbar" aria-label="Filtros dos usuários">
        <div class="ops-toolbar-row">
            <x-ops.search data-tour="usu.busca" wire:model.live.debounce.500ms="search" placeholder="Nome (mesmo incompleto), e-mail, matrícula ou ID…" label="Buscar usuário">
                <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="openBulk" title="Busca em massa: cole vários e-mails, matrículas ou IDs" aria-label="Busca em massa">
                    <i class="ri-list-check-2" aria-hidden="true"></i>
                </button>
            </x-ops.search>

            <x-ops.segmented name="usersTab" label="Situação do acesso" wire:model.live="tab" :options="['active' => 'Com acesso', 'deleted' => 'Removidos', 'all' => 'Todos']" />

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria || $tab !== 'active')
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>

        @if ($this->hasListFilters() || $bulk !== [])
            <div class="ops-toolbar-row">
                <x-ops.chips :chips="$this->listFilterChips()" />
                @if ($bulk !== [])
                    <button type="button" class="ops-chip" wire:click="clearBulk" title="Remover a busca em massa">
                        Busca em massa: {{ count($bulk) }} {{ count($bulk) === 1 ? 'item' : 'itens' }} <i class="ri-close-line" aria-hidden="true"></i>
                    </button>
                @endif
            </div>
        @endif
    </section>

    @if (trim($search) !== '')
        <p class="ops-users-hint"><i class="ri-magic-line" aria-hidden="true"></i>
            Busca por contexto: acha o nome escrito de outro jeito, incompleto ou com erro, e-mails e nomes antigos. Os mais parecidos vêm primeiro.</p>
    @endif

    <section class="mp-panel" aria-label="Usuários">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">{{ $panelTitle }}</h2>
                <div class="mp-panel-sub">{{ number_format($users->total(), 0, ',', '.') }} {{ $users->total() === 1 ? 'usuário' : 'usuários' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <span class="mp-panel-sub" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="7" />

        <div wire:loading.delay.class="d-none">
            @if ($users->isEmpty())
                <x-closure.empty-state icon="ri-team-line"
                    :title="$hasCriteria ? 'Ninguém encontrado com esses critérios' : ($tab === 'deleted' ? 'Ninguém removido' : 'Nenhum usuário cadastrado')"
                    :text="$hasCriteria ? 'Tente parte do nome, só o sobrenome ou o e-mail antigo; ou veja também os removidos.' : 'Use “Novo usuário” para cadastrar.'" />
                @if ($hasCriteria && $tab === 'active')
                    <div class="text-center pb-3">
                        <button type="button" class="btn btn-outline-secondary btn-sm btn-dash" wire:click="setTab('all')"><i class="ri-search-eye-line" aria-hidden="true"></i> Procurar também nos removidos</button>
                    </div>
                @endif
            @else
                <div class="ops-table-wrap">
                    <table class="ops-table">
                        <colgroup>
                            <col style="width: 44px">
                            <col style="width: 300px">
                            <col style="width: 200px">
                            <col style="width: 200px">
                            <col style="width: 180px">
                            <col style="width: 130px">
                            <col style="width: 130px">
                            <col style="width: 150px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th><span class="visually-hidden">Selecionar</span></th>
                                <th class="is-left">Usuário</th>
                                <th class="is-left">Empresa / contrato</th>
                                <th class="is-left">Perfis</th>
                                <th class="is-left">Atividades</th>
                                <th>Conexão</th>
                                <th>Último acesso</th>
                                <th><span class="visually-hidden">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($users as $user)
                                @php
                                    $isMe      = (string) $user->id === $meId;
                                    $isMaster  = (string) $user->id === $masterId;
                                    $removed   = $user->trashed();
                                    $online    = !$removed && (bool) $user->Watchdog?->watchdog;
                                    $initials  = collect(preg_split('/\s+/', trim((string) $user->name)))->filter()->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('');
                                    $userRoles = collect($roles)->filter(fn ($label, $key) => (bool) $user->{$key})->values();
                                    $services  = $user->ToServices;
                                    $match     = $matches[(string) $user->id] ?? null;
                                @endphp
                                <tr wire:key="user-{{ $user->id }}" @class(['ops-users-removed' => $removed])>
                                    <td><input class="form-check-input" type="checkbox" data-ops-row value="{{ $user->id }}" wire:model="selected" aria-label="Selecionar {{ $user->name }}" @change="recount()"></td>
                                    <td class="is-left">
                                        <div class="ops-person">
                                            <span class="ops-avatar" aria-hidden="true">{{ mb_strtoupper($initials) }}</span>
                                            <div class="min-w-0">
                                                <div class="ops-person-name">
                                                    {{ $user->name }}
                                                    @if ($isMe)<x-ops.badge sm tone="blue" label="Você" />@endif
                                                </div>
                                                <div class="ops-person-sub" title="{{ $user->email }}">{{ $user->email ?: '—' }}</div>
                                                <div class="ops-person-sub">
                                                    @if ($user->Registration) Matrícula {{ $user->Registration }} · @endif
                                                    <span class="ops-users-id" title="{{ $user->id }}">ID {{ \Illuminate\Support\Str::limit((string) $user->id, 8, '…') }}</span>
                                                </div>
                                                @if ($match && !in_array($match->reasons[0] ?? '', ['Nome', 'E-mail', 'Matrícula', 'ID'], true))
                                                    <div class="ops-users-why" title="{{ implode(' · ', $match->reasons) }}"><i class="ri-magic-line" aria-hidden="true"></i> {{ $match->reasons[0] }}</div>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td class="is-left">
                                        <div>{{ $user->Company?->name ?? '—' }}</div>
                                        <div class="ops-person-sub">{{ $user->Employee?->Contract?->number ? 'Contrato ' . $user->Employee->Contract->number : 'Sem contrato' }}</div>
                                    </td>
                                    <td class="is-left">
                                        <div class="ops-users-tags">
                                            @forelse ($userRoles->take(3) as $roleLabel)
                                                <x-ops.badge sm tone="muted" :label="$roleLabel" />
                                            @empty
                                                <span class="ops-person-sub">Sem perfil</span>
                                            @endforelse
                                            @if ($userRoles->count() > 3)
                                                <x-ops.badge sm tone="blue" :label="'+' . ($userRoles->count() - 3)" :hint="$userRoles->slice(3)->implode(', ')" />
                                            @endif
                                        </div>
                                    </td>
                                    <td class="is-left">
                                        @if ($services->isEmpty())
                                            <span class="ops-person-sub">Nenhuma</span>
                                        @else
                                            @php
                                                $serviceNames = $services->map(fn ($s) => ($s->Service?->service ?? '—') . ($s->dispatch ? ' (despacha)' : ''));
                                            @endphp
                                            <div class="ops-person-sub" title="{{ $serviceNames->implode(' · ') }}">{{ $serviceNames->take(2)->implode(', ') }}@if ($services->count() > 2) e mais {{ $services->count() - 2 }}@endif</div>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($removed)
                                            <x-ops.badge tone="red" icon="ri-forbid-line" label="Removido" :hint="'Removido em ' . optional($user->deleted_at)->format('d/m/Y H:i')" />
                                        @elseif ($online)
                                            <x-ops.badge tone="green" icon="ri-wifi-line" label="Online" />
                                        @elseif (!$user->Watchdog)
                                            <x-ops.badge tone="amber" icon="ri-time-line" label="Nunca acessou" />
                                        @elseif ($user->first_pass)
                                            <x-ops.badge tone="amber" icon="ri-key-2-line" label="Trocar senha" hint="Ainda está com a senha temporária" />
                                        @else
                                            <x-ops.badge tone="muted" label="Offline" />
                                        @endif
                                    </td>
                                    <td><x-ops.date :date="$user->Watchdog?->updated_at" :time="true" /></td>
                                    <td class="is-right">
                                        <div class="d-inline-flex align-items-center gap-1" data-tour="usu.acoes">
                                            @if ($removed)
                                                <button type="button" class="btn btn-outline-success btn-sm ops-action" wire:click="ask('restore', '{{ $user->id }}')"><i class="ri-user-follow-line" aria-hidden="true"></i> Reativar</button>
                                            @elseif (!$isMaster || $isMe)
                                                <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click="edit('{{ $user->id }}')"><i class="ri-edit-2-line" aria-hidden="true"></i> Editar</button>
                                            @endif

                                            @if (!$removed)
                                                <div class="dropdown ops-row-actions">
                                                    <button class="btn btn-outline-secondary btn-sm ops-row-menu" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações para {{ $user->name }}"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                                    <ul class="dropdown-menu dropdown-menu-end">
                                                        <li>
                                                            <button type="button" class="dropdown-item" data-ops-copy="{{ \App\Support\Users\AccessMessage::for($user) }}" data-ops-copy-message="Acesso de {{ $user->name }} copiado. Cole no Teams.">
                                                                <i class="ri-file-copy-line align-middle"></i> Copiar acesso
                                                            </button>
                                                        </li>
                                                        <li><button type="button" class="dropdown-item" wire:click="ask('reset_password', '{{ $user->id }}')"><i class="ri-key-2-line align-middle"></i> Redefinir senha</button></li>
                                                        @if ($isSuperAdm && !$isMaster && !$isMe)
                                                            <li><a class="dropdown-item" href="{{ route('impersonate', $user->id) }}"><i class="ri-eye-line align-middle"></i> Ver o sistema como ele</a></li>
                                                        @endif
                                                        @if (!$isMe && !$isMaster)
                                                            <li><hr class="dropdown-divider"></li>
                                                            <li><button type="button" class="dropdown-item text-danger" wire:click="ask('remove', '{{ $user->id }}')"><i class="ri-forbid-line align-middle"></i> Remover acesso</button></li>
                                                        @endif
                                                    </ul>
                                                </div>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-ops.pager :paginator="$users" :per-page="$perPage" :sizes="[25, 50, 100]" />
            @endif
        </div>

        <div wire:ignore>
            <x-ops.selection-bar>
                <button type="button" class="btn btn-light btn-sm" wire:click="editSelected"><i class="ri-user-settings-line" aria-hidden="true"></i> Alterar em massa</button>
                <button type="button" class="btn btn-light btn-sm" wire:click="askSelected('reset_password')"><i class="ri-key-2-line" aria-hidden="true"></i> Redefinir senhas</button>
                <button type="button" class="btn btn-light btn-sm" wire:click="askSelected('restore')"><i class="ri-user-follow-line" aria-hidden="true"></i> Reativar</button>
                <button type="button" class="btn btn-danger btn-sm" wire:click="askSelected('remove')"><i class="ri-forbid-line" aria-hidden="true"></i> Remover</button>
            </x-ops.selection-bar>
        </div>
    </section>

    {{-- Confirmação: explica o que muda antes de qualquer alteração de acesso. --}}
    @if ($confirming)
        <x-ops.modal :title="$actions[$confirmAction]" eyebrow="Usuários" close="cancelConfirmation">
            <p class="ops-modal-note">
                @switch($confirmAction)
                    @case('remove')
                        A pessoa <strong>perde o acesso imediatamente</strong>. Nada é apagado: o histórico fica guardado e, se ela voltar, o cadastro é reativado (não crie outro).
                        @break
                    @case('restore')
                        A pessoa volta a entrar com a senha que já tinha. Se mudou de empresa, ajuste em “Editar” depois de reativar.
                        @break
                    @case('reissue_pending')
                        Gera uma <strong>senha temporária nova</strong> para quem está ativo e <strong>ainda não trocou</strong> a senha, dentro da busca e dos filtros da lista. A senha anterior deixa de valer.
                        Quem já trocou não entra; para incluir alguém, redefina a senha dele antes. Depois, copie ou baixe a lista.
                        @break
                    @case('reset_password')
                        Cada pessoa recebe uma <strong>senha temporária nova, só dela</strong>, e no próximo acesso precisará criar a própria. Depois, use “Copiar acesso” no menu de cada uma para mandar.
                        @break
                @endswitch
            </p>

            <div class="fw-semibold small mb-1">{{ $confirmUsers->count() === 1 ? 'Usuário' : $confirmUsers->count() . ' usuários' }}</div>
            <ul class="list-unstyled mb-0">
                @foreach ($confirmUsers->take(8) as $target)
                    <li class="ops-person-sub">{{ $target->name }} · {{ $target->email }}</li>
                @endforeach
                @if ($confirmUsers->count() > 8)
                    <li class="ops-person-sub">e mais {{ $confirmUsers->count() - 8 }}…</li>
                @endif
            </ul>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="cancelConfirmation">Cancelar</button>
                <button type="button" class="btn {{ $confirmAction === 'remove' ? 'btn-danger' : 'btn-primary' }} btn-dash" wire:click="confirm" wire:loading.attr="disabled">Confirmar</button>
            </x-slot>
        </x-ops.modal>
    @endif

    @if ($issued)
        <x-users.issued-passwords :issued="$issued" close="closeIssued" download="downloadIssued" />
    @endif

    {{-- Busca em massa: lista exata de e-mails, matrículas ou IDs. --}}
    @if ($bulkOpen)
        <x-ops.modal title="Busca em massa" eyebrow="Usuários" close="closeBulk">
            <p class="ops-modal-note">Cole um por linha (ou separados por vírgula): e-mail, matrícula ou ID. A lista mostra só quem for encontrado.</p>
            <label class="form-label" for="usersBulkText">E-MAILS, MATRÍCULAS OU IDS</label>
            <textarea id="usersBulkText" class="form-control" rows="8" wire:model="bulkText"></textarea>
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="closeBulk">Fechar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="applyBulk"><i class="ri-search-line" aria-hidden="true"></i> Buscar</button>
            </x-slot>
        </x-ops.modal>
    @endif

    @livewire('admin.user.actions.usuario', key('admin-user-editor'))
    @livewire('admin.user.actions.usuario-mass', key('admin-user-mass'))
</div>
