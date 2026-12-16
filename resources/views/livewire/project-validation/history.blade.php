@php
    $forms = \App\Services\ProjectValidation\ProjectValidationQuery::FORMS;
@endphp

{{-- VALIDADOS (Validação de projetos; Responsável e Engenharia). Lista de controle: docs/PADRAO_LISTAS_OPERACIONAIS.md §10 —
     sem cor de linha e sem ação de linha; a forma da validação vive no selo. Consulta em ProjectValidationQuery. --}}
<div class="closure-dash my-panel ops-list ops-control" x-data="opsSelection()">

    <x-ops.hero
        class="ops-hero--control"
        :eyebrow="'Controle · Validação de projetos · ' . $profile->label()"
        title="Validados"
        subtitle="Obras com o projeto validado: quem validou (ou se foi tácita), quando, e se já foram contratadas e viabilizadas.">
        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
            <span class="ops-mode-pill" title="Aqui se consulta o que já foi validado."><i class="ri-history-line" aria-hidden="true"></i> Histórico</span>
            <a class="btn btn-light btn-sm btn-dash" href="{{ route($routes['control']) }}"><i class="ri-arrow-left-right-line" aria-hidden="true"></i> Ir para Em validação</a>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="exportList" wire:loading.attr="disabled" wire:target="exportList">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
            </button>
        </div>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Obras validadas por forma">
        <x-ops.stat tone="teal" label="Validados" :value="number_format($counts['total'], 0, ',', '.')" icon="ri-checkbox-circle-line"
            :active="$form === ''" wire:click.prevent="toggleForm('')" title="Todas as obras validadas do recorte" />
        @foreach ($forms as $key => $def)
            <x-ops.stat :tone="$def['tone']" :label="$def['label']" :value="number_format($counts[$key], 0, ',', '.')" :icon="$def['icon']"
                :active="$form === $key" wire:click.prevent="toggleForm('{{ $key }}')" wire:key="pv-form-{{ $key }}" :title="$def['hint']" />
        @endforeach
    </section>

    @include('livewire.project-validation.partials.toolbar', ['massId' => 'pvHistoryMassSearch', 'extraView' => 'livewire.project-validation.partials.period'])

    <section class="mp-panel" aria-label="Obras validadas">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Obras validadas</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'obra' : 'obras' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="10" />

        @if ($rows->isEmpty())
            <div class="mp-panel-body">
                <x-closure.empty-state
                    :title="$hasCriteria ? 'Nenhuma obra para os filtros escolhidos' : 'Nenhuma obra validada ainda'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros (ou o período) para ver mais obras.' : 'As obras aprovadas em Em validação, ou aprovadas pelo prazo, aparecem aqui.'"
                    icon="ri-history-line" />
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
                        <col style="width: 180px">
                        <col style="width: 120px">
                        <col style="width: 100px">
                        <col style="width: 190px">
                        <col style="width: 120px">
                        <col style="width: 120px">
                        <col style="width: 120px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th><input class="form-check-input" type="checkbox" :checked="pageChecked()" @change="togglePage($event.target.checked)" aria-label="Selecionar todas as obras da página"></th>
                            <th class="is-left">Nota</th>
                            <th>Ordens</th>
                            <th>Arquivos</th>
                            <th class="is-left">Rubrica · Município</th>
                            <th title="Centro de trabalho da operação 0010">Empreiteira</th>
                            <th title="OV: status da nota no SAP; Nota: centro de trabalho">Status</th>
                            <th class="is-left" title="Aprovada pelo validador ou tácita (prazo vencido) e quem validou">Validação</th>
                            <th>Validada em</th>
                            <th>Contratada em</th>
                            <th>Viabilizada em</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="pv-history-{{ $row['id'] }}">
                                <td>
                                    <input class="form-check-input" type="checkbox" data-ops-row value="{{ $row['id'] }}" wire:model.defer="selected" aria-label="Selecionar {{ $row['note'] }}" @change="recount()">
                                </td>
                                <td>
                                    <x-ops.note :note="$row['note'] ?: '—'">
                                        <x-ops.badge sm :tone="$row['isOv'] ? 'teal' : 'muted'" :label="$row['isOv'] ? 'OV' : 'Nota'" :hint="$row['isOv'] ? 'Ordem de venda' : 'Nota'" />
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

                                <td class="is-left">
                                    @if ($row['tacit'])
                                        <x-ops.badge sm tone="amber" icon="ri-timer-flash-line" label="Tácita" hint="Prazo de validação vencido: o sistema aprovou (conta para o validador)" />
                                    @else
                                        <x-ops.badge sm tone="green" icon="ri-user-follow-line" label="Pelo validador" hint="Aprovada pelo validador" />
                                    @endif
                                    <span class="ops-sub text-truncate" title="{{ $row['validator'] }}">{{ $row['validator'] ?: '—' }}</span>
                                </td>
                                <td><x-ops.date :date="$row['approvedAt']" time hint="Quando a validação foi aprovada" /></td>
                                <td><x-ops.date :date="$row['hiredAt']" hint="Contratação da última viabilidade" /></td>
                                <td><x-ops.date :date="$row['returnedAt']" hint="Retorno da última viabilidade" /></td>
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
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="exportList(true)"><i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar selecionadas</button>
        </x-ops.selection-bar>
    </div>

    @include('livewire.project-validation.partials.mass-search', ['massId' => 'pvHistoryMassSearch', 'eyebrow' => 'Validados'])
</div>
