@extends('layouts.padrao')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item">Qualidade</li>
        <li class="breadcrumb-item active" aria-current="page">Visão geral</li>
    </ol>
@endsection

@section('menu')
    @include('quality._menu')
@endsection

@section('content')
    @include('quality._styles')
    @php
        use App\Services\Quality\QualityDashboardAnalytics as Analytics;

        $s        = $snapshot['summary'];
        $flow     = $snapshot['flow'];
        $hasData  = $snapshot['flow_total'] > 0;
        $filtered = collect($filters)->filter()->isNotEmpty();
        $period   = match (true) {
            !empty($filters['from']) && !empty($filters['to']) => 'despachadas de ' . \Carbon\Carbon::parse($filters['from'])->format('d/m/Y') . ' a ' . \Carbon\Carbon::parse($filters['to'])->format('d/m/Y'),
            !empty($filters['from'])                         => 'despachadas a partir de ' . \Carbon\Carbon::parse($filters['from'])->format('d/m/Y'),
            !empty($filters['to'])                           => 'despachadas até ' . \Carbon\Carbon::parse($filters['to'])->format('d/m/Y'),
            default                                          => 'todas as obras, sem recorte de data',
        };
    @endphp

    <div class="closure-dash my-panel ops-list">

        {{-- Hero --}}
        <header class="mp-hero">
            <div class="mp-hero-text">
                <div class="mp-eyebrow">Qualidade · {{ $roleLabel }}</div>
                <h1 class="mp-hero-title">Visão geral</h1>
                <p class="mp-hero-sub">Onde está cada obra dos dois ciclos, quem está com ela e há quanto tempo, sem perder o histórico de nenhuma rodada.</p>
            </div>
            <div class="mp-hero-actions">
                @if ($s['pool'] !== null)
                    <a href="{{ route('quality.pool') }}" class="btn btn-light btn-sm btn-dash"><i class="ri-stack-line"></i> Pool</a>
                @endif
                <a href="{{ route('quality.history') }}" class="btn btn-outline-light btn-sm btn-dash"><i class="ri-history-line"></i> Histórico</a>
            </div>
        </header>

        @include('quality._feedback')

        {{-- Filtros (na URL) --}}
        <form method="get" class="mp-filters filter-bar" aria-label="Filtros da visão geral">
            <div class="row g-3 align-items-end">
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small mb-1" for="qd-from">Despachado de</label>
                    <input id="qd-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small mb-1" for="qd-to">Despachado até</label>
                    <input id="qd-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control form-control-sm">
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label small mb-1" for="qd-company">Empresa</label>
                    <select id="qd-company" name="company_id" class="form-select form-select-sm">
                        <option value="">Todas as empresas</option>
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}" @selected(($filters['company_id'] ?? '') == $company->id)>{{ $company->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label small mb-1" for="qd-phase">Ciclo</label>
                    <select id="qd-phase" name="phase" class="form-select form-select-sm">
                        <option value="">Os dois ciclos</option>
                        @foreach ($phases as $phase)
                            <option value="{{ $phase->value }}" @selected(($filters['phase'] ?? '') === $phase->value)>{{ $phase->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6 col-xl-2 d-flex gap-2">
                    <button class="btn btn-sm btn-primary btn-dash flex-grow-1"><i class="ri-filter-3-line"></i> Filtrar</button>
                    @if ($filtered)
                        <a href="{{ route('quality.dashboard') }}" class="btn btn-sm btn-outline-secondary btn-dash" title="Limpar filtros"><i class="ri-close-line"></i></a>
                    @endif
                </div>
            </div>
            <div class="mp-period-note">Exibindo: <strong>{{ $period }}</strong>. As etapas mostram a situação de agora.</div>
        </form>

        @if ($s['pending_close'] > 0)
            <a href="{{ route('quality.queue', ['fila' => 'aguardando-n2']) }}" class="mp-alert tone-amber mb-3">
                <i class="ri-error-warning-line"></i>
                <span><strong>{{ $s['pending_close'] }} obra(s) com encerramento pendente.</strong> A aprovação final do N2 foi registrada, mas o encerramento não foi concluído.</span>
            </a>
        @endif

        @unless ($hasData)
            <section class="mp-panel mb-3">
                <x-closure.empty-state icon="ri-inbox-line" title="Nenhuma obra nos filtros atuais" text="Amplie o período ou troque a empresa e o ciclo." />
            </section>
        @endunless

        {{-- Fluxo: proporção (barra) + leitura por etapa (cartões de mesma largura) --}}
        <h2 class="mp-section-title">Fluxo das obras agora</h2>
        <section class="mp-panel mb-3" aria-labelledby="qd-flow-title">
            <div class="mp-panel-head">
                <div>
                    <h3 id="qd-flow-title" class="mp-panel-title">Em que etapa estão as obras</h3>
                    <div class="mp-panel-sub">A barra mostra a proporção de cada etapa; clique numa etapa para ver as obras.</div>
                </div>
                <span class="mp-pill">{{ $snapshot['flow_total'] }} {{ $snapshot['flow_total'] === 1 ? 'obra' : 'obras' }}</span>
            </div>
            <div class="mp-panel-body">
                <div class="mp-flow-bar" role="img" aria-label="Proporção de obras por etapa">
                    @foreach ($flow as $stage)
                        @if ($stage['count'] > 0)
                            <a href="{{ $stage['url'] }}" class="mp-flow-seg tone-{{ $stage['tone'] }}" style="--pct: {{ $stage['pct'] }}" title="{{ $stage['label'] }}: {{ $stage['count'] }} ({{ number_format($stage['pct'], 0) }}%)"></a>
                        @endif
                    @endforeach
                </div>
                <div class="mp-flow-steps">
                    @foreach ($flow as $stage)
                        <a href="{{ $stage['url'] }}" class="mp-flow-step tone-{{ $stage['tone'] }}">
                            <span class="mp-flow-step-head"><span class="mp-dot"></span>{{ $stage['label'] }}</span>
                            <span class="mp-flow-step-value">{{ $stage['count'] }}</span>
                            <span class="mp-flow-step-note">{{ number_format($stage['pct'], 0) }}% · {{ $stage['detail'] }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Painel executivo --}}
        <h2 class="mp-section-title">Painel executivo</h2>
        <div class="row g-3 mb-3">
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="blue" icon="ri-stack-line" label="Pool elegível" :value="$s['pool'] ?? '—'"
                    :note="$s['pool'] !== null ? 'Notas prontas para despachar ao N1' : 'Visível só para quem despacha'" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="red" icon="ri-alarm-warning-line" label="Paradas há {{ Analytics::STALLED_ALERT_DAYS }}+ dias" :value="$s['stalled']"
                    :note="'de ' . $s['active'] . ' obras em andamento · precisam de atenção'" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="amber" icon="ri-arrow-go-back-line" label="Com devoluções" :value="$s['rejected']"
                    note="Obras que já tiveram ao menos uma rejeição" />
            </div>
            <div class="col-12 col-md-6 col-xl-3">
                <x-home.hero-card class="h-100" tone="green" icon="ri-timer-flash-line" label="Tempo médio" :value="Analytics::duration($s['average_hours'])"
                    :note="'Do despacho à conclusão · ' . $s['completed'] . ' ' . ($s['completed'] === 1 ? 'obra concluída' : 'obras concluídas')" />
            </div>
        </div>

        {{-- Atenção --}}
        <h2 class="mp-section-title">Onde está travado</h2>
        <section class="mp-panel mb-3" aria-labelledby="qd-stalled-title">
            <div class="mp-panel-head">
                <div>
                    <h3 id="qd-stalled-title" class="mp-panel-title"><i class="ri-alarm-warning-line text-danger"></i> Paradas há mais tempo</h3>
                    <div class="mp-panel-sub">Obras ativas há {{ Analytics::STALLED_LIST_DAYS }}+ dias na mesma etapa, da mais antiga para a mais recente.</div>
                </div>
                <a href="{{ route('quality.queue', ['fila' => 'em-andamento']) }}" class="btn btn-sm btn-outline-primary btn-dash">Ver todas em andamento <i class="ri-arrow-right-line"></i></a>
            </div>
            @include('quality._processes-table', ['processes' => $snapshot['stalled'], 'ageLabel' => 'parada'])
        </section>

        <section class="mp-panel mb-3" aria-labelledby="qd-company-title">
            <div class="mp-panel-head">
                <div>
                    <h3 id="qd-company-title" class="mp-panel-title"><i class="ri-building-line"></i> Por empresa</h3>
                    <div class="mp-panel-sub">Obras em andamento de cada empresa e em que etapa estão.</div>
                </div>
                <div class="mp-legend mt-0">
                    <span><span class="mp-dot tone-teal"></span> Com usuários</span>
                    <span><span class="mp-dot tone-amber"></span> No N1</span>
                    <span><span class="mp-dot tone-violet"></span> No N2</span>
                </div>
            </div>
            <div class="mp-panel-body">
                @forelse ($snapshot['by_company'] as $row)
                    <div class="mp-company">
                        <div class="mp-company-head">
                            <span class="mp-company-name">{{ $row['company'] }}</span>
                            <span class="mp-company-meta">
                                {{ $row['total'] }} em andamento
                                @if ($row['late'])
                                    · <strong class="text-danger">{{ $row['late'] }} parada(s) há {{ Analytics::STALLED_ALERT_DAYS }}+ dias</strong>
                                @endif
                            </span>
                        </div>
                        <div class="mp-flow-bar is-thin" role="img" aria-label="Obras de {{ $row['company'] }} por etapa">
                            @foreach ($row['parts'] as $part)
                                @if ($part['count'] > 0)
                                    <span class="mp-flow-seg tone-{{ $part['tone'] }}" style="--pct: {{ $part['pct'] }}" title="{{ $part['label'] }}: {{ $part['count'] }}"></span>
                                @endif
                            @endforeach
                        </div>
                        <div class="mp-company-parts">
                            @foreach ($row['parts'] as $part)
                                <span><span class="mp-dot tone-{{ $part['tone'] }}"></span> {{ $part['label'] }}: <strong>{{ $part['count'] }}</strong></span>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <x-closure.empty-state icon="ri-building-line" title="Nenhuma obra em andamento" />
                @endforelse
            </div>
        </section>

        {{-- Movimento --}}
        <h2 class="mp-section-title">Movimento</h2>
        <section class="mp-panel mb-4" aria-labelledby="qd-recent-title">
            <div class="mp-panel-head">
                <div>
                    <h3 id="qd-recent-title" class="mp-panel-title">Movimentações recentes</h3>
                    <div class="mp-panel-sub">Últimas obras que andaram no fluxo.</div>
                </div>
                <a href="{{ route('quality.history') }}" class="btn btn-sm btn-outline-primary btn-dash">Histórico completo <i class="ri-arrow-right-line"></i></a>
            </div>
            @include('quality._processes-table', ['processes' => $snapshot['recent']])
        </section>
    </div>
@endsection
