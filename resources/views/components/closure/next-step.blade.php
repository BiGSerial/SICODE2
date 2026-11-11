@props([
    // Resultado de CloseSteps::summary(): icon, iconClass (is-ready | is-warning), label, message.
    'summary',
    // Lembretes em selo (não bloqueiam): [['icon' => 'ri-...', 'label' => 'Sem arquivos', 'hint' => '...'], ...]
    'alerts' => [],
])

{{-- Barra "Próximo passo" dos formulários de encerramento. Estilo em resources/sass/closure/_next-step.scss. --}}
<div {{ $attributes->class(['next-step']) }} role="status" aria-live="polite">
    <span class="next-step__icon {{ $summary['iconClass'] }}" aria-hidden="true"><i class="{{ $summary['icon'] }}"></i></span>
    <div class="next-step__body">
        <div class="next-step__eyebrow">{{ $summary['ready'] ?? false ? 'Pronto' : 'Próximo passo' }}</div>
        <div class="next-step__label">{{ $summary['label'] }}</div>
        <div class="next-step__message">{{ $summary['message'] }}</div>
    </div>
    @if (count($alerts))
        <div class="next-step__alerts">
            @foreach ($alerts as $alert)
                <span class="next-step__pill is-warning" title="{{ $alert['hint'] ?? $alert['label'] }}"><i class="{{ $alert['icon'] }}" aria-hidden="true"></i> {{ $alert['label'] }}</span>
            @endforeach
        </div>
    @endif
</div>
