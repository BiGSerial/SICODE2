@php
    $initials = fn (?string $name) => $name ? mb_strtoupper(collect(preg_split('/\s+/', trim($name)))->filter(fn ($w) => mb_strlen($w) > 2)->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('')) : '?';
    $fmt      = fn (int $n) => number_format($n, 0, ',', '.');
@endphp

{{-- EQUIPE N1 / N2 (Qualidade → Configuração). Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md. Regras: App\Services\Quality\QualityTeamService. --}}
<div class="closure-dash my-panel ops-list quality-config">

    <x-ops.hero eyebrow="Qualidade · Configuração" title="Equipe N1 / N2"
        subtitle="Quem atua na Qualidade de cada empresa. O N1 despacha as obras aos usuários e analisa; o N2 aprova, devolve e encerra. Cada pessoa só enxerga as empresas em que está na equipe.">
        <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="openAdd"><i class="ri-user-add-line" aria-hidden="true"></i> Adicionar à equipe</button>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Resumo da equipe">
        <x-ops.stat tone="teal" icon="ri-team-line" label="Pessoas na equipe" :value="$fmt($stats['people'])" :active="$view === 'pessoas'"
            wire:click="showPeople" title="Ver a lista de pessoas" />
        <x-ops.stat tone="green" icon="ri-shield-check-line" label="Empresas com N1 e N2" :value="$fmt($stats['covered'])" :active="$view === 'empresas' && $gap === ''"
            wire:click="$set('view', 'empresas')" title="Ver a cobertura por empresa" />
        <x-ops.stat :tone="$stats['noN1'] ? 'amber' : 'muted'" icon="ri-user-unfollow-line" label="Empresas sem N1" :value="$fmt($stats['noN1'])" :active="$gap === 'n1'"
            wire:click="showGap('n1')" title="Empresas sem ninguém para despachar as obras" />
        <x-ops.stat :tone="$stats['noN2'] ? 'red' : 'muted'" icon="ri-user-forbid-line" label="Empresas sem N2" :value="$fmt($stats['noN2'])" :active="$gap === 'n2'"
            wire:click="showGap('n2')" title="Empresas sem ninguém para aprovar e encerrar" />
    </section>

    <section class="ops-toolbar" aria-label="Filtros da equipe">
        <div class="ops-toolbar-row">
            <x-ops.segmented name="teamView" label="Ver por" wire:model.live="view" :options="['pessoas' => 'Pessoas', 'empresas' => 'Por empresa']" />

            @if ($view === 'pessoas')
                <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar por nome, e-mail ou empresa…" label="Buscar na equipe" />

                <select class="form-select form-select-sm quality-config-select" wire:model.live="company" aria-label="Empresa">
                    <option value="">Todas as empresas</option>
                    @foreach ($companyOptions as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </select>

                <x-ops.segmented name="teamRole" label="Papel" wire:model.live="role" :options="['' => 'N1 e N2', 'N1' => 'Só N1', 'N2' => 'Só N2']" />
                <x-ops.segmented name="teamStatus" label="Situação" wire:model.live="status" :options="['active' => 'Na equipe', 'inactive' => 'Sem papel', 'all' => 'Todos']" />
            @endif

            <span class="ops-toolbar-spacer"></span>

            @if ($this->hasCriteria())
                <button type="button" class="ops-chips-clear" wire:click="clearFilters"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>
    </section>

    @if ($view === 'pessoas')
        <section class="mp-panel" aria-label="Pessoas da equipe">
            <div class="mp-panel-head">
                <div>
                    <h2 class="mp-panel-title">Pessoas</h2>
                    <div class="mp-panel-sub">{{ $fmt($rows->count()) }} {{ $rows->count() === 1 ? 'vínculo' : 'vínculos' }} pessoa × empresa · ligue ou desligue o N1 e o N2 direto na linha</div>
                </div>
                <span class="mp-pill" wire:loading.delay>Atualizando…</span>
            </div>

            @if ($rows->isEmpty())
                <x-closure.empty-state icon="ri-team-line"
                    :title="$this->hasCriteria() ? 'Ninguém com esses filtros' : 'Ninguém na equipe ainda'"
                    :text="$this->hasCriteria() ? 'Ajuste ou limpe os filtros.' : 'Use “Adicionar à equipe”: escolha a empresa, marque as pessoas e o papel de cada uma.'" />
            @else
                <div class="table-responsive">
                    <table class="table mp-table align-middle mb-0">
                        <colgroup>
                            <col>
                            <col style="width: 24%">
                            <col style="width: 150px">
                            <col style="width: 150px">
                            <col style="width: 120px">
                            <col style="width: 70px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Pessoa</th>
                                <th>Empresa</th>
                                <th title="Despacha as obras aos usuários e analisa">N1 · despacha e analisa</th>
                                <th title="Aprova, devolve ao N1 e encerra">N2 · aprova e encerra</th>
                                <th>Desde</th>
                                <th><span class="visually-hidden">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr wire:key="team-{{ $row['key'] }}" @class(['quality-config-off' => !$row['active']])>
                                    <td>
                                        <div class="ops-person">
                                            <span class="ops-avatar" aria-hidden="true">{{ $initials($row['user']?->name) }}</span>
                                            <div class="min-w-0">
                                                <div class="ops-person-name">{{ $row['user']?->name ?? 'Usuário removido' }}
                                                    @if ($row['user']?->trashed())<x-ops.badge sm tone="red" label="Sem acesso ao sistema" />@endif
                                                    @unless ($row['active'])<x-ops.badge sm tone="muted" label="Sem papel" hint="Não vê a Qualidade desta empresa" />@endunless
                                                </div>
                                                <div class="ops-person-sub" title="{{ $row['user']?->email }}">{{ $row['user']?->email ?? '—' }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div>{{ $row['company']?->name ?? '—' }}</div>
                                        @if ($row['user'] && $row['user']->company_id !== $row['company_id'])
                                            <div class="ops-person-sub" title="A pessoa é de outra empresa no cadastro de usuários">Usuário de {{ $row['user']->Company?->name ?? 'outra empresa' }}</div>
                                        @endif
                                    </td>
                                    @foreach (['N1' => 'n1', 'N2' => 'n2'] as $roleKey => $field)
                                        <td>
                                            <label class="form-check form-switch quality-config-switch mb-0">
                                                <input class="form-check-input" type="checkbox" role="switch" @checked($row[$field])
                                                    wire:click="toggleRole('{{ $row['user_id'] }}', '{{ $row['company_id'] }}', '{{ $roleKey }}', {{ $row[$field] ? 'false' : 'true' }})"
                                                    aria-label="{{ $roleKey }} de {{ $row['user']?->name }} em {{ $row['company']?->name }}">
                                                <span class="form-check-label">{{ $row[$field] ? 'Ligado' : 'Desligado' }}</span>
                                            </label>
                                        </td>
                                    @endforeach
                                    <td><x-ops.date :date="$row['since']" /></td>
                                    <td class="text-end">
                                        <div class="dropdown ops-row-actions">
                                            <button class="btn btn-outline-secondary btn-sm ops-row-menu" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações para {{ $row['user']?->name }}"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                <li><button type="button" class="dropdown-item" wire:click="$set('company', '{{ $row['company_id'] }}')"><i class="ri-building-line align-middle"></i> Ver só esta empresa</button></li>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <button type="button" class="dropdown-item text-danger" wire:click="remove('{{ $row['user_id'] }}', '{{ $row['company_id'] }}')"
                                                        data-confirm="Tirar <strong>{{ e($row['user']?->name) }}</strong> da equipe de <strong>{{ e($row['company']?->name) }}</strong>? Para só pausar, desligue o N1 e o N2." data-confirm-title="Remover da equipe" data-confirm-ok="Remover" data-confirm-danger>
                                                        <i class="ri-user-unfollow-line align-middle"></i> Remover da equipe
                                                    </button>
                                                </li>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @else
        <section class="mp-panel" aria-label="Cobertura por empresa">
            <div class="mp-panel-head">
                <div>
                    <h2 class="mp-panel-title">Cobertura por empresa</h2>
                    <div class="mp-panel-sub">
                        Empresas com obra na Qualidade ou com alguém na equipe.
                        @if ($gap === 'n1') Mostrando só as sem N1. @elseif ($gap === 'n2') Mostrando só as sem N2. @endif
                    </div>
                </div>
                <span class="mp-pill" wire:loading.delay>Atualizando…</span>
            </div>

            @if ($coverage->isEmpty())
                <x-closure.empty-state icon="ri-shield-check-line" title="Nenhuma empresa aqui" :text="$gap ? 'Todas as empresas já têm ' . strtoupper($gap) . '.' : 'Ainda não há obra nem equipe na Qualidade.'" />
            @else
                <div class="table-responsive">
                    <table class="table mp-table align-middle mb-0">
                        <colgroup>
                            <col>
                            <col style="width: 140px">
                            <col style="width: 140px">
                            <col style="width: 140px">
                            <col style="width: 190px">
                            <col style="width: 280px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Empresa</th>
                                <th>Obras na Qualidade</th>
                                <th>N1 ativos</th>
                                <th>N2 ativos</th>
                                <th>Situação</th>
                                <th><span class="visually-hidden">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($coverage as $item)
                                <tr wire:key="cov-{{ $item['company']->id }}">
                                    <td class="fw-bold">{{ $item['company']->name }}</td>
                                    <td>{{ $fmt($item['processes']) }}</td>
                                    <td>{{ $fmt($item['n1']) }}</td>
                                    <td>{{ $fmt($item['n2']) }}</td>
                                    <td>
                                        @if ($item['n1'] && $item['n2'])
                                            <x-ops.badge tone="green" icon="ri-check-line" label="Completa" />
                                        @elseif (!$item['n1'] && !$item['n2'])
                                            <x-ops.badge tone="red" icon="ri-error-warning-line" label="Sem N1 e sem N2" />
                                        @elseif (!$item['n1'])
                                            <x-ops.badge tone="amber" icon="ri-error-warning-line" label="Sem N1" hint="Ninguém despacha as obras desta empresa" />
                                        @else
                                            <x-ops.badge tone="red" icon="ri-error-warning-line" label="Sem N2" hint="Ninguém aprova nem encerra as obras desta empresa" />
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <button type="button" class="btn btn-outline-secondary btn-sm ops-action" wire:click="$set('company', '{{ $item['company']->id }}'); $set('view', 'pessoas')"><i class="ri-team-line" aria-hidden="true"></i> Ver equipe</button>
                                            <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click="openAdd('{{ $item['company']->id }}')"><i class="ri-user-add-line" aria-hidden="true"></i> Adicionar</button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif

    @if ($adding)
        <x-ops.modal eyebrow="Equipe N1 / N2" title="Adicionar à equipe" close="closeAdd" size="modal-lg">
            <p class="ops-modal-note">Escolha a empresa, marque as pessoas e o papel. Quem já está na equipe e ganha um papel novo só tem esse papel ligado; nada é desligado aqui.</p>

            <label class="form-label text-uppercase small fw-bold" for="team-add-company">1. Empresa</label>
            <select id="team-add-company" class="form-select @error('addCompany') is-invalid @enderror" wire:model.live="addCompany">
                <option value="">Selecione a empresa</option>
                @foreach ($allCompanies as $option)
                    <option value="{{ $option->id }}">{{ $option->name }}</option>
                @endforeach
            </select>
            @error('addCompany')<div class="invalid-feedback">{{ $message }}</div>@enderror

            <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mt-3">
                <label class="form-label text-uppercase small fw-bold mb-0">2. Pessoas @if (count($addUsers))<x-ops.badge sm tone="blue" :label="count($addUsers) . ' marcada(s)'" />@endif</label>
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="team-add-any" wire:model.live="addAnyCompany" @disabled(!$addCompany)>
                    <label class="form-check-label small" for="team-add-any">Mostrar usuários de outras empresas</label>
                </div>
            </div>

            @if (!$addCompany)
                <div class="ops-notice mt-2"><i class="ri-arrow-up-line" aria-hidden="true"></i> Escolha a empresa para ver as pessoas.</div>
            @else
                <div class="mt-2">
                    <x-ops.search wire:model.live.debounce.400ms="addSearch" placeholder="Filtrar por nome ou e-mail…" label="Filtrar pessoas" />
                </div>
                @if ($candidates->isEmpty())
                    <div class="ops-notice mt-2"><i class="ri-information-line" aria-hidden="true"></i>
                        {{ $addSearch !== '' ? 'Ninguém com esse nome.' : ($addAnyCompany ? 'Nenhum usuário disponível.' : 'Nenhum usuário desta empresa disponível. Ligue “Mostrar usuários de outras empresas” se a pessoa for de outra empresa.') }}
                    </div>
                @else
                    <div class="ops-settings-list quality-config-people mt-2">
                        @foreach ($candidates as $candidate)
                            <label class="ops-settings-item" wire:key="cand-{{ $candidate->id }}">
                                <input class="form-check-input mt-0" type="checkbox" value="{{ $candidate->id }}" wire:model="addUsers">
                                <span class="ops-avatar" aria-hidden="true">{{ $initials($candidate->name) }}</span>
                                <span class="min-w-0">
                                    <span class="ops-person-name d-block text-truncate">{{ $candidate->name }}</span>
                                    <span class="ops-person-sub d-block">{{ $addAnyCompany ? ($candidate->Company?->name ?? 'Sem empresa') : $candidate->email }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @if ($candidates->count() >= 60)
                        <div class="quality-hint mt-1">Mostrando os 60 primeiros. Filtre pelo nome para achar outra pessoa.</div>
                    @endif
                @endif
                @error('addUsers')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            @endif

            <label class="form-label text-uppercase small fw-bold mt-3">3. Papel</label>
            <div class="quality-config-choices">
                <label class="ops-status-card">
                    <span class="ops-status-card-head">
                        <input class="form-check-input mt-0" type="checkbox" value="N1" wire:model="addRoles">
                        <x-ops.badge tone="blue" label="N1" />
                        <span class="ops-status-card-name">Despacha e analisa</span>
                    </span>
                    <span class="quality-hint">Recebe as obras da empresa, despacha aos usuários e analisa o que voltou.</span>
                </label>
                <label class="ops-status-card">
                    <span class="ops-status-card-head">
                        <input class="form-check-input mt-0" type="checkbox" value="N2" wire:model="addRoles">
                        <x-ops.badge tone="teal" label="N2" />
                        <span class="ops-status-card-name">Aprova e encerra</span>
                    </span>
                    <span class="quality-hint">Decide o que o N1 enviou: aprova, devolve ao N1 ou encerra a Qualidade.</span>
                </label>
            </div>
            @error('addRoles')<div class="text-danger small mt-1">{{ $message }}</div>@enderror

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="closeAdd">Fechar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="saveAdd" wire:loading.attr="disabled" wire:target="saveAdd"><i class="ri-user-add-line" aria-hidden="true"></i> Adicionar à equipe</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
