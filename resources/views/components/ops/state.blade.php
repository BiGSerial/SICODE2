@props([
    'tone'  => 'muted',
    'label' => null,
    'hint'  => null,
])

{{-- Estado secundário da linha: ponto na cor do tom + texto discreto. Usado na linha de apoio da célula, no lugar de um segundo selo
     (cada célula tem no máximo um selo forte). Tom: green|blue|amber|red|teal|muted. Com `wire:click` vira botão (ex.: histórico). --}}
@if ($attributes->whereStartsWith('wire:click')->isNotEmpty())
    <button type="button" {{ $attributes->class(['ops-state', 'tone-' . $tone, 'is-action']) }} @if ($hint) title="{{ $hint }}" @endif><i aria-hidden="true"></i>{{ $label ?? $slot }}</button>
@else
    <span {{ $attributes->class(['ops-state', 'tone-' . $tone]) }} @if ($hint) title="{{ $hint }}" @endif><i aria-hidden="true"></i>{{ $label ?? $slot }}</span>
@endif
