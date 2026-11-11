@props([
    'user' => null,
    // sm 24px · md 34px · lg 44px
    'size' => 'md',
])

{{-- Avatar do usuário (`User::avatar_url`). As iniciais ficam por baixo da imagem: se a foto não carregar, elas aparecem. --}}
@php
    // Usuário deletado (soft delete): avatar em preto e branco, esmaecido.
    $inactive = $user && method_exists($user, 'trashed') && $user->trashed();
    $name     = trim((string) ($user?->name ?? ''));
    $initials = $name !== '' ? mb_strtoupper(collect(preg_split('/\s+/', $name))->filter()->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('')) : '?';
@endphp
<span {{ $attributes->class(['ui-avatar', 'ui-avatar--' . $size, 'is-inactive' => $inactive]) }} title="{{ ($name ?: 'Desconhecido') . ($inactive ? ' (usuário removido)' : '') }}">
    <span class="ui-avatar-initials" aria-hidden="true">{{ $initials }}</span>
    @if ($user)
        <img src="{{ $user->avatar_url }}" alt="{{ $name }}" loading="lazy" decoding="async">
    @endif
</span>
