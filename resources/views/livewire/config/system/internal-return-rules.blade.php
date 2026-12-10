{{-- RETORNO INTERNO: configuração (lista de controle, docs/PADRAO_LISTAS_OPERACIONAIS.md §10; modais §11). Regra: docs/ri/PLANO_RI.md §3.6. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero class="ops-hero--control" eyebrow="Configurações · Atividades" title="Retorno interno"
        subtitle="Quem pode abrir RI, para quais atividades pode devolver, prazos de execução e de validação e os tipos de solicitação de cada destino. Mudanças valem para os próximos RIs." />

    <section class="ops-stats" aria-label="Resumo do retorno interno">
        <x-ops.stat tone="teal" icon="ri-inbox-unarchive-line" label="Destinos que recebem RI" :value="$enabledDestinations->count()" />
        <x-ops.stat tone="blue" icon="ri-share-forward-line" label="Origens registradas" :value="$origins->count()" />
        <x-ops.stat tone="amber" icon="ri-toggle-line" label="Origens ligadas" :value="$origins->filter(fn ($o) => !$o['setting'] || $o['setting']->enabled)->count()" />
    </section>

    <section class="mp-panel" aria-label="Origens">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Origens (quem pede)</h2>
                <div class="mp-panel-sub">A origem é a atividade onde o RI nasce. Cada uma entra aqui quando passa a usar o módulo de RI.</div>
            </div>
        </div>

        @if ($origins->isEmpty())
            <div class="mp-panel-body">
                <x-closure.empty-state icon="ri-share-forward-line" title="Nenhuma origem migrada ainda"
                    text="As atividades ainda abrem RI pelo caminho antigo. Elas aparecem aqui conforme migram para o módulo." />
            </div>
        @else
            <div class="ops-table-wrap">
                <table class="table mp-table ops-table align-middle mb-0">
                    <colgroup><col><col style="width: 150px"><col style="width: 220px"><col style="width: 170px"><col style="width: 140px"></colgroup>
                    <thead>
                        <tr>
                            <th class="is-left">Atividade de origem</th>
                            <th>Abre RI</th>
                            <th>Prazo de validação</th>
                            <th>Pode devolver para</th>
                            <th><span class="visually-hidden">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($origins as $row)
                            <tr wire:key="ir-origin-{{ $row['key'] }}">
                                <td class="is-left"><div class="fw-semibold">{{ $row['label'] }}</div></td>
                                <td>
                                    @if (!$row['setting'])
                                        <x-ops.badge tone="green" icon="ri-check-line" label="Ligada (padrão)" hint="Sem configuração gravada: ligada" />
                                    @elseif ($row['setting']->enabled)
                                        <x-ops.badge tone="green" icon="ri-check-line" label="Ligada" />
                                    @else
                                        <x-ops.badge tone="muted" icon="ri-close-line" label="Desligada" />
                                    @endif
                                </td>
                                <td>
                                    @if (!$row['setting'])
                                        2 dias úteis (padrão)
                                    @elseif ($row['setting']->validation_days)
                                        {{ $row['setting']->validation_days }} {{ $row['setting']->validation_business_days ? 'dias úteis' : 'dias corridos' }}
                                    @else
                                        <x-ops.badge sm tone="muted" label="Sem prazo" hint="Sem aceite tácito: o RI espera o parecer da origem" />
                                    @endif
                                </td>
                                <td>{{ $row['routes'] ? $row['routes'] . ' ' . ($row['routes'] === 1 ? 'atividade' : 'atividades') : 'Qualquer destino ligado' }}</td>
                                <td>
                                    <button type="button" class="btn btn-outline-secondary btn-sm ops-action" wire:click="openOrigin('{{ $row['key'] }}')">
                                        <i class="ri-edit-line" aria-hidden="true"></i> Editar
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Destinos">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Destinos (quem corrige)</h2>
                <div class="mp-panel-sub">O prazo de execução conta do despacho ao executor e é congelado no RI. "Executor ativo" = não excluído e com movimento na atividade dentro da janela.</div>
            </div>
            <div class="ms-auto">
                <x-ops.search wire:model.debounce.500ms="search" placeholder="Buscar atividade…" label="Buscar atividade" />
            </div>
        </div>

        <div class="ops-table-wrap">
            <table class="table mp-table ops-table align-middle mb-0">
                <colgroup><col><col style="width: 150px"><col style="width: 190px"><col style="width: 170px"><col style="width: 150px"><col style="width: 140px"></colgroup>
                <thead>
                    <tr>
                        <th class="is-left">Atividade</th>
                        <th>Recebe RI</th>
                        <th>Prazo de execução</th>
                        <th>Executor ativo</th>
                        <th>Tipos de solicitação</th>
                        <th><span class="visually-hidden">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($destinations as $row)
                        @php($s = $row['setting'])
                        <tr wire:key="ir-dest-{{ $row['uuid'] }}">
                            <td class="is-left"><div class="fw-semibold">{{ $row['name'] }}</div></td>
                            <td>
                                @if (!$s)
                                    <x-ops.badge tone="green" icon="ri-check-line" label="Sim (padrão)" hint="Sem configuração gravada: recebe RI" />
                                @elseif ($s->enabled)
                                    <x-ops.badge tone="green" icon="ri-check-line" label="Sim" />
                                @else
                                    <x-ops.badge tone="muted" icon="ri-close-line" label="Não" />
                                @endif
                            </td>
                            <td>{{ $s ? $s->deadline_days . ' ' . ($s->business_days ? 'dias úteis' : 'dias corridos') : '2 dias úteis (padrão)' }}</td>
                            <td>{{ $s ? 'Últimos ' . $s->active_window_days . ' dias' : 'Últimos 21 dias (padrão)' }}</td>
                            <td>{{ $row['types'] ?: '—' }}</td>
                            <td>
                                <button type="button" class="btn btn-outline-secondary btn-sm ops-action" wire:click="openDestination('{{ $row['uuid'] }}')">
                                    <i class="ri-edit-line" aria-hidden="true"></i> Editar
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-closure.empty-state icon="ri-search-line" title="Nenhuma atividade encontrada" text="Ajuste a busca." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($destination)
        <x-ops.modal close="closeDestination" eyebrow="Destino do RI" :title="$destinationName" size="modal-lg modal-dialog-scrollable">
            <div class="ops-modal-note">O prazo é copiado para o RI no despacho: mudar aqui não altera os RIs em curso.</div>

            <div class="row g-3">
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="ir-dest-enabled" wire:model.defer="destinationForm.enabled">
                        <label class="form-check-label" for="ir-dest-enabled">Recebe RI</label>
                    </div>
                </div>
                <div class="col-sm-4">
                    <label class="form-label text-uppercase small fw-bold" for="ir-dest-days">Prazo de execução (dias)</label>
                    <input id="ir-dest-days" type="number" min="1" max="60" class="form-control" wire:model.defer="destinationForm.deadline_days">
                </div>
                <div class="col-sm-4">
                    <label class="form-label text-uppercase small fw-bold" for="ir-dest-business">Contagem</label>
                    <select id="ir-dest-business" class="form-select" wire:model.defer="destinationForm.business_days">
                        <option value="1">Dias úteis</option>
                        <option value="0">Dias corridos</option>
                    </select>
                </div>
                <div class="col-sm-4">
                    <label class="form-label text-uppercase small fw-bold" for="ir-dest-window">Executor ativo (dias)</label>
                    <input id="ir-dest-window" type="number" min="1" max="365" class="form-control" wire:model.defer="destinationForm.active_window_days"
                        title="Movimento na atividade dentro destes dias para receber o RI direto na pilha">
                </div>
                <div class="col-12 text-end">
                    <button type="button" class="btn btn-primary" wire:click="saveDestination"><i class="ri-save-line" aria-hidden="true"></i> Salvar destino</button>
                </div>
            </div>

            <hr>

            <h6 class="text-uppercase small fw-bold">Tipos de solicitação</h6>
            <div class="ops-modal-note">O que a origem pode pedir a este destino (ex.: Anexar PDF, Finalizar EO, Corrigir algo). Tipo usado não se apaga: desative.</div>

            @if ($types->isNotEmpty())
                <table class="table mp-table align-middle mb-3">
                    <colgroup><col><col style="width: 120px"><col style="width: 130px"><col style="width: 110px"><col style="width: 110px"></colgroup>
                    <thead><tr><th class="is-left">Tipo</th><th>Exige anexo</th><th>Exige texto</th><th>Situação</th><th><span class="visually-hidden">Ações</span></th></tr></thead>
                    <tbody>
                        @foreach ($types as $type)
                            <tr wire:key="ir-type-{{ $type->id }}">
                                <td class="is-left">{{ $type->name }}</td>
                                <td>{{ $type->requires_file ? 'Sim' : 'Não' }}</td>
                                <td>{{ $type->requires_comment ? 'Sim' : 'Não' }}</td>
                                <td><x-ops.badge sm :tone="$type->active ? 'green' : 'muted'" :label="$type->active ? 'Ativo' : 'Inativo'" /></td>
                                <td><button type="button" class="btn btn-outline-secondary btn-sm ops-action" wire:click="editType({{ $type->id }})"><i class="ri-edit-line" aria-hidden="true"></i> Editar</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <div class="row g-3 align-items-end">
                <div class="col-sm-5">
                    <label class="form-label text-uppercase small fw-bold" for="ir-type-name">{{ $typeForm['id'] ? 'Editar tipo' : 'Novo tipo' }}</label>
                    <input id="ir-type-name" type="text" maxlength="120" class="form-control" placeholder="Ex.: Corrigir o croqui" wire:model.defer="typeForm.name">
                </div>
                <div class="col-sm-2">
                    <label class="form-label text-uppercase small fw-bold" for="ir-type-sort">Posição</label>
                    <input id="ir-type-sort" type="number" min="0" class="form-control" wire:model.defer="typeForm.sort">
                </div>
                <div class="col-sm-5">
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="ir-type-file" wire:model.defer="typeForm.requires_file"><label class="form-check-label" for="ir-type-file">Exige anexo</label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="ir-type-comment" wire:model.defer="typeForm.requires_comment"><label class="form-check-label" for="ir-type-comment">Exige texto</label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="ir-type-active" wire:model.defer="typeForm.active"><label class="form-check-label" for="ir-type-active">Ativo</label></div>
                </div>
                <div class="col-12 text-end">
                    @if ($typeForm['id'])
                        <button type="button" class="btn btn-outline-secondary" wire:click="resetType">Cancelar edição</button>
                    @endif
                    <button type="button" class="btn btn-primary" wire:click="saveType"><i class="ri-add-line" aria-hidden="true"></i> {{ $typeForm['id'] ? 'Salvar tipo' : 'Adicionar tipo' }}</button>
                </div>
            </div>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeDestination">Fechar</button>
            </x-slot>
        </x-ops.modal>
    @endif

    @if ($origin)
        <x-ops.modal close="closeOrigin" eyebrow="Origem do RI" :title="$originLabel" size="modal-lg modal-dialog-scrollable">
            <div class="ops-modal-note">Sem prazo de validação, o RI entregue espera o parecer da origem (sem aceite tácito), como na Contratação. Sem nenhuma rota marcada, a origem pode pedir a qualquer destino ligado.</div>

            <div class="row g-3">
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="ir-origin-enabled" wire:model.defer="originForm.enabled">
                        <label class="form-check-label" for="ir-origin-enabled">Pode abrir RI</label>
                    </div>
                </div>
                <div class="col-sm-4">
                    <div class="form-check mt-4">
                        <input class="form-check-input" type="checkbox" id="ir-origin-nodeadline" wire:model="originForm.no_deadline">
                        <label class="form-check-label" for="ir-origin-nodeadline">Sem prazo de validação</label>
                    </div>
                </div>
                @if (empty($originForm['no_deadline']))
                    <div class="col-sm-4">
                        <label class="form-label text-uppercase small fw-bold" for="ir-origin-days">Prazo de validação (dias)</label>
                        <input id="ir-origin-days" type="number" min="1" max="60" class="form-control" wire:model.defer="originForm.validation_days">
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label text-uppercase small fw-bold" for="ir-origin-business">Contagem</label>
                        <select id="ir-origin-business" class="form-select" wire:model.defer="originForm.validation_business_days">
                            <option value="1">Dias úteis</option>
                            <option value="0">Dias corridos</option>
                        </select>
                    </div>
                @endif
            </div>

            <h6 class="text-uppercase small fw-bold mt-4">Pode devolver para</h6>
            @if ($enabledDestinations->isEmpty())
                <div class="ops-modal-note">Nenhum destino recebe RI. Ligue um destino antes.</div>
            @else
                <div class="row g-2">
                    @foreach ($enabledDestinations as $dest)
                        <div class="col-sm-6" wire:key="ir-route-{{ $dest['uuid'] }}">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="ir-route-{{ $dest['uuid'] }}" value="{{ $dest['uuid'] }}" wire:model.defer="originForm.routes">
                                <label class="form-check-label" for="ir-route-{{ $dest['uuid'] }}">{{ $dest['name'] }}</label>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeOrigin">Fechar</button>
                <button type="button" class="btn btn-primary" wire:click="saveOrigin"><i class="ri-save-line" aria-hidden="true"></i> Salvar origem</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
