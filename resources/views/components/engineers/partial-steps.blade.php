@props([
    'partial',
    'dark'  => false,
    'dates' => true,
])

{{-- Linha do tempo da parcial: Entregue → Aprovação → Fiscalização → Medição → Concluído.
     Cada etapa que aconteceu mostra a data (e a hora) embaixo; a rejeitada também, com o X; a etapa ativa pulsa.
     Regras em App\Services\Engineers\PartialProgress. Estilo: resources/sass/closure/_steps.scss. --}}
@php
    $steps = \App\Services\Engineers\PartialProgress::steps($partial);
    $icons = ['done' => 'ri-check-line', 'current' => 'ri-time-line', 'rejected' => 'ri-close-line', 'todo' => ''];
    // Início e fim têm ícone próprio: a entrega (caminhão) e o concluído (bandeira), em qualquer situação.
    $keyIcons = ['delivered' => 'ri-truck-line', 'finalized' => 'ri-flag-2-line'];
    $names    = ['done' => 'concluída', 'current' => 'em andamento', 'rejected' => 'rejeitada', 'todo' => 'pendente'];
@endphp

<ol {{ $attributes->class(['pstep', 'is-dark' => $dark]) }} aria-label="Posição do informe parcial: {{ \App\Services\Engineers\PartialProgress::headline($partial) }}">
    @foreach ($steps as $step)
        @php
            $icon = $step['state'] === 'rejected' ? $icons['rejected'] : ($keyIcons[$step['key']] ?? $icons[$step['state']]);
        @endphp
        <li class="pstep-item is-{{ $step['state'] }} is-{{ $step['key'] }}"
            title="{{ $step['label'] }} · {{ $names[$step['state']] }}{{ $step['at'] && $step['state'] !== 'todo' ? ' · ' . $step['at']->format('d/m/Y H:i') : '' }}{{ $step['by'] ? ' · ' . $step['by'] : '' }}">
            <span class="pstep-dot"><i class="{{ $icon }}" aria-hidden="true"></i></span>
            <span class="pstep-label">{{ $step['label'] }}</span>
            @if ($dates && $step['at'] && $step['state'] !== 'todo')
                <span class="pstep-date">{{ $step['at']->format('d/m/Y') }}</span>
                <span class="pstep-time">{{ $step['at']->format('H:i') }}</span>
            @endif
        </li>
    @endforeach
</ol>
