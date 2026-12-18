@extends('layouts.padrao')

@section('breadcrumb')
    <nav aria-label="breadcrumb" class="py-0 my-0">
        <ol class="breadcrumb bg-light px-3 pt-3 rounded-3">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                <li class="breadcrumb-item">Programação</li>
                <li class="breadcrumb-item active" aria-current="page">Responsáveis por regional</li>
            </ol>
        </ol>
    </nav>
@endsection

@section('menu')
    @livewire('work-schedules.menu', key('work-schedules-menu'))
@endsection

@section('content')
    @livewire('work-schedules.members', key('work-schedules-members'))
@endsection
