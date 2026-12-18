@props([
    'tabs',
    'current',
    'counts' => [],
    'action' => 'goTo',
    'label'  => 'Seções',
])

{{-- Seções de um modal grande (cadastro com vários assuntos): `tabs` = chave => rótulo; `counts` = chave => número ao lado do rótulo.
     A seção atual é estado do servidor (`$action('chave')`), nunca aba do Bootstrap: o morph do Livewire a devolveria para a primeira. --}}
<nav {{ $attributes->class(['ops-modal-tabs']) }} aria-label="{{ $label }}">
    @foreach ($tabs as $key => $text)
        <button type="button" wire:click="{{ $action }}('{{ $key }}')" @class(['ops-modal-tab', 'is-current' => $key === $current]) @if ($key === $current) aria-current="true" @endif>
            {{ $text }}
            @isset($counts[$key])<span class="ops-modal-tab-count">{{ $counts[$key] }}</span>@endisset
        </button>
    @endforeach
</nav>
