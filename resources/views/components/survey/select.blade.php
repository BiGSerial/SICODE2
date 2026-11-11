@props([
    'label',
    // Opções: objetos {value, reason} (SelectOptions) ou {id, name} (catálogos).
    'options',
    'required' => true,
])

@php
    // O nome do campo vem do wire:model passado ao componente (também usado no erro de validação e no id).
    $model = $attributes->wire('model')->value();
    $id    = 'survey-select-' . str_replace('.', '-', $model);
@endphp

{{-- Seletor padrão dos formulários de encerramento do Levantamento (normal e da Qualidade): mesmo rótulo, asterisco e classes. --}}
<label class="form-label fw-semibold" for="{{ $id }}">{{ $label }}@if ($required) <span class="text-danger">*</span>@endif</label>
<select id="{{ $id }}" {{ $attributes->class(['form-select', 'border', 'border-1', 'is-invalid' => $errors->has($model)]) }}>
    <option value="">Selecione...</option>
    @foreach ($options as $option)
        {{-- Model do catálogo: id/name (não ler `reason`: no model da Causa é a relação com o Motivo). Opção de SelectOptions: value/reason. --}}
        @if ($option instanceof \Illuminate\Database\Eloquent\Model)
            <option value="{{ $option->getKey() }}">{{ $option->name }}</option>
        @else
            <option value="{{ $option->value }}">{{ $option->reason }}</option>
        @endif
    @endforeach
</select>
@error($model)
    <div class="invalid-feedback">{{ $message }}</div>
@enderror
