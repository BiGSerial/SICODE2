@props([
    'pedido'   => null,
    'material' => null,
])

{{-- Célula "Pedido · material" das listas da etapa de projeto: o pedido em cima e o material embaixo, em menor destaque.
     Só na tela; no Excel cada um segue na sua coluna. --}}
<span class="d-block text-truncate" title="{{ $pedido }}">{{ $pedido ?: '—' }}</span>
@if ($material)
    <span class="ops-sub ops-note-sub d-block text-truncate" title="Material: {{ $material }}">{{ $material }}</span>
@endif
