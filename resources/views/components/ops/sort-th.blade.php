@props([
    'label',
    'dir'    => '',
    'action',
    'hint'   => null,
])

{{-- Cabeçalho ordenável: clique alterna crescente → decrescente → ordem padrão da lista. `dir` = '' | 'asc' | 'desc'. --}}
<th {{ $attributes }} aria-sort="{{ $dir === 'asc' ? 'ascending' : ($dir === 'desc' ? 'descending' : 'none') }}">
    <button type="button" class="ops-sort" wire:click="{{ $action }}" title="{{ $hint ?? 'Ordenar por ' . mb_strtolower($label) }}">
        {{ $label }} <i class="{{ $dir === 'asc' ? 'ri-sort-asc' : ($dir === 'desc' ? 'ri-sort-desc' : 'ri-arrow-up-down-line') }}" aria-hidden="true"></i>
    </button>
</th>
