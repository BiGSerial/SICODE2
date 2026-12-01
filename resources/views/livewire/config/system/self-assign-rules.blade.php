{{-- AUTO-ATRIBUIÇÃO (lista de controle, docs/PADRAO_LISTAS_OPERACIONAIS.md §10; modal §11). Regra: App\Services\SelfAssign\SelfAssignPolicy. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero class="ops-hero--control" eyebrow="Configurações · Atividades" title="Auto-atribuição"
        subtitle="Bloqueie o “Assumir” das listas de Serviço por atividade: com o bloqueio, a Nota/OV só chega ao usuário pelo despacho, exceto para quem for liberado individualmente." />

    <section class="ops-stats" aria-label="Resumo da auto-atribuição">
        <x-ops.stat tone="teal" icon="ri-stack-line" label="Atividades com auto-atribuição" :value="$rows->count()" />
        <x-ops.stat tone="amber" icon="ri-lock-line" label="Bloqueadas" :value="$blockedCount" />
        <x-ops.stat tone="blue" icon="ri-user-follow-line" label="Liberações individuais" :value="$releasedCount" title="Usuários liberados nas atividades (somadas)" />
    </section>

    <section class="mp-panel" aria-label="Atividades">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Atividades com “Assumir”</h2>
                <div class="mp-panel-sub">O Encerramento tem auto-atribuição própria, nas configurações do despacho do Encerramento.</div>
            </div>
        </div>

        <div class="ops-table-wrap">
            <table class="table mp-table ops-table align-middle mb-0">
                <colgroup>
                    <col><col style="width: 170px"><col style="width: 170px"><col style="width: 190px"><col style="width: 300px">
                </colgroup>
                <thead>
                    <tr>
                        <th class="is-left">Atividade</th>
                        <th>Auto-atribuição</th>
                        <th>Usuários na atividade</th>
                        <th>Liberados individualmente</th>
                        <th><span class="visually-hidden">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr wire:key="self-assign-{{ $row['folder'] }}">
                            <td class="is-left">
                                <div class="fw-semibold">{{ $row['label'] }}</div>
                                @if ($row['service'] !== $row['label'])
                                    <div class="ops-sub">{{ $row['service'] }}</div>
                                @endif
                            </td>
                            <td>
                                @if ($row['blocked'])
                                    <x-ops.badge tone="amber" icon="ri-lock-line" label="Bloqueada" hint="Só os liberados individualmente podem assumir" />
                                @else
                                    <x-ops.badge tone="green" icon="ri-lock-unlock-line" label="Liberada" hint="Todos com permissão na atividade podem assumir" />
                                @endif
                            </td>
                            <td>{{ $row['users'] }}</td>
                            <td>
                                @if ($row['released'])
                                    <x-ops.badge sm tone="blue" :label="$row['released']" :hint="$row['blocked'] ? 'Podem assumir mesmo com o bloqueio' : 'Valem quando a atividade for bloqueada'" />
                                @else
                                    <span class="ops-empty">—</span>
                                @endif
                            </td>
                            <td>
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-center">
                                    @if ($row['blocked'])
                                        <button type="button" class="btn btn-outline-success btn-sm ops-action" wire:click="toggleBlocked('{{ $row['folder'] }}')"
                                            data-confirm="Liberar a auto-atribuição em <strong>{{ $row['label'] }}</strong>? Todos com permissão na atividade voltam a poder assumir."
                                            data-confirm-title="Liberar auto-atribuição" data-confirm-ok="Liberar">
                                            <i class="ri-lock-unlock-line" aria-hidden="true"></i> Liberar
                                        </button>
                                    @else
                                        <button type="button" class="btn btn-outline-danger btn-sm ops-action" wire:click="toggleBlocked('{{ $row['folder'] }}')"
                                            data-confirm="Bloquear a auto-atribuição em <strong>{{ $row['label'] }}</strong>? As Notas/OVs passam a chegar pelo despacho, exceto para os liberados individualmente."
                                            data-confirm-title="Bloquear auto-atribuição" data-confirm-ok="Bloquear" data-confirm-danger>
                                            <i class="ri-lock-line" aria-hidden="true"></i> Bloquear
                                        </button>
                                    @endif
                                    <button type="button" class="btn btn-outline-secondary btn-sm ops-action" wire:click="openUsers('{{ $row['folder'] }}')">
                                        <i class="ri-user-settings-line" aria-hidden="true"></i> Liberações individuais
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @if ($editingRow)
        <x-ops.modal close="closeUsers" eyebrow="Liberações individuais" :title="$editingRow['label']" size="modal-lg modal-dialog-scrollable">
            <div class="ops-modal-note">
                @if ($editingRow['blocked'])
                    A auto-atribuição está <strong>bloqueada</strong> em {{ $editingRow['label'] }}. Os usuários marcados continuam podendo usar o “Assumir”.
                @else
                    A auto-atribuição está <strong>liberada</strong> em {{ $editingRow['label'] }}: hoje todos com permissão podem assumir. As marcações passam a valer quando a atividade for bloqueada.
                @endif
                Só aparecem os usuários com permissão de serviço na atividade.
            </div>

            <x-ops.search wire:model.live.debounce.400ms="userSearch" placeholder="Buscar usuário pelo nome…" label="Buscar usuário" />

            <div class="table-responsive mt-3">
                @if ($users->isEmpty())
                    <x-closure.empty-state icon="ri-user-search-line" title="Nenhum usuário encontrado"
                        :text="trim($userSearch) !== '' ? 'Ajuste a busca.' : 'Nenhum usuário tem permissão de serviço nesta atividade.'" />
                @else
                    <table class="table mp-table align-middle mb-0">
                        <colgroup><col><col style="width: 220px"><col style="width: 130px"></colgroup>
                        <thead><tr><th class="is-left">Usuário</th><th class="is-left">Empresa</th><th>Pode assumir</th></tr></thead>
                        <tbody>
                            @foreach ($users as $link)
                                <tr wire:key="self-assign-user-{{ $link->user_id }}">
                                    <td class="is-left">
                                        <div class="ops-person-name">{{ $link->User?->name }}</div>
                                        <div class="ops-person-sub">{{ $link->User?->email }}</div>
                                    </td>
                                    <td class="is-left">{{ $link->User?->Company?->name ?? '—' }}</td>
                                    <td>
                                        <div class="form-check form-switch d-inline-block mb-0">
                                            <input class="form-check-input" type="checkbox" role="switch" id="sa-{{ $link->user_id }}" @checked($link->self_assign)
                                                wire:click="toggleUser('{{ $link->user_id }}')" aria-label="Liberar {{ $link->User?->name }}">
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeUsers">Fechar</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
