@props([
    'items' => [],
])

{{-- Carimbo de tempos (acompanhamento): uma linha por tempo, rótulo à esquerda e "N dias" à direita na cor da faixa.
     `items` = [['label' => 'Despachado', 'days' => 47, 'date' => Carbon|null, 'rule' => 'dispatch'|'assigned'|… (App\Support\Ops\ControlAge),
     'ok' => ?, 'warn' => ? (faixa própria), 'tone' => ? (tom já calculado pela tela)]]. Sem dias: "—". Texto por App\Support\Ops\DateLabel. --}}
<span {{ $attributes->class(['ops-times']) }}>
    @foreach ($items as $item)
        @php
            $days  = $item['days'] ?? null;
            $limit = \App\Support\Ops\ControlAge::rule($item['rule'] ?? 'dispatch', $item['ok'] ?? null, $item['warn'] ?? null);
            $tone  = $days === null ? 'muted' : ($item['tone'] ?? \App\Support\Ops\ControlAge::tone($days, $limit));
            $date  = $item['date'] ?? null;
            $hint  = ($date ? \Carbon\Carbon::parse($date)->format('d/m/Y') . ' · ' : '') . ($item['hint'] ?? \App\Support\Ops\ControlAge::hint($days, $limit));
        @endphp
        <span class="ops-times-row tone-{{ $tone }}" title="{{ $hint }}">
            <span class="ops-times-label">{{ $item['label'] }}</span>
            <span class="ops-times-value">{{ \App\Support\Ops\DateLabel::since($days) ?? '—' }}</span>
        </span>
    @endforeach
</span>
