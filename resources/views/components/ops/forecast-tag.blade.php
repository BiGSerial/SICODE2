@props([
    'elapsed' => null,
    'at'      => null,
    'tone'    => 'muted',
    'hint'    => null,
    'note'    => null,
])

{{-- Carimbo de tempo + previsão, no desenho da etiqueta do informe (<x-ops.informe-tag>): em cima, na cor do tom, o tempo decorrido
     ("12 dias", texto de App\Support\Ops\DateLabel); embaixo, em branco, a data PREVISTA ("prev. 15/12/2026") ou, sem previsão,
     `note` (ex.: "com a parceira"). Previsão não é prazo regulatório: a dica (`hint`) diz a regra. Tom: green|amber|red|muted. --}}
<span {{ $attributes->class(['ops-informe-tag', 'ops-forecast-tag', 'is-compact']) }} @if ($hint) title="{{ $hint }}" @endif>
    <span class="ops-informe-tag-head">
        <span class="ops-informe-tag-seg ops-forecast-seg tone-{{ $tone }}">{{ $elapsed === null ? '—' : \App\Support\Ops\DateLabel::since((int) $elapsed) }}</span>
    </span>
    <span class="ops-informe-tag-id">
        @if ($at)
            prev. {{ ($at instanceof \Carbon\CarbonInterface ? $at : \Carbon\Carbon::parse($at))->format('d/m/Y') }}
        @else
            {{ $note ?: 'sem previsão' }}
        @endif
    </span>
</span>
