@php
    $situations = \App\Services\ProjectValidation\ProjectValidationQuery::SITUATIONS;
    $canRemove  = $profile->canRemoveAttribution();
@endphp

{{-- EM VALIDAÇÃO (Validação de projetos; Responsável e Engenharia). Lista de controle: docs/PADRAO_LISTAS_OPERACIONAIS.md §10 —
     sem cor de situação na linha (o retorno vive no selo). Consulta em ProjectValidationQuery; linha em ProjectValidationRowPresenter;
     "Validar" abre o modal de decisão `responsible.actions.reject-project` (aprovar ou devolver). --}}
<div class="closure-dash my-panel ops-list ops-control" x-data="opsSelection()">

    <x-ops.hero
        class="ops-hero--control"
        :eyebrow="'Controle · Validação de projetos · ' . $profile->label()"
        title="Em validação"
        subtitle="Obras assumidas e ainda não aprovadas: quanto tempo estão em validação e a situação do último retorno enviado.">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            <span class="ops-mode-pill" title="Aqui se acompanha e se decide o que já foi assumido; para assumir, use Obras à validar."><i class="ri-loader-4-line" aria-hidden="true"></i> Lista de controle</span>
            <a class="btn btn-light btn-sm btn-dash" href="{{ route($routes['list']) }}"><i class="ri-arrow-left-right-line" aria-hidden="true"></i> Ir para Obras à validar</a>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="exportList" wire:loading.attr="disabled" wire:target="exportList">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Obras em validação por situação do retorno">
        <x-ops.stat tone="teal" label="Em validação" :value="number_format($counts['total'], 0, ',', '.')" icon="ri-loader-4-line"
            :active="$situation === ''" wire:click.prevent="toggleSituation('')" title="Todas as obras em validação do recorte" />
        @foreach ($situations as $key => $def)
            <x-ops.stat :tone="$def['tone']" :label="$def['label']" :value="number_format($counts[$key], 0, ',', '.')" :icon="$def['icon']"
                :active="$situation === $key" wire:click.prevent="toggleSituation('{{ $key }}')" wire:key="pv-situation-{{ $key }}" :title="$def['hint']" />
        @endforeach
    </section>

    @include('livewire.project-validation.partials.toolbar', ['massId' => 'pvControlMassSearch'])

    <section class="mp-panel" aria-label="Obras em validação">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Obras em validação</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'obra' : 'obras' }}@if ($hasCriteria) com os filtros atuais @endif · notas expressas e OVs primeiro, depois o status mais antigo</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="11" />

        @if ($rows->isEmpty())
            <div class="mp-panel-body">
                <x-closure.empty-state
                    :title="$hasCriteria ? 'Nenhuma obra para os filtros escolhidos' : 'Nenhuma obra em validação'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais obras.' : 'As obras assumidas em Obras à validar aparecem aqui até serem aprovadas.'"
                    icon="ri-loader-4-line" />
                @if ($hasCriteria)
                    <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                @endif
            </div>
        @else
            <div class="ops-table-wrap" wire:loading.delay.class="d-none">
                <table class="table ops-table">
                    <colgroup>
                        <col style="width: 38px">
                        @if ($showValidator)
                            <col style="width: 160px">
                        @endif
                        <col style="width: 150px">
                        <col style="width: 120px">
                        <col style="width: 72px">
                        <col style="width: 170px">
                        <col style="width: 120px">
                        <col style="width: 100px">
                        <col style="width: 120px">
                        <col style="width: 120px">
                        <col style="width: 170px">
                        <col style="width: 140px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th><input class="form-check-input" type="checkbox" :checked="pageChecked()" @change="togglePage($event.target.checked)" aria-label="Selecionar todas as obras da página"></th>
                            @if ($showValidator)
                                <th class="is-left">Validador</th>
                            @endif
                            <th class="is-left">Nota</th>
                            <th>Ordens</th>
                            <th>Arquivos</th>
                            <th class="is-left">Rubrica · Município</th>
                            <th title="Centro de trabalho da operação 0010">Empreiteira</th>
                            <th title="OV: status da nota no SAP; Nota: centro de trabalho">Status</th>
                            <th title="Data do status e dias úteis desde então">No status</th>
                            <th title="Quando a obra foi assumida e dias úteis desde então">Em validação</th>
                            <th class="is-left" title="Último retorno enviado: motivo, situação e há quanto tempo">Retorno</th>
                            <th><span class="visually-hidden">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="pv-control-{{ $row['id'] }}">
                                <td>
                                    <input class="form-check-input" type="checkbox" data-ops-row value="{{ $row['id'] }}" wire:model="selected" aria-label="Selecionar {{ $row['note'] }}" @change="recount()">
                                </td>
                                @if ($showValidator)
                                    <td class="is-left"><span class="fw-semibold d-block text-truncate" title="{{ $row['validator'] }}">{{ $row['validator'] ?: '—' }}</span></td>
                                @endif

                                <td>
                                    <x-ops.note :note="$row['note'] ?: '—'">
                                        <span class="d-inline-flex gap-1">
                                            <x-ops.badge sm :tone="$row['isOv'] ? 'teal' : 'muted'" :label="$row['isOv'] ? 'OV' : 'Nota'" :hint="$row['isOv'] ? 'Ordem de venda' : 'Nota'" />
                                            @if ($row['is45'])
                                                <x-ops.badge sm tone="amber" icon="ri-fire-line" label="45 dias" hint="Nota expressa: prazo de execução de 45 dias" />
                                            @endif
                                        </span>
                                    </x-ops.note>
                                </td>
                                <td><div class="ops-cell-stack is-center">@forelse ($row['orders'] as $order)<span class="ops-note-line"><x-ops.copy :value="$order" label="ordem" /><span class="fw-semibold">{{ $order }}</span></span>@empty<span class="ops-empty">—</span>@endforelse</div></td>
                                <td>
                                    @if ($row['files'] && $row['files']->isNotEmpty())
                                        <x-files.select-download-list :files="$row['files']" :tacit-file-ids="$tacitFileIds" />
                                    @else
                                        <span class="ops-empty" title="Obra sem arquivos">—</span>
                                    @endif
                                </td>
                                <td class="is-left">
                                    <span class="d-block text-truncate" title="{{ $row['rubrica'] }}">{{ $row['rubrica'] ?: '—' }}</span>
                                    <span class="ops-sub text-truncate" title="{{ $row['city'] }}">{{ $row['city'] ?: '—' }}</span>
                                </td>

                                @include('livewire.project-validation.partials.status-cells')

                                <td><x-ops.age :date="$row['statusAt']" :days="$row['statusBusinessDays']" rule="status" :ok="1" :warn="2" business what="do status da nota" /></td>
                                <td><x-ops.age :date="$row['assumedAt']" :days="$row['assumedBusinessDays']" rule="assigned" :ok="1" :warn="2" business what="da atribuição ao validador" /></td>
                                <td class="is-left">
                                    @if ($row['reclaim'])
                                        <div class="d-flex flex-wrap gap-1 align-items-center">
                                            <x-ops.badge sm :tone="$row['reclaim']['status']['tone']" :label="$row['reclaim']['status']['label']" hint="Situação da atividade do retorno" />
                                            @if ($row['reclaim']['completed'])
                                                <x-ops.badge sm tone="green" icon="ri-check-line" label="Concluído" hint="O retorno foi resolvido" />
                                            @endif
                                        </div>
                                        <span class="ops-sub text-truncate" title="{{ $row['reclaim']['category'] }}">{{ $row['reclaim']['category'] ?: '—' }}</span>
                                        @unless ($row['reclaim']['completed'])
                                            <x-ops.age :date="$row['reclaim']['at']" :days="$row['reclaim']['days']" rule="assigned" :ok="1" :warn="2" business what="do envio do retorno" />
                                        @endunless
                                    @else
                                        <span class="ops-empty" title="Nenhum retorno enviado">—</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-1 justify-content-center">
                                        <button type="button" class="btn btn-primary btn-sm ops-action" wire:click.prevent="$dispatchTo('responsible.actions.reject-project', 'getInfoResponse', [{{ $row['id'] }}])">
                                            <i class="ri-shield-check-line" aria-hidden="true"></i> Validar
                                        </button>
                                        <div class="dropdown ops-row-actions">
                                            <button class="btn btn-outline-secondary btn-sm ops-row-menu dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações da nota {{ $row['note'] }}"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                <li><a class="dropdown-item" href="#" wire:click.prevent="askApprove({{ $row['id'] }})"><i class="ri-checkbox-circle-line align-middle" aria-hidden="true"></i> Aprovar e liberar para contratação</a></li>
                                                @if ($canRemove)
                                                    <li><a class="dropdown-item text-danger" href="#" wire:click.prevent="askRemove({{ $row['id'] }})"><i class="ri-user-unfollow-line align-middle" aria-hidden="true"></i> Remover atribuição</a></li>
                                                @endif
                                            </ul>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <x-ops.pager :paginator="$lists" :per-page="$perPage" :sizes="$sizes" />
    </section>

    <div wire:ignore>
        <x-ops.selection-bar>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="askApprove"><i class="ri-checkbox-circle-line" aria-hidden="true"></i> Aprovar selecionadas</button>
            <button type="button" class="btn btn-outline-light btn-sm btn-dash" wire:click.prevent="exportList(true)"><i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar selecionadas</button>
        </x-ops.selection-bar>
    </div>

    @if ($pendingAction === 'approve')
        <x-ops.modal close="cancelPending" eyebrow="Liberar para contratação"
            :title="'Aprovar ' . count($pendingIds) . (count($pendingIds) === 1 ? ' obra' : ' obras')">
            <p class="ops-modal-note">Você vai aprovar <strong>{{ implode(', ', $pendingNotes) ?: count($pendingIds) . ' obra(s)' }}</strong>.</p>
            <p class="ops-modal-note mb-0">Aprovadas, as obras seguem para a <strong>contratação</strong> e a aprovação <strong>não pode ser revertida</strong>. As que já não estiverem em validação são ignoradas.</p>
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="cancelPending">Fechar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="confirmPending" wire:loading.attr="disabled" wire:target="confirmPending">
                    <i class="ri-checkbox-circle-line" aria-hidden="true"></i> Aprovar
                </button>
            </x-slot>
        </x-ops.modal>
    @endif

    @if ($pendingAction === 'remove' && $canRemove)
        <x-ops.modal close="cancelPending" eyebrow="Remover atribuição" :title="'Nota ' . ($pendingNotes[0] ?? '')">
            <p class="ops-modal-note">A validação assumida por <strong>{{ $removal['validator'] ?? '—' }}</strong> será removida e a obra pode voltar para Obras à validar.</p>
            <p class="ops-modal-note mb-0">A remoção não pode ser desfeita.@if (($removal['reclaims'] ?? 0) > 0) A obra tem {{ $removal['reclaims'] }} {{ $removal['reclaims'] === 1 ? 'retorno ligado' : 'retornos ligados' }} a esta validação.@endif</p>
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="cancelPending">Fechar</button>
                <button type="button" class="btn btn-danger btn-dash" wire:click="confirmPending" wire:loading.attr="disabled" wire:target="confirmPending">
                    <i class="ri-user-unfollow-line" aria-hidden="true"></i> Remover atribuição
                </button>
            </x-slot>
        </x-ops.modal>
    @endif

    @include('livewire.project-validation.partials.mass-search', ['massId' => 'pvControlMassSearch', 'eyebrow' => 'Em validação'])

    @livewire('responsible.actions.reject-project', key('pv-reject-project'))
</div>
