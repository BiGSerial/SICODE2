@extends('layouts.padrao')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item">Qualidade</li>
        <li class="breadcrumb-item">N2 · Decisões</li>
        <li class="breadcrumb-item active" aria-current="page">Por empresa</li>
    </ol>
@endsection

@section('menu')
    @include('quality._menu')
@endsection

@section('content')
    @include('quality._styles')
    <div class="closure-dash my-panel ops-list">
        <x-ops.hero eyebrow="Qualidade · N2" title="Decisões" subtitle="Onde estão as obras em andamento das suas empresas: com os usuários, no N1 ou no N2." />
        @include('quality._feedback')
        @livewire('quality.stage-strip', ['level' => 'n2', 'tab' => 'empresas'], key('stage-strip'))

        <section class="mp-panel mb-3" aria-labelledby="qn2-companies-title">
            <div class="mp-panel-head">
                <div>
                    <h2 id="qn2-companies-title" class="mp-panel-title"><i class="ri-building-line"></i> Por empresa</h2>
                    <div class="mp-panel-sub">{{ $completed }} obra(s) concluída(s). <a href="{{ route('quality.history') }}">Ver histórico</a></div>
                </div>
                <div class="mp-legend mt-0">
                    <span><span class="mp-dot tone-teal"></span> Com usuários</span>
                    <span><span class="mp-dot tone-amber"></span> No N1</span>
                    <span><span class="mp-dot tone-violet"></span> No N2</span>
                </div>
            </div>
            <div class="mp-panel-body">
                @forelse ($byCompany as $row)
                    @php
                        $total = max(1, $row['total']);
                        $parts = [['Com usuários', 'teal', $row['withUsers']], ['No N1', 'amber', $row['atN1']], ['No N2', 'violet', $row['atN2']]];
                    @endphp
                    <div class="mp-company">
                        <div class="mp-company-head">
                            <span class="mp-company-name">{{ $row['company']?->name }}</span>
                            <span class="mp-company-meta">{{ $row['total'] }} em andamento</span>
                        </div>
                        <div class="mp-flow-bar is-thin" role="img" aria-label="Obras de {{ $row['company']?->name }} por etapa">
                            @foreach ($parts as [$label, $tone, $count])
                                @if ($count > 0)<span class="mp-flow-seg tone-{{ $tone }}" style="--pct: {{ round($count / $total * 100, 1) }}" title="{{ $label }}: {{ $count }}"></span>@endif
                            @endforeach
                        </div>
                        <div class="mp-company-parts">
                            @foreach ($parts as [$label, $tone, $count])
                                <span><span class="mp-dot tone-{{ $tone }}"></span> {{ $label }}: <strong>{{ $count }}</strong></span>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <x-closure.empty-state icon="ri-building-line" title="Nenhuma obra em andamento nas suas empresas" />
                @endforelse
            </div>
        </section>
    </div>
@endsection
