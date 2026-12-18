@php
    $receiptFilter = $this->filterValues('receipt');
@endphp

{{-- CARTA DE PAGAMENTO (portal da parceira). Lista de controle: docs/PADRAO_LISTAS_OPERACIONAIS.md §10. Regra: PaymentLetterService
     (docs/pagamento/CARTA_DE_PAGAMENTO.md). A mesma tela serve às abas Informes de conclusão (final) e Informes parciais. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero class="ops-hero--control" :eyebrow="'Portal da parceira · ' . ($isPartial ? 'Informes parciais' : 'Informes de conclusão')" title="Carta de pagamento"
        :subtitle="$isPartial ? 'Cartas das medições parciais pagas, liberadas para a sua empresa.' : 'Cartas das medições finais, liberadas para a sua empresa. Com D5, a carta sai quando a D5 é encerrada.'">
    </x-ops.hero>

    <section class="ops-stats" aria-label="Resumo das cartas" data-tour="carta.cartoes">
        <x-ops.stat tone="muted" label="Liberadas" :value="number_format($counts['total'], 0, ',', '.')" icon="ri-mail-check-line" :active="$receiptFilter === []"
            wire:click.prevent="clearAllCriteria" title="Ver todas as cartas liberadas" />
        <x-ops.stat tone="amber" label="Aguardando download" :value="number_format($counts['pending'], 0, ',', '.')" icon="ri-download-2-line" :active="$receiptFilter === ['pending']"
            wire:click.prevent="quickReceipt('pending')" title="Filtrar cartas que a sua empresa ainda não baixou" />
        <x-ops.stat tone="green" label="Recebidas" :value="number_format($counts['received'], 0, ',', '.')" icon="ri-checkbox-circle-line" :active="$receiptFilter === ['received']"
            wire:click.prevent="quickReceipt('received')" title="Filtrar cartas já recebidas" />
    </section>

    <section class="ops-toolbar" aria-label="Filtros das cartas">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.debounce.500ms="search" placeholder="Nota/OV…" label="Buscar carta" />

            <span class="d-flex flex-wrap align-items-center gap-2" data-tour="carta.periodo">
                <label class="ops-toolbar-label" for="letterMonth">Liberada em</label>
                <input type="month" id="letterMonth" class="form-control form-control-sm w-auto" wire:model="month" max="{{ now()->format('Y-m') }}">
                <label class="ops-toolbar-label" for="letterDateIn">De</label>
                <input type="date" id="letterDateIn" class="form-control form-control-sm w-auto" wire:model.lazy="date_in">
                <label class="ops-toolbar-label" for="letterDateOut">Até</label>
                <input type="date" id="letterDateOut" class="form-control form-control-sm w-auto" wire:model.lazy="date_out" @if ($date_in) min="{{ $date_in }}" @endif>
            </span>

            <span class="ops-toolbar-spacer"></span>
            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>

        @if ($this->hasListFilters())
            <div class="ops-toolbar-row">
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif
    </section>

    <section class="mp-panel" aria-label="Cartas de pagamento">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Cartas de pagamento {{ $isPartial ? 'das parciais' : 'dos informes finais' }}</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'carta' : 'cartas' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="6" />

        <div wire:loading.delay.class="d-none">
            @if ($lists->isEmpty())
                <x-closure.empty-state icon="ri-inbox-line"
                    :title="$hasCriteria ? 'Nenhuma carta com esses filtros' : 'Nenhuma carta liberada'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais cartas.' : 'Quando a Medição/Pagamento encerrar uma medição da sua empresa, a carta aparece aqui para baixar.'" />
            @else
                <div class="ops-table-wrap">
                    <table class="table mp-table ops-table align-middle mb-0">
                        <colgroup>
                            <col style="width: 140px">
                            <col style="width: 200px">
                            <col style="width: 240px">
                            <col style="width: 150px">
                            <col style="width: 280px">
                            <col style="width: 170px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th class="is-left">Nota/OV</th>
                                <th>Informe</th>
                                <th class="is-left">Empreiteira</th>
                                <th>Liberada em</th>
                                <th class="is-left">Recebimento</th>
                                <th><span class="visually-hidden">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lists as $letter)
                                @php
                                    $first = $letter->Receipts->first();
                                    $receiptKey = $letter->first_received_at ? 'received' : 'pending';
                                @endphp
                                <tr wire:key="payment-letter-{{ $letter->id }}" @if ($loop->first) data-tour="carta.linha" @endif>
                                    <td class="is-left"><x-ops.note :note="$letter->Note?->note" /></td>
                                    <td>
                                        @if ($letter->work_report_id || $letter->partial_id)
                                            <x-ops.informe-tag :id="$letter->partial_id ?? $letter->work_report_id" :partial="$isPartial"
                                                :scopes="$letter->scope_label ? [['label' => $letter->scope_label, 'tone' => 'muted']] : []" />
                                        @else
                                            <x-ops.badge sm tone="muted" :label="'D5 ' . ($letter->FiveNote?->note_d5 ?? '—')" hint="D5 sem informe de obra" />
                                        @endif
                                    </td>
                                    <td class="is-left"><span class="d-block text-truncate">{{ $letter->Company?->name ?? '—' }}</span></td>
                                    <td><x-ops.date :date="$letter->released_at" time /></td>
                                    <td class="is-left">
                                        <x-ops.badge :tone="$receiptMeta[$receiptKey][1]" :label="$receiptMeta[$receiptKey][0]" hint="Primeiro download com a declaração assinada" />
                                        @if ($first)
                                            <span class="ops-sub d-block text-truncate">{{ $first->accepted_at->format('d/m/Y H:i') }} · {{ $first->signed_name }}</span>
                                            @if ($letter->Receipts->count() > 1)
                                                <span class="ops-sub d-block">{{ $letter->Receipts->count() }} recebimentos assinados</span>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click="openReceive({{ $letter->id }})"
                                            wire:loading.attr="disabled" wire:target="openReceive" @if ($loop->first) data-tour="carta.baixar" @endif>
                                            <i class="ri-download-2-line" aria-hidden="true"></i> Baixar carta
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-ops.pager :paginator="$lists" :per-page="$perPage" />
            @endif
        </div>
    </section>

    @if ($receiving)
        @php $receivingEyebrow = 'Nota/OV ' . ($receiving->Note?->note ?? '—'); @endphp
        <x-ops.modal title="Recebimento da carta de pagamento" :eyebrow="$receivingEyebrow" close="closeReceive" size="modal-lg" tour="carta-recebimento">
            <p class="ops-modal-note">Para baixar, confirme o recebimento. O aceite é assinado digitalmente e fica registrado com o seu usuário, a data, a hora e o endereço de acesso.</p>

            <x-ops.files class="mb-3" :files="[[
                'key'          => 'letter-' . $receiving->id,
                'name'         => app(\App\Services\Payment\Letters\PaymentLetterService::class)->downloadName($receiving),
                'ext'          => $receiving->extension,
                'size'         => $receiving->size,
                'meta'         => 'liberada em ' . $receiving->released_at?->format('d/m/Y H:i'),
                'locked'       => true,
                'lockedReason' => 'O download sai depois que você assinar o recebimento abaixo',
            ]]" />

            <div class="ops-modal-box ops-finish-form mb-3" data-tour="recebimento.declaracao">
                <div class="ops-finish-facts-title">Declaração de recebimento</div>
                <p class="mb-3">{{ \App\Services\Payment\Letters\PaymentLetterService::STATEMENT_INTRO }}</p>
                <div class="ops-finish-facts mb-3">
                    @foreach ($facts as $fact)
                        <div class="ops-finish-fact @if ($loop->last) is-wide @endif">
                            <div class="ops-finish-fact-label"><i class="{{ $fact['icon'] }}" aria-hidden="true"></i> {{ $fact['label'] }}</div>
                            <div class="ops-finish-fact-value @if ($loop->last) is-code @endif">{{ $fact['value'] }}</div>
                        </div>
                    @endforeach
                </div>
                <p class="ops-sub mb-0">{{ \App\Services\Payment\Letters\PaymentLetterService::STATEMENT_CLOSING }}</p>
            </div>

            <div class="row g-3">
                <div class="col-md-7" data-tour="recebimento.nome">
                    <label class="form-label fw-semibold text-uppercase small" for="letterSignedName">Nome completo de quem recebe</label>
                    <input type="text" id="letterSignedName" class="form-control" maxlength="255" autocomplete="name" wire:model.defer="signedName" placeholder="Nome e sobrenome">
                    <div class="form-text">Usuário logado: {{ auth()->user()->name }}</div>
                </div>
                <div class="col-md-5 d-flex align-items-end">
                    <div class="form-check" data-tour="recebimento.aceite">
                        <input class="form-check-input" type="checkbox" id="letterAccepted" wire:model.defer="accepted">
                        <label class="form-check-label" for="letterAccepted">Li e aceito a declaração de recebimento</label>
                    </div>
                </div>
            </div>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="closeReceive">Cancelar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="receive" wire:loading.attr="disabled" wire:target="receive" data-tour="recebimento.assinar">
                    <i class="ri-download-2-line" aria-hidden="true"></i> Assinar e baixar
                </button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
