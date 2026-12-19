@props(['where' => ''])
{{-- Variáveis permitidas no texto de aviso/manutenção (App\Support\Notices\NoticeVars): só endereço e nome do sistema. --}}
<div class="form-text">
    Pode usar no texto{{ $where }}:
    @foreach (\App\Support\Notices\NoticeVars::VARS as $var => $what)
        <code>{{ $var }}</code> ({{ $what }}: {{ \App\Support\Notices\NoticeVars::values()[$var] }})@if (!$loop->last);@endif
    @endforeach
</div>
