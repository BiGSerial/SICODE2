@php
    $situationFilter = $this->filterValues('situation');
    $letterService = app(\App\Services\Payment\Letters\PaymentLetterService::class);
@endphp

{{-- ENGENHARIA → CARTAS DE PAGAMENTO. Lista de controle: docs/PADRAO_LISTAS_OPERACIONAIS.md §10. Regra: PaymentLetterService
     (docs/pagamento/CARTA_DE_PAGAMENTO.md): só baixa depois do aceite assinado da parceira; retida e sem aceite só mostram a situação. --}}
<div class="closure-dash my-panel ops-list ops-control" x-data="opsSelection()">

    <x-ops.hero class="ops-hero--control" eyebrow="Engenharia · Informes" title="Cartas de pagamento"
        subtitle="Cartas que a Medição/Pagamento anexou para as parceiras. O download fica liberado depois que a parceira assina o recebimento.">
        <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="zipFiltered" wire:loading.attr="disabled" wire:target="zipFiltered" data-tour="engcarta.zip"
            data-confirm="Todas as cartas assinadas do filtro atual vão para um ZIP. O link chega na Central de Notificações." data-confirm-title="Baixar as cartas do filtro?" data-confirm-ok="Sim, montar o ZIP">
            <i class="ri-download-2-line" aria-hidden="true"></i> Baixar assinadas do filtro (ZIP)
        </button>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Resumo das cartas" data-tour="engcarta.cartoes">
        @foreach ($situations as $key => [$label, $tone, $icon])
            <x-ops.stat :tone="$tone" :label="$label" :value="number_format($counts[$key], 0, ',', '.')" :icon="$icon" :active="$situationFilter === [$key]"
                wire:click.prevent="quickSituation('{{ $key }}')" :title="'Filtrar: ' . $label" />
        @endforeach
    </section>

    <section class="ops-toolbar" aria-label="Filtros das cartas">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.debounce.500ms="search" placeholder="Nota/OV, D5 ou nome do arquivo…" label="Buscar carta" />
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
                <h2 class="mp-panel-title">Cartas de pagamento das parceiras</h2>
                <div class="mp-panel-sub">{{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'carta' : 'cartas' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="8" :cols="8" />

        <div wire:loading.delay.class="d-none">
            @if ($lists->isEmpty())
                <x-closure.empty-state icon="ri-inbox-line"
                    :title="$hasCriteria ? 'Nenhuma carta com esses filtros' : 'Nenhuma carta anexada'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais cartas.' : 'As cartas aparecem aqui quando a Medição/Pagamento encerra uma medição.'" />
            @else
                <div class="ops-table-wrap">
                    <table class="table mp-table ops-table align-middle mb-0">
                        <colgroup>
                            <col style="width: 44px">
                            <col style="width: 130px">
                            <col style="width: 150px">
                            <col style="width: 200px">
                            <col style="width: 140px">
                            <col style="width: 130px">
                            <col style="width: 270px">
                            <col style="width: 230px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th data-tour="engcarta.marcar">
                                    <input class="form-check-input" type="checkbox" :checked="pageChecked()" @change="togglePage($event.target.checked)" aria-label="Marcar todas as cartas assinadas da página">
                                </th>
                                <th class="is-left">Nota/OV</th>
                                <th>Informe</th>
                                <th class="is-left">Empreiteira</th>
                                <th>Anexada em</th>
                                <th>Liberada em</th>
                                <th class="is-left">Situação</th>
                                <th><span class="visually-hidden">Ações</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lists as $letter)
                                @php
                                    [$sLabel, $sTone, $sIcon] = $situations[$letter->situation];
                                    $signed = $letter->situation === 'signed';
                                    $first = $letter->Receipts->first();
                                @endphp
                                <tr wire:key="eng-letter-{{ $letter->id }}" @if ($loop->first) data-tour="engcarta.linha" @endif>
                                    <td>
                                        <input class="form-check-input" type="checkbox" data-ops-row value="{{ $letter->id }}" wire:model.defer="selected" @change="recount()"
                                            @disabled(!$signed) @if (!$signed) title="Só cartas assinadas pela parceira entram no ZIP" @endif
                                            aria-label="Selecionar a carta da nota {{ $letter->Note?->note }}">
                                    </td>
                                    <td class="is-left"><x-ops.note :note="$letter->Note?->note" /></td>
                                    <td>
                                        @if ($letter->work_report_id || $letter->partial_id)
                                            <x-ops.informe-tag :id="$letter->partial_id ?? $letter->work_report_id" :partial="$letter->kind === 'partial'"
                                                :scopes="$letter->scope_label ? [['label' => $letter->scope_label, 'tone' => 'muted']] : []" />
                                        @else
                                            <x-ops.badge sm tone="muted" :label="'D5 ' . ($letter->FiveNote?->note_d5 ?? '—')" hint="D5 sem informe de obra" />
                                        @endif
                                    </td>
                                    <td class="is-left"><span class="d-block text-truncate">{{ $letter->Company?->name ?? '—' }}</span></td>
                                    <td>
                                        <x-ops.date :date="$letter->attached_at" time />
                                        <span class="ops-sub d-block text-truncate">{{ $letter->AttachedBy?->name ?? '—' }}</span>
                                    </td>
                                    <td>
                                        @if ($letter->released_at)
                                            <x-ops.date :date="$letter->released_at" time />
                                        @else
                                            <span class="ops-empty">—</span>
                                        @endif
                                    </td>
                                    <td class="is-left">
                                        <x-ops.badge :tone="$sTone" :icon="$sIcon" :label="$sLabel" />
                                        @if ($letter->situation === 'retained')
                                            <span class="ops-sub d-block">Anexada; liberada quando a Medição encerrar a D5 {{ $letter->FiveNote?->note_d5 ? 'nº ' . $letter->FiveNote->note_d5 : '' }}</span>
                                        @elseif ($letter->situation === 'missing')
                                            <span class="ops-sub d-block text-truncate" title="{{ $letter->missing_reason }}">Motivo: {{ $letter->missing_reason }}</span>
                                        @elseif ($signed && $first)
                                            <span class="ops-sub d-block text-truncate">{{ $first->signed_name }} · {{ $first->accepted_at->format('d/m/Y H:i') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @if ($signed)
                                            <div class="d-inline-flex gap-1" @if ($loop->first) data-tour="engcarta.acoes" @endif>
                                                <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click="download({{ $letter->id }})" wire:loading.attr="disabled" wire:target="download">
                                                    <i class="ri-download-2-line" aria-hidden="true"></i> Baixar
                                                </button>
                                                <button type="button" class="btn btn-outline-secondary btn-sm ops-action" wire:click="openTerm({{ $letter->id }})">
                                                    <i class="ri-file-shield-2-line" aria-hidden="true"></i> Ver termo
                                                </button>
                                            </div>
                                        @else
                                            <span class="ops-empty" title="O download fica liberado depois que a parceira assinar o recebimento">Sem download</span>
                                        @endif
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

    <div wire:ignore>
        <x-ops.selection-bar>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="zipSelected" wire:loading.attr="disabled" wire:target="zipSelected">
                <i class="ri-download-2-line" aria-hidden="true"></i> Baixar selecionadas (ZIP)
            </button>
        </x-ops.selection-bar>
    </div>

    @if ($term)
        @php $termEyebrow = 'Nota/OV ' . ($term->Note?->note ?? '—') . ' · ' . ($term->Company?->name ?? '—'); @endphp
        <x-ops.modal title="Termo de recebimento da carta" :eyebrow="$termEyebrow" close="closeTerm" size="modal-lg" tour="carta-termo">
            <div class="ops-modal-box mb-3" data-tour="termo.carta">
                <div class="fw-semibold mb-2">Carta</div>
                <x-ops.files class="mb-2" :files="[[
                    'key'      => 'letter-' . $term->id,
                    'name'     => $letterService->downloadName($term),
                    'ext'      => $term->extension,
                    'size'     => $term->size,
                    'preview'  => route('engineers.payment_letters.preview', $term->id),
                    'thumb'    => route('engineers.payment_letters.preview', $term->id),
                    'id'       => $term->id,
                ]]" download-action="download" />
                <div class="ops-sub">Anexada em {{ $term->attached_at->format('d/m/Y H:i:s') }} por {{ $term->AttachedBy?->name ?? '—' }} · liberada em {{ $term->released_at?->format('d/m/Y H:i:s') ?? '—' }} por {{ $term->ReleasedBy?->name ?? '—' }}</div>
                <div class="ops-sub text-break">SHA-256 do arquivo: {{ $term->sha256 }}</div>
            </div>

            <div data-tour="termo.aceites">
                @foreach ($term->Receipts as $receipt)
                    <div class="ops-modal-box mb-3">
                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                            <div class="fw-semibold">{{ $loop->first ? 'Recebimento' : 'Novo download' }} · {{ $receipt->accepted_at->format('d/m/Y') }} às {{ $receipt->accepted_at->format('H:i:s') }}</div>
                            <x-ops.badge sm :tone="$receipt->integrity_ok ? 'green' : 'red'" :label="$receipt->integrity_ok ? 'Arquivo íntegro' : 'Arquivo divergente'" />
                        </div>
                        <div><strong>Assinado por:</strong> {{ $receipt->signed_name }}</div>
                        <div><strong>Usuário logado:</strong> {{ $receipt->User?->name ?? '—' }} · <strong>IP:</strong> {{ $receipt->ip ?: '—' }}</div>
                        <p class="mt-2 mb-1">{{ $receipt->statement_text }}</p>
                        <div class="ops-sub text-break">Assinatura do aceite (SHA-256): {{ $receipt->signature }}</div>
                    </div>
                @endforeach
            </div>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="closeTerm">Fechar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="download({{ $term->id }})" wire:loading.attr="disabled" wire:target="download">
                    <i class="ri-download-2-line" aria-hidden="true"></i> Baixar carta
                </button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
