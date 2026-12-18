@extends('layouts.company')

@section('breadcrumb')
    <nav aria-label="breadcrumb" class="py-0 my-0">
        <ol class="breadcrumb bg-light px-3 pt-3 rounded-3">
            <li class="breadcrumb-item"><a href="{{ route('partner.main.viability') }}">Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('partner.work_schedule.index') }}">Obras para programar</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ (int) $note->type_note === 2 ? 'OV' : 'Nota' }} {{ $note->note }}</li>
        </ol>
    </nav>
@endsection

@section('menu')
    @livewire('partner.menu')
@endsection

@section('content')
    @livewire('work-schedules.partner-work', ['noteId' => $note->id])
@endsection
