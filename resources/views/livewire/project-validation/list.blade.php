@php
    $showsAssumed = $profile->listShowsAssumed();
    $bulkAssume   = $profile->canAssumeInBulk();
@endphp

{{-- OBRAS À VALIDAR (Validação de projetos; Responsável e Engenharia). Lista operacional: docs/PADRAO_LISTAS_OPERACIONAIS.md.
     Consulta em App\Services\ProjectValidation\ProjectValidationQuery; linha em ProjectValidationRowPresenter;
     o que cada perfil pode fazer em ProjectValidationProfile (decidido no servidor). --}}
<div class="closure-dash my-panel ops-list" x-data="opsSelection()">

    <x-ops.hero
        :eyebrow="'Validação de projetos · ' . $profile->label()"
        title="Obras à validar"
        subtitle="Obras com o projeto pronto para validação. Assuma a obra para validar; vencido o prazo sem decisão, o sistema aprova e segue para a contratação.">
        <div class="d-flex flex-wrap gap-2 justify-content-end">
            <a class="btn btn-light btn-sm btn-dash" href="{{ route($routes['control']) }}"><i class="ri-loader-4-line" aria-hidden="true"></i> Em validação</a>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="exportList" wire:loading.attr="disabled" wire:target="exportList">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </x-ops.hero>

    @include('livewire.project-validation.partials.toolbar', [
        'massId'    => 'pvListMassSearch',
        'extraView' => $profile->hasNoAttributionToggle() ? 'livewire.project-validation.partials.no-attribution' : null,
    ])

    <section class="mp-panel" aria-label="Obras à validar">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Obras para validação de projeto</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'obra' : 'obras' }}@if ($hasCriteria) com os filtros atuais @endif · notas expressas primeiro, depois o status mais antigo</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="10" />

        @if ($rows->isEmpty())
            <div class="mp-panel-body">
                <x-closure.empty-state
                    :title="$hasCriteria ? 'Nenhuma obra para os filtros escolhidos' : 'Nenhuma obra aguardando validação de projeto'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais obras.' : 'Quando uma obra chegar à validação de projeto, ela aparece aqui.'"
                    icon="ri-shield-check-line" />
                @if ($hasCriteria)
                    <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                @endif
            </div>
        @else
            <div class="ops-table-wrap" wire:loading.delay.class="d-none">
                <table class="table ops-table">
                    <colgroup>
                        <col style="width: 38px">
                        <col style="width: 150px">
                        <col style="width: 120px">
                        <col style="width: 72px">
                        <col style="width: 140px">
                        <col style="width: 120px">
                        <col style="width: 140px">
                        <col style="width: 130px">
                        <col style="width: 100px">
                        <col style="width: 130px">
                        @if ($showsAssumed)
                            <col style="width: 170px">
                        @endif
                        <col style="width: 130px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th><input class="form-check-input" type="checkbox" :checked="pageChecked()" @change="togglePage($event.target.checked)" aria-label="Selecionar todas as obras da página"></th>
                            <th>Nota</th>
                            <th>Ordens</th>
                            <th>Arquivos</th>
                            <th class="is-left">Rubrica</th>
                            <th title="Prioridade da nota e, embaixo, o grupo">Prioridade</th>
                            <th class="is-left">Município</th>
                            <th title="Centro de trabalho da operação 0010">Empreiteira</th>
                            <th title="OV: status da nota no SAP; Nota: centro de trabalho">Status</th>
                            <th title="Data do status e dias corridos desde então">No status</th>
                            @if ($showsAssumed)
                                <th class="is-left">Validador</th>
                            @endif
                            <th><span class="visually-hidden">Ação</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="pv-list-{{ $row['id'] }}" @class(['ops-row-' . $row['state'] => $row['state'] !== \App\Support\Ops\RowState::FREE])>
                                <td>
                                    <input class="form-check-input" type="checkbox" data-ops-row value="{{ $row['id'] }}" wire:model.defer="selected" aria-label="Selecionar {{ $row['note'] }}" @change="recount()">
                                </td>

                                @include('livewire.project-validation.partials.note-cells')

                                <td>
                                    <div class="ops-cell-stack is-center">
                                        <span>{{ $row['priority'] ?: '—' }}</span>
                                        @if ($row['group'])
                                            <span class="ops-sub">{{ $row['group'] }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="is-left"><span class="d-block text-truncate" title="{{ $row['city'] }}">{{ $row['city'] ?: '—' }}</span></td>
                                @include('livewire.project-validation.partials.status-cells')
                                <td><x-ops.age :date="$row['statusAt']" rule="status" :ok="3" :warn="5" what="do status da nota" /></td>
                                @if ($showsAssumed)
                                    <td class="is-left">
                                        @if ($row['validator'])
                                            <span class="fw-semibold d-block text-truncate" title="{{ $row['validator'] }}">{{ $row['validator'] }}</span>
                                            <span class="ops-sub">assumida</span>
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                @endif
                                <td>
                                    @if ($row['validator'])
                                        <x-ops.badge tone="blue" icon="ri-user-follow-line" label="Em validação" :hint="'Assumida por ' . $row['validator']" />
                                    @else
                                        <button type="button" class="btn btn-primary btn-sm ops-action" wire:click.prevent="askAssume({{ $row['id'] }})" wire:loading.attr="disabled" wire:target="askAssume({{ $row['id'] }})">
                                            <i class="ri-play-circle-line" aria-hidden="true"></i> Assumir
                                        </button>
                                    @endif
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
            @if ($bulkAssume)
                <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="askAssume"><i class="ri-play-circle-line" aria-hidden="true"></i> Assumir selecionadas</button>
            @endif
            <button type="button" class="btn btn-outline-light btn-sm btn-dash" wire:click.prevent="exportList(true)"><i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar selecionadas</button>
        </x-ops.selection-bar>
    </div>

    @if ($pendingAction === 'assume')
        <x-ops.modal close="cancelPending" eyebrow="Validação de projetos"
            :title="'Assumir ' . count($pendingIds) . (count($pendingIds) === 1 ? ' obra' : ' obras')">
            <p class="ops-modal-note">Você vai assumir a validação do projeto de <strong>{{ implode(', ', $pendingNotes) ?: count($pendingIds) . ' obra(s)' }}</strong>.</p>
            <p class="ops-modal-note mb-0">Há um prazo para validar o projeto e dar uma definição. Vencido o prazo sem definição, o sistema aprova automaticamente e a obra segue para a contratação.</p>
            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="cancelPending">Fechar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="confirmPending" wire:loading.attr="disabled" wire:target="confirmPending">
                    <i class="ri-play-circle-line" aria-hidden="true"></i> Assumir
                </button>
            </x-slot>
        </x-ops.modal>
    @endif

    @include('livewire.project-validation.partials.mass-search', ['massId' => 'pvListMassSearch', 'eyebrow' => 'Obras à validar'])
</div>
