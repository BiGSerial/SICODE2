@php
    use App\Support\Ops\Deadline;

    $hasCriteria = $this->hasCriteria();
    $total       = $pool->total();
    $pickable    = min($total, $pickLimit);
@endphp

<div class="closure-dash my-panel ops-list" x-data="{ ...opsSelection(), allFiltered: false }">

    <x-ops.hero eyebrow="Qualidade · Gestão" title="Pool de Notas"
        subtitle="Notas elegíveis pelos critérios configurados. Nada é gravado até você despachar ao N1 de uma empresa; a atividade do usuário só é criada quando o N1 despacha.">
        <a href="{{ route('quality.settings') }}" class="btn btn-outline-light btn-sm btn-dash"><i class="ri-settings-3-line"></i> Critérios</a>
    </x-ops.hero>

    @include('quality._feedback')

    @if ($missingActivities)
        <div class="mp-alert tone-amber mb-3">
            <i class="ri-error-warning-line"></i>
            <span>Falta definir a atividade de: <strong>{{ implode(', ', $missingActivities) }}</strong>. Sem isso não é possível despachar. <a href="{{ route('quality.settings') }}">Configurar agora</a>.</span>
        </div>
    @endif

    {{-- Ferramentas --}}
    <section class="ops-toolbar" aria-label="Busca e filtros">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar por Nota ou OV" label="Buscar no Pool" />
            <span class="ops-toolbar-label">Status da Nota</span>
            <label class="visually-hidden" for="qpool-from">De</label>
            <input id="qpool-from" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="dtFrom" title="Data do status da Nota a partir de">
            <span class="ops-sub">até</span>
            <label class="visually-hidden" for="qpool-to">Até</label>
            <input id="qpool-to" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="dtTo" title="Data do status da Nota até">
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
            @include('quality._bulk-search', ['bulkScope' => 'pool', 'bulkNotes' => $bulkNotes, 'bulkReport' => $bulkReport])
            <span class="ops-toolbar-spacer"></span>
            <details class="small">
                <summary class="fw-bold text-primary"><i class="ri-question-line"></i> Por que uma Nota aparece aqui ({{ count($fixedRules) }} regras fixas · {{ $rules->count() }} critério(s) configurado(s))</summary>
                <div class="mt-2">
                    <div class="ops-toolbar-label mb-1">Regras fixas</div>
                    <ul class="mb-2">@foreach ($fixedRules as $rule)<li>{{ $rule }}</li>@endforeach</ul>
                    <div class="ops-toolbar-label mb-1">Critérios configurados</div>
                    @include('quality._rules-list', ['rules' => $rules, 'deletable' => false])
                </div>
            </details>
        </div>
    </section>

    {{-- Lista --}}
    <form method="post" action="{{ route('quality.dispatch') }}">
        @csrf
        <input type="hidden" name="filter_query" value="{{ $filterQuery }}">
        <input type="hidden" name="all_filtered" :value="allFiltered ? 1 : 0">

        <section class="mp-panel" aria-labelledby="qpool-title">
            <div class="mp-panel-head">
                <div>
                    <h2 id="qpool-title" class="mp-panel-title">Notas elegíveis</h2>
                    <div class="mp-panel-sub">Marque as Notas e despache ao N1 de uma empresa.</div>
                </div>
                <span class="mp-pill">{{ number_format($total, 0, ',', '.') }} {{ $total === 1 ? 'Nota' : 'Notas' }}</span>
                <span class="small text-muted" wire:loading.delay>Atualizando…</span>
            </div>

            @if ($pool->count())
                <div class="mp-panel-body py-2 d-flex flex-wrap align-items-center gap-3">
                    <label class="small text-muted mb-0 d-flex align-items-center gap-2">
                        <input type="checkbox" class="form-check-input mt-0" :checked="pageChecked()" @change="togglePage($event.target.checked); allFiltered = false"> Marcar todas desta página
                    </label>
                    @if ($total > $pool->count())
                        <span class="small" x-show="pageChecked() && !allFiltered" x-cloak><a href="#" class="fw-bold" @click.prevent="allFiltered = true">Selecionar as {{ number_format($pickable, 0, ',', '.') }} Notas do filtro</a></span>
                        <span class="small fw-bold" x-show="allFiltered" x-cloak>Todas as {{ number_format($pickable, 0, ',', '.') }} Notas do filtro estão selecionadas. <a href="#" @click.prevent="allFiltered = false">Desfazer</a></span>
                    @endif
                </div>
            @endif

            <div wire:loading.delay.class="is-loading-soft">
                <div class="ops-table-wrap"><table class="ops-table">
                    <colgroup>
                        <col style="width: 44px"><col style="width: 130px"><col style="width: 280px"><col style="width: 240px"><col style="width: 190px"><col style="width: 110px"><col style="width: 130px"><col style="width: 130px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th aria-label="Selecionar Notas"><i class="ri-checkbox-multiple-line"></i></th>
                            <th class="is-left">Nota</th>
                            <th class="is-left">Material</th>
                            <th class="is-left">Localização</th>
                            <th class="is-left">Município</th>
                            <th>Status</th>
                            <th>Data do status</th>
                            <th>Prazo</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse ($pool as $note)
                        @php $days = $note->days_left === null ? null : (int) $note->days_left; @endphp
                        <tr wire:key="pool-{{ $note->id }}">
                            <td><input class="form-check-input" type="checkbox" name="note_ids[]" value="{{ $note->id }}" data-ops-row @change="recount(); allFiltered = false" aria-label="Selecionar Nota {{ $note->note }}"></td>
                            <td><x-ops.note :note="$note->note" /></td>
                            <td class="is-left text-truncate" title="{{ $note->material }}">{{ $note->material ?: '—' }}</td>
                            <td class="is-left">
                                <div class="ops-cell-stack">
                                    <span>{{ $note->rubrica ?: '—' }}</span>
                                    <span class="d-inline-flex flex-wrap gap-1">
                                        @if ($note->lexp)<x-ops.badge sm tone="teal" icon="ri-map-pin-line" :label="$note->lexp" hint="Localização" />@endif
                                        @if ($note->group1)<x-ops.badge sm tone="muted" :label="$note->group1" hint="Grupo" />@endif
                                    </span>
                                </div>
                            </td>
                            <td class="is-left" title="Cód. {{ $note->nexp }}">{{ ($note->City?->municipio ?: $note->City?->cidade) ?: '—' }}</td>
                            <td>@if ($note->nstats)<x-ops.badge sm tone="blue" :label="'Status ' . $note->nstats" hint="Status atual da Nota" />@else<span class="ops-empty">—</span>@endif</td>
                            <td><x-ops.date :date="$note->dt_status" /></td>
                            <td>
                                @if ($days !== null)
                                    <x-ops.badge :tone="Deadline::remaining($days, 10)" :label="Deadline::remainingText($days)" hint="Dias para o prazo da Nota" />
                                @else
                                    <span class="ops-empty" title="Sem prazo definido">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8">
                            @if ($rules->isEmpty())
                                <x-closure.empty-state icon="ri-settings-3-line" title="Nenhum critério configurado" text="Sem critérios o Pool fica vazio de propósito. Defina em Configuração › Critérios e atividades." />
                            @else
                                <x-closure.empty-state icon="ri-inbox-2-line" title="Nenhuma Nota elegível" :text="$hasCriteria ? 'Nenhuma Nota com esses filtros. Limpe os filtros para ver todas.' : 'Nenhuma Nota atende aos critérios atuais.'" />
                                @if ($hasCriteria)
                                    <div class="text-center mb-3"><button type="button" class="btn btn-sm btn-outline-secondary" wire:click="clearAllCriteria">Limpar filtros</button></div>
                                @endif
                            @endif
                        </td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </div>
            <x-ops.pager :paginator="$pool" />
        </section>

        <div wire:ignore>
            <x-ops.selection-bar clear="$root.querySelectorAll('input[data-ops-row]').forEach((b) => b.checked = false); allFiltered = false; recount()">
                <span class="small" x-show="allFiltered" x-cloak>todas as {{ number_format($pickable, 0, ',', '.') }} do filtro</span>
                <select name="company_id" class="form-select form-select-sm w-auto" required>
                    <option value="">Despachar ao N1 da empresa…</option>
                    @foreach ($companies as $company)<option value="{{ $company->id }}">{{ $company->name }}</option>@endforeach
                </select>
                <button class="btn btn-sm btn-success btn-dash" data-confirm="Despachar as Notas selecionadas ao N1 da empresa escolhida?"><i class="ri-send-plane-line"></i> Despachar ao N1</button>
                @if ($companies->isEmpty())<span class="small">Nenhuma empresa tem N1 cadastrado (Configuração › Equipe).</span>@endif
            </x-ops.selection-bar>
        </div>
    </form>
</div>
