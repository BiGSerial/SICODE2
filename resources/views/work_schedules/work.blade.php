@extends('layouts.padrao')

@section('breadcrumb')
    <nav aria-label="breadcrumb" class="py-0 my-0">
        <ol class="breadcrumb bg-light px-3 pt-3 rounded-3">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                <li class="breadcrumb-item"><a href="{{ route('work_schedule.pending') }}">Programação</a></li>
                <li class="breadcrumb-item active" aria-current="page">Obra {{ $note->note }}</li>
            </ol>
        </ol>
    </nav>
@endsection

@section('menu')
    @livewire('work-schedules.menu', key('work-schedules-menu'))
@endsection

@section('content')
    @livewire('work-schedules.work', ['noteId' => $note->id], key('work-schedules-work-' . $note->id))
@endsection
