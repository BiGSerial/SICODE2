@props(['orders'])
@php $summary = \App\Services\ProjectReview\ProjectReviewOrdersSummary::class; @endphp

{{-- Ordens e valores de uma análise (modais da Análise de Projeto): comparativo origem × rodada, totalizador e histórico por ordem.
     `orders` = ProjectReviewOrdersSummary::build(). --}}
<details class="pr-card" open>
    <summary class="pr-card-head">
        <i class="ri-money-dollar-circle-line" aria-hidden="true"></i>
        <h6 class="pr-card-title">Ordens e valores</h6>
        <span class="pr-card-aside">
            <x-ops.badge sm :tone="$summary::deltaTone($orders['net'])" :label="'Saldo ' . $summary::deltaLabel($orders['net'])" hint="Diferença entre a rodada de origem e a rodada em análise" />
        </span>
    </summary>
    <div class="pr-card-body">
        <p class="pr-subtitle">Origem × {{ $orders['round'] }}ª rodada</p>
        <div class="pr-table-wrap">
            <table class="pr-table">
                <colgroup><col><col style="width: 26%"><col><col style="width: 26%"></colgroup>
                <thead>
                    <tr><th>Ordem de origem</th><th class="is-right">Total</th><th>Ordem atual</th><th class="is-right">Total · diferença</th></tr>
                </thead>
                <tbody>
                    @forelse ($orders['comparison'] as $cmp)
                        <tr>
                            <td class="copy-text" data-value="{{ $cmp['oldOrder'] }}">{{ $cmp['oldOrder'] ?? '—' }}</td>
                            <td class="is-right"><x-ops.money :value="$cmp['oldTotal']" /></td>
                            <td class="copy-text" data-value="{{ $cmp['newOrder'] }}">{{ $cmp['newOrder'] ?? '—' }}</td>
                            <td class="is-right">
                                <x-ops.money :value="$cmp['newTotal']" />
                                <span class="ops-sub" title="{{ ucfirst($summary::deltaLabel($cmp['delta'])) }}">
                                    <x-ops.money :value="$cmp['delta']" signed />
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="ops-empty">Sem ordens para comparar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="pr-totals">
            <x-ops.badge tone="red" icon="ri-arrow-up-line" hint="Soma dos aumentos do comparativo">Aumento <x-ops.money :value="$orders['increase']" /></x-ops.badge>
            <x-ops.badge tone="green" icon="ri-arrow-down-line" hint="Soma das reduções do comparativo">Economia <x-ops.money :value="$orders['economy']" /></x-ops.badge>
            <x-ops.badge :tone="$summary::deltaTone($orders['net'])" icon="ri-scales-3-line" hint="Aumento menos economia">Saldo <x-ops.money :value="abs($orders['net'])" /> ({{ $summary::deltaLabel($orders['net']) }})</x-ops.badge>
        </div>

        @if ($orders['history'])
            <p class="pr-subtitle mt-3">Histórico por ordem</p>
            <div class="pr-table-wrap">
                <table class="pr-table">
                    <colgroup><col style="width: 28%"><col style="width: 9%"><col style="width: 21%"><col><col><col></colgroup>
                    <thead>
                        <tr><th>Ordem</th><th>Rod.</th><th>Enviado</th><th class="is-right">Total</th><th class="is-right">Empresa</th><th class="is-right">Cliente</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($orders['history'] as $entry)
                            @foreach ($entry['rounds'] as $r)
                                <tr @class(['is-current' => $r['isCurrent']])>
                                    <td>{{ $loop->first ? $entry['order'] : '' }}</td>
                                    <td>{{ $r['round'] }}ª</td>
                                    <td>{{ $r['sentAt'] ? \Carbon\Carbon::parse($r['sentAt'])->format('d/m/Y H:i') : '—' }}</td>
                                    <td class="is-right"><x-ops.money :value="$r['total']" /></td>
                                    <td class="is-right"><x-ops.money :value="$r['company']" /></td>
                                    <td class="is-right"><x-ops.money :value="$r['client']" /></td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</details>