@extends('layouts.padrao')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item">Qualidade</li>
        <li class="breadcrumb-item">{{ $level === 'n1' ? 'N1 · Minhas obras' : 'N2 · Decisões' }}</li>
        <li class="breadcrumb-item active" aria-current="page">{{ $label }}</li>
    </ol>
@endsection

@section('menu')
    @include('quality._menu')
@endsection

@section('content')
    @include('quality._styles')
    @livewire('quality.board', ['level' => $level, 'tab' => $tab], key('quality-board-' . $level . '-' . $tab))
@endsection
