@php
    $confirmAction = $confirming['action'] ?? null;
    $panelTitle    = ['active' => 'Empresas ativas', 'inactive' => 'Empresas inativas', 'all' => 'Todas as empresas'][$tab] ?? 'Empresas';
    $number        = fn (int $n) => number_format($n, 0, ',', '.');
@endphp

{{-- EMPRESAS, UNIDADES E CONTRATOS (lista de controle, tela única). Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md §10; regras: docs/admin/EMPRESAS.md. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero class="ops-hero--control" eyebrow="Administração · Cadastros" title="Empresas e contratos"
        subtitle="Empresas, unidades, contratos e atividades liberadas em um lugar só. Clique em Editar para abrir o cadastro completo.">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="export" wire:loading.attr="disabled" wire:target="export">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="$dispatchTo('admin.company.bulk', 'openBulk')">
                <i class="ri-file-upload-line" aria-hidden="true"></i> Planilha em massa
            </button>
            <button type="button" class="btn btn-primary btn-sm btn-dash" data-tour="emp.nova" wire:click="newCompany">
                <i class="ri-add-line" aria-hidden="true"></i> Nova empresa
            </button>
        </div>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Resumo das empresas" data-tour="emp.cartoes">
        <x-ops.stat tone="teal" label="Ativas" :value="$number($counts['active'])" icon="ri-building-4-line" :active="$tab === 'active' && $term === ''"
            wire:click.prevent="setTab('active')" title="Mostrar as empresas ativas" />
        <x-ops.stat tone="green" label="Contrato vigente" :value="$number($counts['valid'])" icon="ri-checkbox-circle-line" :active="$term === 'valid'"
            wire:click.prevent="toggleTerm('valid')" title="Vence em mais de 60 dias ou não tem data de validade" />
        <x-ops.stat tone="amber" label="Contrato vencendo" :value="$number($counts['soon'])" icon="ri-time-line" :active="$term === 'soon'"
            wire:click.prevent="toggleTerm('soon')" title="O último contrato vence em até 60 dias" />
        <x-ops.stat tone="red" label="Contrato vencido" :value="$number($counts['expired'])" icon="ri-alarm-warning-line" :active="$term === 'expired'"
            wire:click.prevent="toggleTerm('expired')" title="Todos os contratos já venceram" />
        <x-ops.stat tone="muted" label="Sem contrato" :value="$number($counts['none'])" icon="ri-file-forbid-line" :active="$term === 'none'"
            wire:click.prevent="toggleTerm('none')" title="Nenhum contrato cadastrado" />
        <x-ops.stat tone="muted" label="Inativas" :value="$number($counts['inactive'])" icon="ri-forbid-line" :active="$tab === 'inactive'"
            wire:click.prevent="setTab('inactive')" title="Empresas desativadas: dá para reativar" />
    </section>

    <section class="ops-toolbar" aria-label="Filtros das empresas">
        <div class="ops-toolbar-row">
            <x-ops.search data-tour="emp.busca" wire:model.live.debounce.500ms="search" placeholder="Empresa, contrato, município, e-mail ou atividade…" label="Buscar empresa ou contrato" />
            <x-ops.segmented name="companiesTab" label="Situação da empresa" wire:model.live="tab" :options="['active' => 'Ativas', 'inactive' => 'Inativas', 'all' => 'Todas']" />
            <span class="ops-toolbar-spacer"></span>
            @if ($hasCriteria || $tab !== 'active')
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>

        @if ($this->hasListFilters())
            <div class="ops-toolbar-row"><x-ops.chips :chips="$this->listFilterChips()" /></div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Empresas">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">{{ $panelTitle }}</h2>
                <div class="mp-panel-sub">{{ $number($companies->total()) }} {{ $companies->total() === 1 ? 'empresa ou unidade' : 'empresas e unidades' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <span class="mp-panel-sub" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="8" />

        <div wire:loading.delay.class="d-none">
            @if ($companies->isEmpty())
                <x-closure.empty-state icon="ri-building-4-line"
                    :title="$hasCriteria ? 'Nenhuma empresa com esses critérios' : 'Nenhuma empresa nesta situação'"
                    :text="$hasCriteria ? 'Mude a busca ou limpe os filtros.' : 'Use “Nova empresa” para cadastrar.'" />
            @else
                <div class="ops-table-wrap">
                    <table class="ops-table">
                        <colgroup>
                            <col style="width: 245px">
                            <col style="width: 115px">
                            <col style="width: 200px">
                            <col style="width: 145px">
                            <col style="width: 120px">
                            <col style="width: 175px">
                            <col style="width: 80px">
                            <col style="width: 90px">
                            <col style="width: 140px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th class="is-left">Empresa</th>
                                <th class="is-left">Município</th>
                                <th class="is-left">Contato</th>
                                <th>Contrato</th>
                                <th>Validade</th>
                                <th class="is-left">Atividades</th>
                                <th>Usuários</th>
                                <th>Situação</th>
                                <th><span class="visually-hidden">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($companies as $company)
                                @php
                                    $address    = $company->Address->first();
                                    $contracts  = $company->contracts->sortByDesc(fn ($c) => $c->date_end ?? '9999-12-31')->values();
                                    $current    = $contracts->first();
                                    $activities = $contracts->flatMap->services->unique('id')->pluck('service')->values();
                                    $kinds      = $current ? implode(' e ', array_filter([$current->service ? 'Serviços' : null, $current->construction ? 'Construção' : null])) : '';
                                @endphp
                                <tr wire:key="company-{{ $company->id }}">
                                    <td class="is-left">
                                        <div @class(['ops-person', 'ops-company-unit' => $company->parent_id])>
                                            <span class="ops-logo"><img src="{{ $company->logo_url }}" alt="" loading="lazy"></span>
                                            <div class="min-w-0">
                                                <div class="ops-person-name">{{ $company->name }}</div>
                                                <div class="ops-person-sub">
                                                    @if ($company->parent)
                                                        Unidade de {{ $company->parent->name }}
                                                    @elseif ($company->branches_count)
                                                        Matriz · {{ $company->branches_count }} {{ $company->branches_count === 1 ? 'unidade' : 'unidades' }}
                                                    @else
                                                        {{ $address?->street ?: 'Sem endereço cadastrado' }}
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="is-left">
                                        @if ($address?->city)
                                            <div>{{ $address->city }}</div>
                                            <div class="ops-person-sub">{{ $address->uf }}</div>
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td class="is-left">
                                        <div class="text-truncate" title="{{ $company->email }}">{{ $company->email ?: '—' }}</div>
                                        <div class="ops-person-sub">{{ $company->telephone }}</div>
                                    </td>
                                    <td>
                                        @if ($current)
                                            <button type="button" class="ops-company-contract" wire:click="edit('{{ $company->id }}', 'contratos')" title="Ver os contratos de {{ $company->name }}">{{ $current->number }}</button>
                                            <div class="ops-person-sub">{{ $kinds ?: 'Sem tipo' }}@if ($contracts->count() > 1) · mais {{ $contracts->count() - 1 }}@endif</div>
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <x-ops.date :date="$company->contract_end" due :tone="\App\Support\Ops\ContractTerm::tone($company->contract_end)"
                                            hint="Validade do contrato que termina por último: amarelo a partir de 60 dias do fim, vermelho depois de vencido" />
                                    </td>
                                    <td class="is-left">
                                        @if ($activities->isEmpty())
                                            <span class="ops-empty">—</span>
                                        @else
                                            <div class="ops-person-sub" title="{{ $activities->implode(', ') }}">{{ $activities->take(2)->implode(', ') }}@if ($activities->count() > 2) e mais {{ $activities->count() - 2 }}@endif</div>
                                        @endif
                                    </td>
                                    <td>{{ $number((int) $company->to_users_count) }}</td>
                                    <td>
                                        @if ($company->trashed())
                                            <x-ops.badge tone="red" label="Inativa" :hint="'Desativada em ' . $company->deleted_at->format('d/m/Y')" />
                                        @else
                                            <x-ops.badge tone="green" label="Ativa" />
                                        @endif
                                    </td>
                                    <td class="is-right">
                                        <div class="d-inline-flex align-items-center gap-1" data-tour="emp.acoes">
                                            @if ($company->trashed())
                                                <button type="button" class="btn btn-outline-success btn-sm ops-action" wire:click="ask('reactivate', '{{ $company->id }}')"><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Reativar</button>
                                            @else
                                                <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click="edit('{{ $company->id }}')"><i class="ri-edit-2-line" aria-hidden="true"></i> Editar</button>
                                                <div class="dropdown ops-row-actions">
                                                    <button class="btn btn-outline-secondary btn-sm ops-row-menu" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações para {{ $company->name }}"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                                    <ul class="dropdown-menu dropdown-menu-end">
                                                        <li><button type="button" class="dropdown-item" wire:click="edit('{{ $company->id }}', 'contratos')"><i class="ri-file-text-line align-middle"></i> Contratos e atividades</button></li>
                                                        <li><button type="button" class="dropdown-item" wire:click="edit('{{ $company->id }}', 'unidades')"><i class="ri-git-branch-line align-middle"></i> Unidades</button></li>
                                                        <li><button type="button" class="dropdown-item" wire:click="edit('{{ $company->id }}', 'permissoes')"><i class="ri-shield-keyhole-line align-middle"></i> Permissões da parceira</button></li>
                                                        <li><button type="button" class="dropdown-item" wire:click="edit('{{ $company->id }}', 'massa')"><i class="ri-team-line align-middle"></i> Cadastrar usuários por ficha</button></li>
                                                        <li><hr class="dropdown-divider"></li>
                                                        <li><button type="button" class="dropdown-item text-danger" wire:click="ask('deactivate', '{{ $company->id }}')"><i class="ri-forbid-line align-middle"></i> Desativar empresa</button></li>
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

                <x-ops.pager :paginator="$companies" :per-page="$perPage" :sizes="[25, 50, 100]" />
            @endif
        </div>
    </section>

    @if ($confirming)
        <x-ops.modal :title="$confirmAction === 'deactivate' ? 'Desativar empresa' : 'Reativar empresa'" :eyebrow="$confirming['name']" close="cancelConfirmation">
            <p class="ops-modal-note mb-0">
                @if ($confirmAction === 'deactivate')
                    A empresa sai das listas e não recebe mais obras. Nada é apagado: endereços, centros e contratos ficam guardados e voltam se ela for reativada.
                    Só dá para desativar quem não tem usuário com acesso nem unidade ativa.
                @else
                    A empresa volta às listas com os endereços, centros e contratos que já tinha. Confira a validade do contrato depois de reativar.
                @endif
            </p>
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="cancelConfirmation">Cancelar</button>
                <button type="button" class="btn {{ $confirmAction === 'deactivate' ? 'btn-danger' : 'btn-primary' }} btn-dash" wire:click="confirm" wire:loading.attr="disabled">
                    {{ $confirmAction === 'deactivate' ? 'Desativar' : 'Reativar' }}
                </button>
            </x-slot>
        </x-ops.modal>
    @endif

    @livewire('admin.company.create', key('company-create'))
    @livewire('admin.company.action.update', key('company-editor'))
    @livewire('admin.company.bulk', key('company-bulk'))
</div>
