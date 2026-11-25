{{-- CALENDÁRIO DE FERIADOS (lista de controle, docs/PADRAO_LISTAS_OPERACIONAIS.md §10). Mostra sempre o calendário local; a sincronização com a
     Feriados API só atualiza os dados e vem do modal (§11). Regras: Config\System\HolidayCalendar e Services\Holidays\HolidayImportService. --}}
@php
    $types = ['nacional' => 'blue', 'estadual' => 'teal', 'municipal' => 'amber', 'facultativo' => 'muted'];
    $toneOf = fn (?string $type) => $types[mb_strtolower((string) $type)] ?? 'muted';
@endphp
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero class="ops-hero--control" eyebrow="Configurações · Integrações" title="Calendário de feriados"
        subtitle="Dias não úteis usados nos prazos de ADS, nos dias úteis do processo pós-obra e nos vencimentos. A lista mostra o calendário gravado no sistema.">
        <button type="button" class="btn btn-light btn-sm btn-dash" wire:click="openSync">
            <i class="ri-refresh-line" aria-hidden="true"></i> Sincronizar com a Feriados API
        </button>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Resumo do calendário">
        <x-ops.stat tone="teal" icon="ri-calendar-event-line" label="Feriados no ano" :value="$counts['total']" />
        <x-ops.stat tone="blue" icon="ri-calendar-check-line" label="Em dia de semana" :value="$counts['weekday']" title="Os que tiram um dia útil" />
        <x-ops.stat tone="amber" icon="ri-bank-line" label="Bancários" :value="$counts['banking']" />
        <x-ops.stat tone="muted" icon="ri-time-line" label="Última atualização" :value="$importedAt ? \Carbon\Carbon::parse($importedAt)->format('d/m/Y H:i') : '—'" />
    </section>

    <section class="ops-toolbar" aria-label="UF e ano">
        <div class="ops-toolbar-row">
            <label class="ops-toolbar-label" for="holidayState">UF</label>
            <select id="holidayState" class="form-select form-select-sm w-auto" wire:model="state">
                @foreach (\App\Http\Livewire\Config\System\HolidayCalendar::STATES as $uf)
                    <option value="{{ $uf }}" @selected($uf === $state)>{{ $uf }}</option>
                @endforeach
            </select>

            <span class="ops-toolbar-label">Ano</span>
            <div class="btn-group btn-group-sm" role="group" aria-label="Ano">
                <button type="button" class="btn btn-outline-secondary" wire:click="shiftYear(-1)" title="Ano anterior"><i class="ri-arrow-left-s-line" aria-hidden="true"></i></button>
                <span class="btn btn-outline-secondary disabled fw-bold">{{ $year }}</span>
                <button type="button" class="btn btn-outline-secondary" wire:click="shiftYear(1)" title="Próximo ano"><i class="ri-arrow-right-s-line" aria-hidden="true"></i></button>
            </div>

        </div>

        @if ($calendars->isNotEmpty())
            <div class="ops-toolbar-row">
                <span class="ops-toolbar-label">Gravados no sistema</span>
                @foreach ($calendars as $cal)
                    <button type="button" class="btn btn-sm {{ $cal->state === $state && (int) $cal->year === $year ? 'btn-primary' : 'btn-outline-secondary' }}"
                        wire:click="pick('{{ $cal->state }}', {{ (int) $cal->year }})" title="{{ $cal->total }} feriado(s)">
                        {{ $cal->state }}/{{ $cal->year }} <small class="opacity-75">· {{ $cal->total }}</small>
                    </button>
                @endforeach
            </div>
        @endif
    </section>

    @if ($regionMissing)
        <div class="ops-warning mb-3">
            <i class="ri-error-warning-line" aria-hidden="true"></i>
            Os prazos deste sistema usam o calendário de <strong>{{ $region }}</strong>, e não há {{ $region }}/{{ now()->year }} gravado: hoje só fins de semana deixam de contar.
            <button type="button" class="btn btn-link btn-sm p-0 align-baseline" wire:click="syncRegion">Sincronizar {{ $region }}/{{ now()->year }}</button>
        </div>
    @endif

    <section class="mp-panel" aria-label="Feriados">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Feriados de {{ $state }} em {{ $year }}</h2>
                <div class="mp-panel-sub">{{ $counts['total'] }} {{ $counts['total'] === 1 ? 'feriado' : 'feriados' }} no calendário do sistema</div>
            </div>
        </div>

        <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="6" :cols="5" />

        <div wire:loading.delay.class="d-none">
            @if ($rows->isEmpty())
                <x-closure.empty-state icon="ri-calendar-close-line" :title="'Sem calendário de ' . $state . ' para ' . $year"
                    text="Use “Sincronizar com a Feriados API” para carregar os feriados deste ano. Enquanto isso, só fins de semana deixam de contar como dia útil." />
            @else
                <div class="table-responsive">
                    <table class="table mp-table ops-table align-middle mb-0">
                        <colgroup>
                            <col style="width: 130px"><col style="width: 130px"><col><col style="width: 140px"><col style="width: 110px"><col style="width: 150px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Dia</th>
                                <th class="is-left">Feriado</th>
                                <th>Tipo</th>
                                <th>Bancário</th>
                                <th>Atualizado em</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $holiday)
                                <tr wire:key="holiday-{{ $holiday->id }}">
                                    <td><x-ops.date :date="$holiday->date" /></td>
                                    <td>
                                        @if ($holiday->date->isWeekend())
                                            <x-ops.badge sm tone="muted" :label="$holiday->date->translatedFormat('l')" hint="Cai em fim de semana: não tira dia útil" />
                                        @else
                                            {{ ucfirst($holiday->date->translatedFormat('l')) }}
                                        @endif
                                    </td>
                                    <td class="is-left fw-semibold">{{ $holiday->name }}</td>
                                    <td>@if ($holiday->type)<x-ops.badge sm :tone="$toneOf($holiday->type)" :label="ucfirst($holiday->type)" />@else — @endif</td>
                                    <td>{{ $holiday->is_banking_holiday ? 'Sim' : 'Não' }}</td>
                                    <td><x-ops.date :date="$holiday->imported_at" time /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    @if ($syncOpen)
        <x-ops.modal close="closeSync" eyebrow="Sincronizar com a Feriados API" :title="'Calendário ' . $state . ' · ' . $year" size="modal-lg">
            <div class="ops-modal-note">
                Carregue os feriados de <strong>{{ $state }}/{{ $year }}</strong> da Feriados API e confira o que muda. Só ao confirmar o calendário do sistema é
                atualizado (substitui o de {{ $state }}/{{ $year }}) e os prazos de ADS da UF são recalculados.
            </div>

            @if ($errorMessage)
                <div class="ops-warning mb-3"><i class="ri-error-warning-line" aria-hidden="true"></i> {{ $errorMessage }}</div>
            @endif

            @if ($diff)
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <x-ops.badge tone="green" icon="ri-add-line" :label="$diff['counts']['new'] . ' novo(s)'" hint="Datas que ainda não estão no calendário do sistema" />
                    <x-ops.badge tone="amber" icon="ri-edit-line" :label="$diff['counts']['changed'] . ' alterado(s)'" hint="Mesma data com outro nome" />
                    <x-ops.badge tone="red" icon="ri-subtract-line" :label="$diff['counts']['removed'] . ' sai(em)'" hint="Estão no sistema e não vieram da API" />
                    <x-ops.badge tone="muted" icon="ri-check-line" :label="$diff['counts']['same'] . ' igual(is)'" />
                </div>

                <div class="table-responsive">
                    <table class="table mp-table ops-table align-middle mb-0">
                        <colgroup><col style="width: 120px"><col><col style="width: 120px"><col style="width: 120px"></colgroup>
                        <thead><tr><th>Data</th><th class="is-left">Feriado (API)</th><th>Tipo</th><th>Situação</th></tr></thead>
                        <tbody>
                            @foreach ($diff['rows'] as $row)
                                <tr>
                                    <td><x-ops.date :date="\Carbon\Carbon::parse($row['date'])" /></td>
                                    <td class="is-left">
                                        {{ $row['name'] }}
                                        @if ($row['status'] === 'changed')<div class="ops-sub">no sistema: {{ $row['local_name'] }}</div>@endif
                                    </td>
                                    <td>{{ $row['type'] ? ucfirst($row['type']) : '—' }}</td>
                                    <td>
                                        <x-ops.badge sm :tone="['new' => 'green', 'changed' => 'amber', 'same' => 'muted'][$row['status']]"
                                            :label="['new' => 'Novo', 'changed' => 'Alterado', 'same' => 'Igual'][$row['status']]" />
                                    </td>
                                </tr>
                            @endforeach
                            @foreach ($diff['removed'] as $holiday)
                                <tr>
                                    <td><x-ops.date :date="$holiday->date" /></td>
                                    <td class="is-left text-decoration-line-through">{{ $holiday->name }}</td>
                                    <td>{{ $holiday->type ? ucfirst($holiday->type) : '—' }}</td>
                                    <td><x-ops.badge sm tone="red" label="Sai" hint="Não veio da API: sai do calendário ao confirmar" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeSync">Fechar</button>
                <button type="button" class="btn btn-outline-primary" wire:click="loadPreview" wire:loading.attr="disabled" wire:target="loadPreview">
                    <span wire:loading wire:target="loadPreview" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                    <i class="ri-download-cloud-2-line" aria-hidden="true" wire:loading.remove wire:target="loadPreview"></i> {{ $diff ? 'Carregar de novo' : 'Carregar da API' }}
                </button>
                <button type="button" class="btn btn-primary" wire:click="confirmSync" wire:loading.attr="disabled" wire:target="confirmSync" @disabled(!$diff)>
                    <span wire:loading wire:target="confirmSync" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                    <i class="ri-check-double-line" aria-hidden="true" wire:loading.remove wire:target="confirmSync"></i> Confirmar atualização
                </button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
