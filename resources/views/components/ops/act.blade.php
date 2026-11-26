@props([
    'icon',
    'label',
    'primary' => false,
    'badge'   => null,
])

{{-- Botão de um grupo de ações (<div class="ops-actions">): a ação principal mostra ícone + nome; as demais só o ícone.
     Ao passar o mouse (ou focar) um botão, ele mostra o nome e os outros recolhem para o ícone, com animação; ao sair, volta ao padrão.
     `badge` = contagem que fica sempre visível (ex.: apontamentos). Cor = classe Bootstrap do chamador (btn-primary, btn-outline-…). --}}
<button type="button" {{ $attributes->class(['btn btn-sm ops-act', 'is-primary' => $primary]) }} title="{{ $label }}" aria-label="{{ $label }}">
    <i class="{{ $icon }}" aria-hidden="true"></i>
    @if ($badge !== null)
        <span class="ops-act-badge">{{ $badge }}</span>
    @endif
    <span class="ops-act-label">{{ $label }}</span>
</button>
