{{-- Retorno interno dentro da atividade (ServicesController::internalReturns / internalReturnsRequested): layout e menu da própria atividade. --}}
@extends('layouts.padrao')

@section('breadcrumb')
    <nav aria-label="breadcrumb" class="py-0 my-0">
        <ol class="breadcrumb bg-light px-3 pt-3 rounded-3">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item">Serviços</li>
            <li class="breadcrumb-item"><a href="{{ route('services.main', ['service' => $service->uuid]) }}">{{ $service->service }}</a></li>
            @isset($parent)
                <li class="breadcrumb-item"><a href="{{ $parent['url'] }}">{{ $parent['label'] }}</a></li>
            @endisset
            <li class="breadcrumb-item active" aria-current="page">{{ $crumb }}</li>
        </ol>
    </nav>
@endsection

@section('menu')
    @include('services.' . $service->folder . '.menu')
@endsection

@section('content')
    @livewire($component, $params, key($component . '-ri'))
@endsection
