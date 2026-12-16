@php
    use App\Services\Partner\ViabilityListRowPresenter as Row;

    $canRespond = $this->can('respond_intern_return');
@endphp

{{-- RETORNO INTERNO da viabilidade, Responsável e Engenharia (uma view só para os dois componentes).
     Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md. Perfis: App\Services\Viability\ViabilityReviewProfile.
     A resposta continua em `responsible.actions.return-intern-response` (contrato do RI). --}}
<div class="closure-dash my-panel ops-list">

    <x-ops.hero :eyebrow="$profile->label() . ' · Viabilidade'" title="Retorno interno"
        subtitle="Viabilidades rejeitadas cujo retorno interno já foi concluído: responda liberando a contratação, pedindo nova viabilidade ou devolvendo para outro serviço.">
        <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="exportToExcel" wire:loading.attr="disabled" wire:target="exportToExcel">
            <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
        </button>
    </x-ops.hero>

    @include('livewire.responsible.partials.viability-review-toolbar', ['modalId' => 'internReturnMultiSearch'])

    <section class="mp-panel" aria-label="Retornos internos concluídos">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Retornos internos concluídos</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'viabilidade' : 'viabilidades' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <span class="mp-panel-sub" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="10" />

        <div wire:loading.delay.class="d-none">
            @if ($lists->isEmpty())
                <x-closure.empty-state icon="ri-checkbox-circle-line"
                    :title="$hasCriteria ? 'Nenhuma viabilidade com esses filtros' : 'Nenhum retorno interno aguardando'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais viabilidades.' : 'Quando o retorno interno de uma viabilidade rejeitada for concluído, ela aparece aqui para a sua resposta.'" />
                @if ($hasCriteria)
                    <div class="text-center pb-3">
                        <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
                    </div>
                @endif
            @else
                <div class="ops-table-wrap">
                    <table class="table ops-table">
                        <colgroup>
                            <col style="width: 110px">
                            <col style="width: 70px">
                            <col style="width: 110px">
                            <col style="width: 100px">
                            <col style="width: 120px">
                            <col style="width: 170px">
                            <col style="width: 190px">
                            <col style="width: 100px">
                            <col style="width: 140px">
                            <col style="width: 150px">
                            <col style="width: 160px">
                            <col style="width: 120px">
                            @if ($canRespond)
                                <col style="width: 130px">
                            @endif
                        </colgroup>
                        <thead>
                            <tr>
                                <th class="is-left">Nota/OV</th>
                                <th class="text-center">Arquivos</th>
                                <th>Ordem</th>
                                <th>Contratado</th>
                                <th>Viabilizado em</th>
                                <th class="is-left">Motivo</th>
                                <th class="is-left">Responsável</th>
                                <th>Rubrica</th>
                                <th>Município</th>
                                <th>Status</th>
                                <th class="is-left">Empreiteira</th>
                                <th>Atualizado</th>
                                @if ($canRespond)
                                    <th><span class="visually-hidden">Ações</span></th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lists as $viab)
                                @php
                                    $orders = Row::orders($viab);
                                    $status = Row::status($viab);
                                @endphp
                                <tr wire:key="intern-return-{{ $viab->id }}">
                                    <td><x-ops.note :note="$viab->Note?->note" /></td>
                                    <td class="text-center">
                                        @if ($viab->Note?->Files?->isNotEmpty())
                                            <x-files.select-download-list :files="$viab->Note->Files" :tacit-file-ids="$tacitFiles" />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @forelse ($orders as $order)
                                            <div>{{ $order }}</div>
                                        @empty
                                            <span class="ops-empty">—</span>
                                        @endforelse
                                    </td>
                                    <td><x-ops.badge sm :tone="$viab->hired ? 'green' : 'muted'" :label="$viab->hired ? 'Sim' : 'Não'" hint="Se a obra desta viabilidade já foi contratada" /></td>
                                    <td><x-ops.date :date="$viab->returned_at" hint="Quando a parceira devolveu a viabilidade" /></td>
                                    <td class="is-left">
                                        @if ($viab->Form?->reason)
                                            <span class="fw-semibold">{{ $viab->Form->reason }}</span>
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td class="is-left">
                                        @if ($viab->Engineer)
                                            <div class="ops-person-name">{{ $viab->Engineer->name }}</div>
                                            <div class="ops-person-sub" title="{{ $viab->Engineer->email }}">{{ $viab->Engineer->email }}</div>
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td>{{ $viab->Note?->rubrica ?: '—' }}</td>
                                    <td>{{ $viab->Note?->lexp ?: '—' }}</td>
                                    <td>
                                        <x-ops.badge :tone="$status['tone']" :label="$status['label']" hint="Situação da viabilidade" />
                                        @if ($viab->treplica)
                                            <div class="mt-1"><x-ops.badge sm tone="amber" label="Tréplica" hint="Já houve uma tréplica nesta viabilidade" /></div>
                                        @endif
                                    </td>
                                    <td class="is-left">{{ $viab->Company?->name ?? '—' }}</td>
                                    <td><x-ops.date :date="$viab->updated_at" since hint="Última atualização desta viabilidade e há quanto tempo aguarda" /></td>
                                    @if ($canRespond)
                                        <td class="text-end">
                                            <button type="button" class="btn btn-primary btn-sm ops-action"
                                                wire:click.prevent="$dispatchTo('responsible.actions.return-intern-response', 'getInfoResponse', ['{{ $viab->id }}'])"
                                                title="Responder ao retorno interno da viabilidade">
                                                <i class="ri-reply-line" aria-hidden="true"></i> Responder
                                            </button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-ops.pager :paginator="$lists" :per-page="$perPage" />
            @endif
        </div>
    </section>

    @if ($canRespond)
        @livewire('responsible.actions.return-intern-response', key('return-intern-response'))
    @endif
</div>
