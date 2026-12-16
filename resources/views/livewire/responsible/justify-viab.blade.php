@php
    use App\Services\Partner\ViabilityListRowPresenter as Row;

    $canDecide = $this->can('decide_justification');
@endphp

{{-- AVALIAÇÃO DE JUSTIFICATIVAS (ADS tácita), Responsável e Engenharia (uma view só para os dois componentes).
     Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md. Perfis: App\Services\Viability\ViabilityReviewProfile. --}}
<div class="closure-dash my-panel ops-list">

    <x-ops.hero :eyebrow="$profile->label() . ' · Viabilidade'" title="Avaliação de justificativas"
        subtitle="Justificativas da parceira para a viabilidade que venceu tacitamente: defira (sem penalidade) ou indefira (com as penalidades do contrato).">
        <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="exportToExcel" wire:loading.attr="disabled" wire:target="exportToExcel">
            <i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel
        </button>
    </x-ops.hero>

    @include('livewire.responsible.partials.viability-review-toolbar', ['modalId' => 'justifyViabMultiSearch'])

    <section class="mp-panel" aria-label="Justificativas a avaliar">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Justificativas a avaliar</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'justificativa' : 'justificativas' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <span class="mp-panel-sub" wire:loading.delay>Atualizando…</span>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="10" />

        <div wire:loading.delay.class="d-none">
            @if ($lists->isEmpty())
                <x-closure.empty-state icon="ri-checkbox-circle-line"
                    :title="$hasCriteria ? 'Nenhuma justificativa com esses filtros' : 'Nenhuma justificativa aguardando avaliação'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais justificativas.' : 'Quando a parceira justificar uma viabilidade vencida tacitamente, ela aparece aqui para avaliação.'" />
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
                            <col style="width: 120px">
                            <col style="width: 120px">
                            <col style="width: 130px">
                            <col style="width: 100px">
                            <col style="width: 140px">
                            <col style="width: 150px">
                            <col style="width: 160px">
                            @if ($canDecide)
                                <col style="width: 120px">
                            @endif
                        </colgroup>
                        <thead>
                            <tr>
                                <th class="is-left">Nota/OV</th>
                                <th class="text-center">Arquivos</th>
                                <th>Ordem</th>
                                <th>Contratado</th>
                                <th>Recebido</th>
                                <th>Prazo da viabilidade</th>
                                <th>Vencimento tácito</th>
                                <th>Justificado em</th>
                                <th>Rubrica</th>
                                <th>Município</th>
                                <th>Status</th>
                                <th class="is-left">Empreiteira</th>
                                @if ($canDecide)
                                    <th><span class="visually-hidden">Ações</span></th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lists as $viability)
                                @php
                                    $orders = Row::orders($viability, false);
                                    $due    = Row::due($viability);
                                    $status = Row::status($viability);
                                    $files  = $filesSource === 'viability' ? $viability->Files : $viability->Note?->Files;
                                @endphp
                                <tr wire:key="justify-viab-{{ $viability->id }}">
                                    <td><x-ops.note :note="$viability->Note?->note" /></td>
                                    <td class="text-center">
                                        @if ($files?->isNotEmpty())
                                            <x-files.select-download-list :files="$files" :tacit-file-ids="$tacitFiles" />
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
                                    <td><x-ops.badge sm :tone="$viability->hired ? 'green' : 'muted'" :label="$viability->hired ? 'Sim' : 'Não'" hint="Se a obra desta viabilidade já foi contratada" /></td>
                                    <td><x-ops.date :date="$viability->sended_at" time hint="Quando a parceira recebeu a viabilidade" /></td>
                                    <td><x-ops.date :date="$due['date']" :hint="$due['hint']" /></td>
                                    <td><x-ops.date :date="$viability->tacit_at" time hint="Quando a viabilidade venceu tacitamente" /></td>
                                    <td><x-ops.date :date="$viability->Justification?->justified_at" since hint="Quando a parceira justificou e há quanto tempo aguarda avaliação" /></td>
                                    <td>{{ $viability->Note?->rubrica ?: '—' }}</td>
                                    <td>{{ $viability->Note?->lexp ?: '—' }}</td>
                                    <td><x-ops.badge :tone="$status['tone']" :label="$status['label']" hint="Situação da viabilidade" /></td>
                                    <td class="is-left">{{ $viability->Company?->name ?? '—' }}</td>
                                    @if ($canDecide)
                                        <td class="text-end">
                                            <button type="button" class="btn btn-primary btn-sm ops-action" wire:click="openDecision({{ $viability->id }})"
                                                wire:loading.attr="disabled" wire:target="openDecision" title="Deferir ou indeferir a justificativa da parceira">
                                                <i class="ri-scales-3-line" aria-hidden="true"></i> Avaliar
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

    @if ($decision && $canDecide)
        @php
            $decisionOrders = Row::orders($decision, false);
        @endphp
        <x-ops.modal eyebrow="Avaliação da justificativa" :title="'Nota/OV ' . ($decision->Note?->note ?? '—')" close="closeDecision" size="modal-lg">
            <p class="ops-modal-note">Deferir = acatar a justificativa e não aplicar penalidade à parceira. Indeferir = aplicar as penalidades previstas em contrato. Justifique a decisão com clareza.</p>

            <div class="ops-modal-card">
                <div class="ops-modal-meta">
                    <span><strong>Ordem:</strong> {{ $decisionOrders->isNotEmpty() ? $decisionOrders->implode(', ') : '—' }}</span>
                    <span><strong>Cliente:</strong> {{ $decision->Note?->client ?: '—' }}</span>
                    <span><strong>Descrição:</strong> {{ $decision->Note?->material ?: '—' }}</span>
                    <span><strong>Grupo 2:</strong> {{ $decision->Note?->group2 ?: '—' }}</span>
                    <span><strong>Rubrica:</strong> {{ $decision->Note?->rubrica ?: '—' }}</span>
                    <span><strong>Envio:</strong> {{ $decision->sended_at?->format('d/m/Y') ?? '—' }} · <strong>Vencimento tácito:</strong> {{ $decision->tacit_at?->format('d/m/Y') ?? '—' }}</span>
                </div>
            </div>

            <div class="ops-modal-card tone-amber mt-3">
                <div class="ops-modal-card-head"><i class="ri-chat-quote-line" aria-hidden="true"></i> Justificativa da parceira</div>
                <div class="ops-modal-card-body">{{ $decision->Justification?->justification ?: '—' }}</div>
                <div class="ops-modal-meta">
                    <span><i class="ri-user-line" aria-hidden="true"></i>{{ $decision->Justification?->User?->name ?? '—' }}</span>
                    <span><i class="ri-time-line" aria-hidden="true"></i>{{ $decision->Justification?->justified_at ? \Carbon\Carbon::parse($decision->Justification->justified_at)->format('d/m/Y H:i') : '—' }}</span>
                </div>
            </div>

            <div class="mt-3">
                <label for="justifyViabDecisionText" class="form-label text-uppercase">Justificativa da decisão</label>
                <textarea id="justifyViabDecisionText" class="form-control @error('decisionText') is-invalid @enderror" rows="6" wire:model.defer="decisionText"
                    placeholder="Explique detalhadamente a motivação da decisão"></textarea>
                @error('decisionText')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeDecision">Fechar</button>
                <button type="button" class="btn btn-outline-danger" wire:click="dismissJustification" wire:loading.attr="disabled"
                    data-confirm="Você está indeferindo a justificativa da parceira: serão aplicadas as penalidades previstas em contrato. Deseja continuar?"
                    data-confirm-title="Indeferir justificativa" data-confirm-ok="Indeferir" data-confirm-danger>
                    <i class="ri-close-circle-line" aria-hidden="true"></i> Indeferir
                </button>
                <button type="button" class="btn btn-primary" wire:click="grantJustification" wire:loading.attr="disabled"
                    data-confirm="Você está deferindo a justificativa da parceira: nenhuma penalidade prevista em contrato será aplicada. Deseja continuar?"
                    data-confirm-title="Deferir justificativa" data-confirm-ok="Deferir">
                    <i class="ri-checkbox-circle-line" aria-hidden="true"></i> Deferir
                </button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
