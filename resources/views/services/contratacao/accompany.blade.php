@extends('layouts.padrao')

@section('breadcrumb')
    <nav aria-label="breadcrumb" class="py-0 my-0">
        <ol class="breadcrumb bg-light px-3 pt-3 rounded-3">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item">Contratação</li>
            <li class="breadcrumb-item">{{ $service->service }}</li>
            <li class="breadcrumb-item active" aria-current="page">À contratar</li>
        </ol>
    </nav>
@endsection

@section('menu')
    @livewire('construction.hiring.menu', ['service' => $service->uuid])
@endsection

@section('content')
    @livewire('construction.hiring.accompany', ['service' => $service->uuid])
@endsection
