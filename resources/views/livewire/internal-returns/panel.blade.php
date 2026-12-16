{{-- PAINEL DO RI (docs/PADRAO_DASHBOARDS.md; números em App\Services\InternalReturn\InternalReturnAnalytics, os mesmos do Excel). --}}
<div class="closure-dash my-panel ops-list ops-control">
    @php($s = $r['summary'])
    @php($h = fn ($v) => $v === null ? '—' : number_format($v, 1, ',', '.') . ' h')

    <x-ops.hero class="ops-hero--control" eyebrow="Retorno interno" title="Painel do RI"
        subtitle="O RI medido como produto: quantos, com que prazo, quanto retrabalho e onde ficam parados. Período pela data de abertura (estouros, entregas e encerramentos pela data do fato).">
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-light btn-sm btn-dash" data-tour="painel.voltar" href="{{ $back['url'] }}"><i class="ri-arrow-left-line" aria-hidden="true"></i> {{ $back['label'] }}</a>
            <button type="button" class="btn btn-light btn-sm btn-dash" wire:click.prevent="exportExcel"><i class="ri-file-excel-2-line" aria-hidden="true"></i> Exportar Excel</button>
        </div>
    </x-ops.hero>

    <section class="ops-toolbar" aria-label="Filtros">
        <div class="ops-toolbar-row">
            <label class="form-label small mb-0" for="ri-p-from">De</label>
            <input id="ri-p-from" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="from" max="{{ now()->toDateString() }}">
            <label class="form-label small mb-0" for="ri-p-to">Até</label>
            <input id="ri-p-to" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="to" max="{{ now()->toDateString() }}">
            <select class="form-select form-select-sm w-auto" wire:model.live="origin" aria-label="Origem">
                <option value="">Todas as origens</option>
                @foreach ($origins as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
            <select class="form-select form-select-sm w-auto" wire:model.live="destination" aria-label="Destino">
                <option value="">Todos os destinos</option>
                @foreach ($destinations as $uuid => $label)
                    <option value="{{ $uuid }}">{{ $label }}</option>
                @endforeach
            </select>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>
    </section>

    <h2 class="mp-section-title">Agora</h2>
    <section class="ops-stats" aria-label="Situação atual" data-tour="painel.agora">
        <x-ops.stat tone="blue" icon="ri-folder-open-line" label="RIs abertos" :value="$s['open_now']" />
        <x-ops.stat tone="red" icon="ri-alarm-warning-line" label="Com prazo estourado" :value="$s['late_now']" />
        <x-ops.stat tone="amber" icon="ri-inbox-line" label="Na fila do despacho" :value="$s['queue_now']" />
        <x-ops.stat tone="teal" icon="ri-question-line" label="Retornos sem ação" :value="$s['unattended_now']" />
    </section>

    <h2 class="mp-section-title">No período</h2>
    <section class="ops-stats" aria-label="Período" data-tour="painel.periodo">
        <x-ops.stat tone="blue" icon="ri-add-circle-line" label="Abertos" :value="$s['opened']" />
        <x-ops.stat tone="green" icon="ri-send-plane-line" label="Entregues" :value="$s['delivered']" />
        <x-ops.stat tone="green" icon="ri-checkbox-circle-line" label="Encerrados" :value="$s['closed']" />
        <x-ops.stat tone="red" icon="ri-timer-flash-line" label="Estouros de prazo" :value="$s['breaches']" />
        <x-ops.stat tone="amber" icon="ri-loop-left-line" label="Retrabalho" :value="$s['rework_rate'] === null ? '—' : number_format($s['rework_rate'], 1, ',', '.') . '%'" />
        <x-ops.stat tone="muted" icon="ri-hourglass-line" label="Tempo médio até a entrega" :value="$h($s['avg_hours'])" />
        <x-ops.stat tone="muted" icon="ri-time-line" label="Aceites tácitos" :value="$s['tacit']" />
        <x-ops.stat tone="amber" icon="ri-pause-circle-line" label="Origem parada esperando RI" :value="$h($s['origin_wait_hours'])" title="Tempo em que a atividade da origem ficou pausada pelo RI (ex.: Medição)" />
    </section>

    <div class="row g-3">
        <div class="col-12 col-xl-6">
            <section class="mp-panel h-100" aria-label="Tempo por etapa" data-tour="painel.parados">
                <div class="mp-panel-head"><div><h2 class="mp-panel-title">Onde estão parados</h2><div class="mp-panel-sub">Quantos estão em cada etapa e há quanto tempo (agora)</div></div></div>
                <table class="table mp-table align-middle mb-0">
                    <colgroup><col><col style="width: 110px"><col style="width: 130px"><col style="width: 130px"></colgroup>
                    <thead><tr><th class="is-left">Etapa</th><th>RIs</th><th>Tempo médio</th><th>Mais antigo</th></tr></thead>
                    <tbody>
                        @foreach ($r['aging'] as $a)
                            <tr><td class="is-left">{{ $a['stage'] }}</td><td>{{ $a['count'] }}</td><td>{{ $a['count'] ? $h($a['avg_hours']) : '—' }}</td><td>{{ $a['count'] ? $h($a['max_hours']) : '—' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        </div>
        <div class="col-12 col-xl-6">
            <section class="mp-panel h-100" aria-label="Executores">
                <div class="mp-panel-head"><div><h2 class="mp-panel-title">Executores</h2><div class="mp-panel-sub">Entregas, estouros e devoluções no período (os que mais estouram primeiro)</div></div></div>
                @if (!$r['byExecutor'])
                    <div class="mp-panel-body"><x-closure.empty-state icon="ri-user-line" title="Sem movimento no período" text="Amplie o período ou tire os filtros." /></div>
                @else
                    <table class="table mp-table align-middle mb-0">
                        <colgroup><col><col style="width: 110px"><col style="width: 110px"><col style="width: 110px"></colgroup>
                        <thead><tr><th class="is-left">Executor</th><th>Entregas</th><th>Estouros</th><th>Devoluções</th></tr></thead>
                        <tbody>
                            @foreach ($r['byExecutor'] as $e)
                                <tr><td class="is-left">{{ $e['label'] }}</td><td>{{ $e['delivered'] }}</td><td>{{ $e['late'] }}</td><td>{{ $e['returned'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        </div>

        @foreach (['byDestination' => ['Por destino', 'Atividade que corrige'], 'byOrigin' => ['Por origem', 'Atividade que pediu']] as $key => [$title, $col])
            <div class="col-12 col-xl-6">
                <section class="mp-panel h-100" aria-label="{{ $title }}">
                    <div class="mp-panel-head"><div><h2 class="mp-panel-title">{{ $title }}</h2><div class="mp-panel-sub">RIs abertos no período</div></div></div>
                    @if (!$r[$key])
                        <div class="mp-panel-body"><x-closure.empty-state icon="ri-bar-chart-line" title="Sem RIs no período" text="Amplie o período ou tire os filtros." /></div>
                    @else
                        <table class="table mp-table align-middle mb-0">
                            <colgroup><col><col style="width: 90px"><col style="width: 100px"><col style="width: 100px"><col style="width: 90px"><col style="width: 120px"></colgroup>
                            <thead><tr><th class="is-left">{{ $col }}</th><th>Abertos</th><th>Ainda abertos</th><th>Estourados</th><th>Ciclos</th><th>Até a entrega</th></tr></thead>
                            <tbody>
                                @foreach ($r[$key] as $row)
                                    <tr><td class="is-left">{{ $row['label'] }}</td><td>{{ $row['opened'] }}</td><td>{{ $row['open_now'] }}</td><td>{{ $row['late'] }}</td><td>{{ number_format($row['cycles'], 2, ',', '.') }}</td><td>{{ $h($row['avg_hours']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>
            </div>
        @endforeach
    </div>
</div>
