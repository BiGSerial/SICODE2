<div>
    {{-- Transferência de Ordens: central única (KPIs, abas, seleção em massa). --}}
    @livewire('closure.transfers.center', ['context' => 'dispatch'], key('closure-transfers-center'))

    {{-- Gestão de obras: o que pede decisão do despacho. --}}
    <div class="closure-dash my-panel ops-list">
        <h2 class="mp-section-title">Pedidos de prioridade e obras críticas</h2>

        @if ($feedbackMessage)
            <div class="alert alert-{{ $feedbackType }} mb-3" role="alert" id="closure-dash-feedback">{{ $feedbackMessage }}</div>
        @endif

        @include('livewire.closure.dispatch._priority-requests')

        <section class="mp-panel mb-4" id="closure-critical-works" aria-label="Obras críticas">
            <div class="mp-panel-head">
                <div>
                    <h3 class="mp-panel-title">Obras críticas</h3>
                    <div class="mp-panel-sub">Ordens P paradas ou pendência sem resposta há mais de {{ $staleDays }} dias.</div>
                </div>
                <div class="ops-panel-actions">
                    <label class="small mb-0" for="staleDays">Dias</label>
                    <input id="staleDays" type="number" min="1" max="365" class="form-control form-control-sm w-auto" wire:model.lazy="staleDays">
                </div>
            </div>
            <div class="ops-table-wrap">
                <table class="table ops-table">
                    <colgroup><col style="width: 140px"><col style="width: 120px"><col style="width: 80px"><col style="width: 110px"><col style="width: 120px"><col style="width: 260px"></colgroup>
                    <thead><tr><th class="is-left">Obra</th><th>Ordens abertas</th><th>P</th><th>P paradas</th><th>Mais antiga</th><th><span class="visually-hidden">Ações</span></th></tr></thead>
                    <tbody>
                        @forelse ($critical as $work)
                            <tr wire:key="critical-{{ $work['note_id'] }}">
                                <td class="is-left fw-semibold">{{ $work['note'] }}</td>
                                <td>{{ $work['open_orders'] }}</td>
                                <td>{{ $work['passive_orders'] }}</td>
                                <td>{{ $work['stale_passive'] }}</td>
                                <td>{{ $work['oldest_days'] !== null ? $work['oldest_days'] . ' d' : '—' }}</td>
                                <td>
                                    <div class="ops-buttons">
                                        <a class="btn btn-outline-secondary btn-sm ops-action" href="{{ route('closure.work.show', ['note' => $work['note_id'], 'ctx' => 'dispatch']) }}"><i class="ri-external-link-line" aria-hidden="true"></i> Abrir obra</a>
                                        <button type="button" class="btn btn-primary btn-sm ops-action" wire:click="$dispatch('closureTransferFocusNote', ['{{ $work['note'] }}'])"><i class="ri-exchange-line" aria-hidden="true"></i> Transferir Ordens</button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-4"><x-closure.empty-state icon="ri-checkbox-circle-line" title="Nenhuma obra crítica" text="Nenhuma obra com Ordem P parada ou pendência sem resposta no prazo." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    @include('livewire.closure.dispatch._decide-script')
</div>
