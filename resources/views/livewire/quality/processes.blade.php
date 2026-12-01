@php
    $isQueue     = $mode === 'queue';
    $hasCriteria = $this->hasCriteria();
    $total       = $processes->total();
@endphp

<div class="closure-dash my-panel ops-list">

    <x-ops.hero eyebrow="Qualidade" :title="$isQueue ? $definition['label'] : 'Histórico de processos'"
        :subtitle="$isQueue ? $definition['hint'] : 'Todos os processos do seu escopo. Abra um processo para ver cada rodada, rejeição, arquivo e evento.'">
        @if ($isQueue)
            <a href="{{ route('quality.history') }}" class="btn btn-outline-light btn-sm btn-dash"><i class="ri-history-line"></i> Histórico</a>
        @endif
    </x-ops.hero>

    @include('quality._feedback')

    {{-- Ferramentas --}}
    <section class="ops-toolbar" aria-label="Busca e filtros">
        @if ($isQueue)
            <div class="ops-toolbar-row">
                <span class="ops-toolbar-label">Fila</span>
                <nav class="ops-segmented flex-wrap" aria-label="Filas">
                    @foreach ($definitions as $queueKey => $queueDef)
                        <a href="{{ route('quality.queue', ['fila' => $queueKey]) }}" class="ops-segmented-item text-decoration-none {{ $queueKey === $fila ? 'is-active' : '' }}" @if ($queueKey === $fila) aria-current="page" @endif>
                            {{ $queueDef['label'] }} <span class="ops-segmented-count">{{ $counts[$queueKey] ?? 0 }}</span>
                        </a>
                    @endforeach
                </nav>
            </div>
        @endif
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar por Nota, OV ou material" label="Buscar obras" />
            @unless ($isQueue)
                <div class="ops-segmented" role="group" aria-label="Situação">
                    <button type="button" class="ops-segmented-item {{ $status === '' ? 'is-active' : '' }}" wire:click="setStatus('')">Todas</button>
                    @foreach (\App\Enum\QualityProcessStatus::cases() as $case)
                        <button type="button" class="ops-segmented-item {{ $status === $case->value ? 'is-active' : '' }}" wire:click="setStatus('{{ $case->value }}')">{{ $case->label() }}</button>
                    @endforeach
                </div>
            @endunless
            <span class="ops-toolbar-label">Status da Nota</span>
            <label class="visually-hidden" for="qp-from">De</label>
            <input id="qp-from" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="dtFrom" title="Data do status da Nota a partir de">
            <span class="ops-sub">até</span>
            <label class="visually-hidden" for="qp-to">Até</label>
            <input id="qp-to" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="dtTo" title="Data do status da Nota até">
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
    </section>

    {{-- Lista --}}
    <section class="mp-panel" aria-labelledby="qp-list-title">
        <div class="mp-panel-head">
            <div>
                <h2 id="qp-list-title" class="mp-panel-title">{{ $isQueue ? $definition['label'] : 'Processos' }}</h2>
                <div class="mp-panel-sub">Das movimentações mais recentes para as mais antigas.</div>
            </div>
            <span class="mp-pill">{{ number_format($total, 0, ',', '.') }} {{ $total === 1 ? 'obra' : 'obras' }}</span>
            <span class="small text-muted" wire:loading.delay>Atualizando…</span>
        </div>
        <div wire:loading.delay.class="is-loading-soft">
            <div class="ops-table-wrap"><table class="ops-table wk-table">
                @include('quality._obra-table-head', ['showCompany' => $multiCompany])
                <tbody>
                @forelse ($processes as $process)
                    @include('quality._obra', ['process' => $process, 'showCompany' => $multiCompany, 'ageLabel' => 'nesta etapa', 'action' => 'Abrir'])
                @empty
                    <tr><td colspan="{{ $multiCompany ? 7 : 6 }}">
                        <x-closure.empty-state icon="ri-inbox-2-line" title="Nenhuma obra encontrada" :text="$hasCriteria ? 'Nenhuma obra com esses filtros. Limpe os filtros para ver todas.' : 'Quando houver obras nesta lista, elas aparecem aqui.'" />
                        @if ($hasCriteria)
                            <div class="text-center mb-3"><button type="button" class="btn btn-sm btn-outline-secondary" wire:click="clearAllCriteria">Limpar filtros</button></div>
                        @endif
                    </td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>
        <x-ops.pager :paginator="$processes" />
    </section>
</div>
