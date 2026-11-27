@props([
    'kind'  => 'start',
    'label' => null,
    'icon'  => null,
])

{{-- Botão de ação da linha nos acompanhamentos de Serviços (padrão do Acompanhamento de Levantamento): sempre ícone + verbo visível.
     `kind` fixa cor, ícone e texto padrão; `label`/`icon` só para variar o texto (ex.: Continuar/Retomar) sem mudar o desenho.
       start    → principal (azul): Iniciar / Continuar / Retomar
       transfer → secundária: Transferir
       details  → secundária: Ver detalhes
       finish   → vermelha: Finalizar (informe cancelado)
       return   → contorno vermelho: Devolver (informe para a empreiteira)
     O resto (wire:click, title) vem do chamador. --}}
@php
    $presets = [
        'start'    => ['btn-primary', 'ri-play-circle-line', 'Iniciar'],
        'transfer' => ['btn-outline-secondary', 'ri-exchange-fill', 'Transferir'],
        'details'  => ['btn-outline-secondary', 'ri-eye-line', 'Ver detalhes'],
        'finish'   => ['btn-danger', 'ri-checkbox-circle-line', 'Finalizar'],
        'return'   => ['btn-outline-danger', 'ri-delete-back-2-line', 'Devolver'],
    ];
    [$variant, $defaultIcon, $defaultLabel] = $presets[$kind] ?? $presets['start'];
@endphp
<button type="button" {{ $attributes->class(['btn', $variant, 'btn-sm', 'ops-action']) }}>
    <i class="{{ $icon ?? $defaultIcon }}" aria-hidden="true"></i> {{ $label ?? $defaultLabel }}
</button>
