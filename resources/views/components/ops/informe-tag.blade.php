@props([
    'id'      => null,
    'partial' => false,
    'scopes'  => [],
    'canceled' => false,
    'codes'   => null,
    'compact' => false,
    'inline'  => false,
])

{{-- `inline`: siglas e número na mesma linha (célula de lista, gramática da linha). `codes` (opcional) troca o topo por siglas da atividade: [['label' => 'D5', 'key' => 'network|connection|final|partial|general|ri|d5', 'hint' => ...]]; sem `id`, a linha de baixo fica em branco. --}}
{{-- Etiqueta do informe (tipo + escopo + número) em duas linhas: FINAL (verde) ou PARCIAL (amarelo) e, ao lado, o escopo (do final ou da parcial)
     (Rede azul, Ligação amarelo, Geral azul claro); embaixo, em branco, o número do informe. `scopes` = [['label' => , 'tone' => blue|amber|muted]]. --}}
@php
    $scopeKey = static fn (array $scope): string => match (\Illuminate\Support\Str::of($scope['label'] ?? '')->ascii()->lower()->toString()) {
        'rede'    => 'network',
        'ligacao' => 'connection',
        'geral'   => 'general',
        default   => match ($scope['tone'] ?? 'muted') {
            'blue'  => 'network',
            'amber' => 'connection',
            default => 'general',
        },
    };
@endphp

<span {{ $attributes->class(['ops-informe-tag', 'is-compact' => $compact, 'is-inline' => $inline]) }} @if (! $codes) title="{{ $partial ? 'Informe parcial' : 'Informe final' }}{{ collect($scopes)->pluck('label')->map(fn ($l) => ' · ' . $l)->implode('') }}{{ $id ? ' nº ' . $id : '' }}" @endif>
    <span class="ops-informe-tag-head">
        @if ($codes)
            @foreach ($codes as $code)
                <span class="ops-informe-tag-seg is-{{ $code['key'] }}" @if (! empty($code['hint'])) title="{{ $code['hint'] }}" @endif>{{ $code['label'] }}</span>
            @endforeach
        @else
            <span class="ops-informe-tag-seg is-{{ $partial ? 'partial' : ($canceled ? 'canceled' : 'final') }}">{{ $compact ? ($partial ? 'P' : 'F') : ($partial ? 'PARCIAL' : 'FINAL') }}</span>
            @foreach ($scopes as $scope)
                <span class="ops-informe-tag-seg is-{{ $scopeKey($scope) }}" @if (! empty($scope['hint'])) title="{{ $scope['hint'] }}" @endif>{{ $compact ? mb_strtoupper(mb_substr($scope['label'], 0, 1)) : mb_strtoupper($scope['label']) }}</span>
            @endforeach
        @endif
    </span>
    <span class="ops-informe-tag-id">@if ($id)#{{ $id }}@else&nbsp;@endif</span>
</span>
