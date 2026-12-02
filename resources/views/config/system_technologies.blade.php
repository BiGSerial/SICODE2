@extends('layouts.padrao')

@section('breadcrumb')
    <nav aria-label="breadcrumb" class="py-0 my-0">
        <ol class="breadcrumb bg-light px-3 pt-3 rounded-3">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                <li class="breadcrumb-item"><a href="{{ route('config.main') }}">Configurações</a></li>
                <li class="breadcrumb-item active" aria-current="page">Tecnologias e versões</li>
            </ol>
        </ol>
    </nav>
@endsection

@section('menu')
    @include('config.system-menu')
@endsection

@section('content')
    {{-- Tecnologias e versões do servidor (só superadm). Dados: App\Support\System\TechStack::report(); as bibliotecas
         carregadas no navegador são lidas por resources/js/layout/tech-stack.js. Nenhuma credencial é exibida. --}}
    <div class="container-fluid mt-4">
        <div class="closure-dash my-panel ops-list ops-control">
            <x-ops.hero class="ops-hero--control" eyebrow="Administração · Sistema" title="Tecnologias e versões"
                subtitle="O que está rodando neste servidor, com a versão lida de cada componente. Visível só para superadministradores." />

            <section class="ops-stats" aria-label="Resumo">
                <x-ops.stat tone="teal" icon="ri-code-s-slash-line" label="PHP" :value="PHP_VERSION" />
                <x-ops.stat tone="blue" icon="ri-stack-line" label="Laravel" :value="\Illuminate\Foundation\Application::VERSION" />
                <x-ops.stat tone="amber" icon="ri-flashlight-line" label="Livewire" :value="\App\Support\System\TechStack::package('livewire/livewire') ?? '—'" />
                <x-ops.stat tone="green" icon="ri-database-2-line" label="Banco" :value="collect($report['databases'])->firstWhere('default', true)['server'] ?? '—'" />
            </section>

            <div class="row g-3">
                @foreach ([['application', 'Aplicação', 'ri-apps-2-line'], ['runtime', 'Servidor e PHP', 'ri-server-line'], ['services', 'Serviços configurados', 'ri-settings-4-line']] as [$key, $title, $icon])
                    <div class="col-12 col-xl-4">
                        <section class="mp-panel h-100" aria-label="{{ $title }}">
                            <div class="mp-panel-head">
                                <h2 class="mp-panel-title"><i class="{{ $icon }}" aria-hidden="true"></i> {{ $title }}</h2>
                            </div>
                            <div class="ops-table-wrap">
                                <table class="table mp-table align-middle mb-0">
                                    <colgroup><col style="width: 45%"><col></colgroup>
                                    <tbody>
                                        @foreach ($report[$key] as $row)
                                            <tr>
                                                <th scope="row" class="is-left fw-normal">{{ $row['label'] }}</th>
                                                <td class="is-left">
                                                    @if (!empty($row['tone']))
                                                        <x-ops.badge sm :tone="$row['tone']" :label="$row['value']" :hint="$row['hint'] ?? null" />
                                                    @else
                                                        {{ $row['value'] }}
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </div>
                @endforeach

                <div class="col-12 col-xl-4">
                    <section class="mp-panel h-100" aria-label="Framework e bibliotecas principais">
                        <div class="mp-panel-head">
                            <h2 class="mp-panel-title"><i class="ri-stack-line" aria-hidden="true"></i> Framework e bibliotecas</h2>
                        </div>
                        <div class="ops-table-wrap">
                            <table class="table mp-table align-middle mb-0">
                                <colgroup><col><col style="width: 120px"></colgroup>
                                <tbody>
                                    @foreach ($report['main'] as $row)
                                        <tr>
                                            <th scope="row" class="is-left fw-normal">{{ $row['name'] }}<div class="ops-sub">{{ $row['package'] }}</div></th>
                                            <td>{{ $row['version'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <div class="col-12 col-xl-4">
                    <section class="mp-panel h-100" aria-label="Banco de dados">
                        <div class="mp-panel-head">
                            <h2 class="mp-panel-title"><i class="ri-database-2-line" aria-hidden="true"></i> Banco de dados</h2>
                        </div>
                        <div class="ops-table-wrap">
                            <table class="table mp-table align-middle mb-0">
                                <colgroup><col style="width: 30%"><col style="width: 22%"><col></colgroup>
                                <thead><tr><th class="is-left">Conexão</th><th>Driver</th><th class="is-left">Servidor</th></tr></thead>
                                <tbody>
                                    @foreach ($report['databases'] as $row)
                                        <tr>
                                            <td class="is-left">{{ $row['connection'] }} @if ($row['default'])<x-ops.badge sm tone="blue" label="principal" />@endif</td>
                                            <td>{{ $row['driver'] }}</td>
                                            <td class="is-left">{{ $row['server'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <div class="col-12 col-xl-4">
                    <section class="mp-panel h-100" aria-label="Front-end">
                        <div class="mp-panel-head">
                            <div>
                                <h2 class="mp-panel-title"><i class="ri-window-line" aria-hidden="true"></i> Front-end</h2>
                                <div class="mp-panel-sub">Empacotado pelo Vite (package-lock.json) e carregado nesta página.</div>
                            </div>
                        </div>
                        <div class="ops-table-wrap">
                            <table class="table mp-table align-middle mb-0">
                                <colgroup><col><col style="width: 120px"></colgroup>
                                <tbody>
                                    @foreach ($report['frontend'] as $row)
                                        <tr><th scope="row" class="is-left fw-normal">{{ $row['name'] }}</th><td>{{ $row['version'] }}</td></tr>
                                    @endforeach
                                    @foreach (['alpine' => 'Alpine.js (no navegador)', 'bootstrap' => 'Bootstrap (no navegador)', 'chartjs' => 'Chart.js (no navegador)'] as $js => $label)
                                        <tr data-tech-row="{{ $js }}" hidden>
                                            <th scope="row" class="is-left fw-normal">{{ $label }}</th>
                                            <td data-tech-js="{{ $js }}"></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </div>

            <div class="row g-3 mt-0">
                <div class="col-12 col-xl-4">
                    <section class="mp-panel h-100" aria-label="Extensões do PHP">
                        <div class="mp-panel-head">
                            <h2 class="mp-panel-title"><i class="ri-puzzle-line" aria-hidden="true"></i> Extensões do PHP <span class="mp-pill">{{ count($report['extensions']) }}</span></h2>
                        </div>
                        <div class="ops-table-wrap tech-scroll">
                            <table class="table mp-table align-middle mb-0">
                                <colgroup><col><col style="width: 120px"></colgroup>
                                <tbody>
                                    @foreach ($report['extensions'] as $row)
                                        <tr><td class="is-left">{{ $row['name'] }}</td><td>{{ $row['version'] }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <div class="col-12 col-xl-8">
                    <section class="mp-panel h-100" aria-label="Pacotes PHP instalados">
                        <div class="mp-panel-head">
                            <div>
                                <h2 class="mp-panel-title"><i class="ri-archive-stack-line" aria-hidden="true"></i> Pacotes PHP instalados (Composer) <span class="mp-pill">{{ count($report['packages']) }}</span></h2>
                                <div class="mp-panel-sub">Em produção (composer install --no-dev) não aparecem os pacotes de desenvolvimento.</div>
                            </div>
                        </div>
                        <div class="ops-table-wrap tech-scroll">
                            <table class="table mp-table align-middle mb-0">
                                <colgroup><col><col style="width: 160px"><col style="width: 140px"></colgroup>
                                <thead><tr><th class="is-left">Pacote</th><th>Versão</th><th>Uso</th></tr></thead>
                                <tbody>
                                    @foreach ($report['packages'] as $row)
                                        <tr>
                                            <td class="is-left">{{ $row['package'] }}</td>
                                            <td>{{ $row['version'] }}</td>
                                            <td>@if ($row['dev'])<x-ops.badge sm tone="muted" label="desenvolvimento" />@else<span class="ops-empty">produção</span>@endif</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </div>
@endsection
