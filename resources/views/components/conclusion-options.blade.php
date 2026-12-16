@props(['list', 'current' => null, 'except' => []])
{{-- Opções de conclusão da atividade (cadastro em Categorias e motivos → Conclusões). `current` = valor já gravado: continua visível mesmo desativado. --}}
@php $options = \App\Support\Conclusions\Conclusions::options($list); @endphp
@foreach ($options as $value => $label)
    @continue(in_array((string) $value, $except, true))
    <option value="{{ $value }}">{{ $label }}</option>
@endforeach
@if (filled($current) && $current !== '0' && !array_key_exists($current, $options))
    <option value="{{ $current }}">{{ $current }}</option>
@endif
