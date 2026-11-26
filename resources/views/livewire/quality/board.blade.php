@php
    use App\Enum\QualityStageType;

    $isN1         = $level === 'n1';
    $bulkTab      = $isN1 && in_array($tab, ['despachar', 'com-usuarios', 'devolvidos'], true);
    $multiCompany = $companies->count() > 1;
    $firstRow     = $rows->first();
    $hasCriteria  = $this->hasCriteria();
    $total        = $rows->total();
    $pickable     = min($total, 500);
    $ageLabels    = $isN1
        ? ['despachar' => 'aguardando você', 'com-usuarios' => 'com o usuário', 'analisar' => 'aguardando você', 'devolvidos' => 'aguardando você', 'no-n2' => 'no N2']
        : ['decidir' => 'aguardando você', 'encerrar' => 'parado', 'com-n1' => 'com o N1'];
    $who          = $isN1 ? ($tab === 'despachar' ? 'n1' : ($tab === 'no-n2' ? 'n2' : 'auto')) : 'n1';
    $emptyText    = match (true) {
        $hasCriteria          => 'Nenhuma obra com esses filtros. Limpe os filtros para ver todas.',
        $tab === 'despachar'  => 'Quando a Gestão enviar obras à sua empresa, elas aparecem aqui.',
        $tab === 'analisar'   => 'Quando um usuário finalizar uma obra, ela cai aqui para a sua análise.',
        $tab === 'decidir'    => 'Quando o N1 aprovar uma obra, ela cai aqui para a sua decisão.',
        default               => 'Acompanhe as outras etapas acima.',
    };
@endphp

<div class="closure-dash my-panel ops-list" x-data="{ ...opsSelection(), allFiltered: false }">

    <x-ops.hero :eyebrow="'Qualidade · ' . strtoupper($level)" :title="$isN1 ? 'Minhas obras' : 'Decisões'" :subtitle="$companies->pluck('name')->implode(' · ')">
        @if ($isN1 && $tab === 'despachar')
            <form method="post" action="{{ route('quality.n1.export-dispatch') }}">@csrf
                <button class="btn btn-light btn-sm btn-dash"><i class="ri-file-excel-2-line"></i> Exportar fila</button>
            </form>
        @endif
        @if ($firstRow && in_array($tab, ['analisar', 'decidir'], true))
            <a href="{{ route('quality.process', $firstRow) }}" class="btn btn-light btn-sm btn-dash"><i class="ri-play-circle-line"></i> {{ $tab === 'analisar' ? 'Analisar' : 'Decidir' }} a mais antiga</a>
        @endif
        @if ($isN1)
            <a href="{{ route('quality.n1.users') }}" class="btn btn-outline-light btn-sm btn-dash"><i class="ri-team-line"></i> Meus usuários</a>
        @endif
    </x-ops.hero>

    @include('quality._feedback')
    @livewire('quality.stage-strip', ['level' => $level, 'tab' => $tab], key('stage-strip-' . $level . '-' . $tab))

    <div class="wk-help mb-3"><strong>{{ $current['step'] }}. {{ $current['label'] }}</strong> — {{ $current['help'] }}</div>

    {{-- Ferramentas --}}
    <section class="ops-toolbar" aria-label="Busca e filtros">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.debounce.500ms="search" placeholder="Buscar por Nota, OV ou material" label="Buscar obras" />
            <label class="visually-hidden" for="qb-order">Ordenar</label>
            <select id="qb-order" class="form-select form-select-sm w-auto" wire:model="ordem">
                @foreach (\App\Http\Livewire\Quality\Board::ORDERS as $value => $text)
                    <option value="{{ $value }}">{{ $text }}</option>
                @endforeach
            </select>
            <span class="ops-toolbar-label">Status da Nota</span>
            <label class="visually-hidden" for="qb-from">De</label>
            <input id="qb-from" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="dtFrom" title="Data do status da Nota a partir de">
            <span class="ops-sub">até</span>
            <label class="visually-hidden" for="qb-to">Até</label>
            <input id="qb-to" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="dtTo" title="Data do status da Nota até">
            <span class="ops-toolbar-spacer"></span>
            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
            @endif
        </div>
        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>
        @if ($this->hasListFilters())
            <div class="ops-toolbar-row"><x-ops.chips :chips="$this->listFilterChips()" /></div>
        @endif
        <div class="ops-toolbar-row">
            @include('quality._bulk-search', ['bulkScope' => $bulkScope, 'bulkNotes' => $bulkNotes, 'bulkReport' => $bulkReport])
        </div>
    </section>

    {{-- Lista --}}
    <form method="post" action="{{ $tab === 'com-usuarios' ? route('quality.n1.reassign') : route('quality.n1.dispatch') }}">
        @csrf
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="hidden" name="filter_query" value="{{ $filterQuery }}">
        <input type="hidden" name="all_filtered" :value="allFiltered ? 1 : 0">

        <section class="mp-panel" aria-labelledby="qb-list-title">
            <div class="mp-panel-head">
                <div>
                    <h2 id="qb-list-title" class="mp-panel-title">{{ $current['label'] }}</h2>
                    <div class="mp-panel-sub">Ordenadas {{ ['antigas' => 'das mais paradas', 'recentes' => 'das mais recentes', 'nota' => 'por Nota'][$ordem] }}@if ($bulkTab) · marque as obras para agir em lote @endif</div>
                </div>
                <span class="mp-pill">{{ number_format($total, 0, ',', '.') }} {{ $total === 1 ? 'obra' : 'obras' }}</span>
                <span class="small text-muted" wire:loading.delay>Atualizando…</span>
            </div>

            @if ($bulkTab && $rows->count())
                <div class="mp-panel-body py-2 d-flex flex-wrap align-items-center gap-3">
                    <label class="small text-muted mb-0 d-flex align-items-center gap-2">
                        <input type="checkbox" class="form-check-input mt-0" :checked="pageChecked()" @change="togglePage($event.target.checked); allFiltered = false"> Marcar todas desta página
                    </label>
                    @if ($total > $rows->count())
                        <span class="small" x-show="pageChecked() && !allFiltered" x-cloak>
                            <a href="#" class="fw-bold" @click.prevent="allFiltered = true">Selecionar as {{ $pickable }} obras do filtro</a>
                        </span>
                        <span class="small fw-bold" x-show="allFiltered" x-cloak>
                            Todas as {{ $pickable }} obras do filtro estão selecionadas. <a href="#" @click.prevent="allFiltered = false">Desfazer</a>
                        </span>
                    @endif
                </div>
            @endif

            <div wire:loading.delay.class="is-loading-soft">
                <div class="ops-table-wrap"><table class="ops-table wk-table">
                    @include('quality._obra-table-head', ['selectable' => $bulkTab, 'showCompany' => $multiCompany])
                    <tbody>
                    @forelse ($rows as $process)
                        @include('quality._obra', ['process' => $process, 'selectable' => $bulkTab, 'showCompany' => $multiCompany, 'showReason' => in_array($tab, ['devolvidos', 'com-n1'], true), 'who' => $who, 'primary' => $current['action'], 'ageLabel' => $ageLabels[$tab] ?? 'nesta etapa'])
                    @empty
                        <tr><td colspan="{{ ($bulkTab ? 1 : 0) + ($multiCompany ? 1 : 0) + 6 }}">
                            <x-closure.empty-state icon="ri-inbox-2-line" title="Nada nesta etapa" :text="$emptyText" />
                            @if ($hasCriteria)
                                <div class="text-center mb-3"><button type="button" class="btn btn-sm btn-outline-secondary" wire:click="clearAllCriteria">Limpar filtros</button></div>
                            @endif
                        </td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </div>
            <x-ops.pager :paginator="$rows" />
        </section>

        {{-- Ação em lote (aparece ao marcar) --}}
        @if ($bulkTab)
            <div wire:ignore id="wk-bulkbar">
                <x-ops.selection-bar clear="$root.querySelectorAll('input[data-ops-row]').forEach((b) => b.checked = false); allFiltered = false; recount()">
                    <span class="small" x-show="allFiltered" x-cloak>todas as {{ $pickable }} do filtro</span>
                    @if ($tab === 'devolvidos')
                        <button class="btn btn-sm btn-success btn-dash" onclick="return confirm('Reencaminhar as obras marcadas ao mesmo usuário de antes?')"><i class="ri-send-plane-line"></i> Reencaminhar ao mesmo usuário</button>
                    @else
                        <select name="designer_id" class="form-select form-select-sm w-auto" required>
                            <option value="">{{ $tab === 'com-usuarios' ? 'Reatribuir para…' : 'Despachar para…' }}</option>
                            @foreach ($companies as $company)
                                @foreach (($tab === 'despachar' ? ['PROJECT'] : ($this->filters['phase'] ?? ['PROJECT', 'BUDGET'])) as $phaseKey)
                                    @php $options = $context['designersByPhase'][$company->id][$phaseKey] ?? collect(); @endphp
                                    @continue($options->isEmpty())
                                    <optgroup label="{{ QualityStageType::from($phaseKey)->label() }}{{ $multiCompany ? ' · ' . $company->name : '' }}">
                                        @foreach ($options as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
                                    </optgroup>
                                @endforeach
                            @endforeach
                        </select>
                        <input name="{{ $tab === 'com-usuarios' ? 'reason' : 'observation' }}" class="form-control form-control-sm w-auto" maxlength="500" placeholder="{{ $tab === 'com-usuarios' ? 'Motivo (opcional)' : 'Orientação ao usuário (opcional)' }}">
                        <button class="btn btn-sm {{ $tab === 'com-usuarios' ? 'btn-warning' : 'btn-success' }} btn-dash" onclick="return confirm('{{ $tab === 'com-usuarios' ? 'Trocar o usuário das atividades marcadas?' : 'Despachar as obras marcadas ao usuário escolhido?' }}')">
                            <i class="ri-{{ $tab === 'com-usuarios' ? 'exchange-line' : 'send-plane-line' }}"></i> {{ $tab === 'com-usuarios' ? 'Reatribuir' : 'Despachar' }}
                        </button>
                    @endif
                </x-ops.selection-bar>
            </div>
        @endif
    </form>
</div>
