@extends('layouts.padrao')

@section('breadcrumb')
    <nav aria-label="breadcrumb" class="py-0 my-0">
        <ol class="breadcrumb bg-light px-3 pt-3 rounded-3">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
            <li class="breadcrumb-item">Construção</li>
            <li class="breadcrumb-item">{{ $service->service }}</li>
            <li class="breadcrumb-item active" aria-current="page">Obras contratadas</li>
        </ol>
    </nav>
@endsection

@section('menu')
    @livewire('construction.hiring.menu', ['service' => $service->uuid])
@endsection

@section('content')
    {{-- Obras contratadas: lista de controle (docs/PADRAO_LISTAS_OPERACIONAIS.md §10). Sem script na página: confirmação por
         data-confirm (resources/js/ops/confirm.js) e erro pelo alerta padrão (ops-error). --}}
    @livewire('construction.hiring.histhiring', ['service' => $service->uuid])
@endsection
