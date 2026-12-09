@extends('layouts.padrao')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item">Qualidade</li>
        <li class="breadcrumb-item active" aria-current="page">Motivos de rejeição</li>
    </ol>
@endsection

@section('menu')
    @include('quality._menu')
@endsection

{{-- Motivos de rejeição: o cadastro único de catálogos (docs/admin/CATALOGOS.md), travado no catálogo da Qualidade. --}}
@section('content')
    @livewire('admin.catalog.manager', ['only' => 'qualidade-rejeicao', 'heading' => [
        'eyebrow'  => 'Qualidade · Configuração',
        'title'    => 'Motivos de rejeição',
        'subtitle' => 'O que o N1 e o N2 escolhem ao devolver uma obra. Escolha um motivo para ver e cadastrar os detalhes dele; ligue o 1º e o 2º ciclo em que cada um aparece.',
    ]], key('quality-reasons'))
@endsection
