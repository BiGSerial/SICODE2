{{-- Responsáveis por regional (docs/programacao/README.md, "Papéis"): só leitura; quem programa e quem acompanha vem do cadastro do usuário. --}}
<div class="closure-dash my-panel ops-list">

    <x-ops.hero
        eyebrow="Programação · Configuração"
        title="Responsáveis por regional"
        subtitle="Quem programa e quem acompanha cada regional. Tudo vem do cadastro do usuário, em Administração, Usuários." />

    <div class="ops-notice" role="note">
        <i class="ri-information-line" aria-hidden="true"></i>
        <div>
            <strong>Para dar acesso, edite o usuário.</strong> A atividade Programação em "Atividades liberadas" (Executar ou Despachar) faz o
            programador; a chave Responsável faz o responsável, que só acompanha. Os dois valem para as bases de construção associadas ao
            usuário; o responsável também acompanha as obras das empresas sob a responsabilidade dele.
            @if ($byCompany)
                Hoje {{ $byCompany }} {{ $byCompany === 1 ? 'empresa tem' : 'empresas têm' }} responsável.
            @endif
        </div>
    </div>

    <section class="ops-stats" aria-label="Cobertura das regionais">
        <x-ops.stat tone="teal" label="Regionais" icon="ri-map-pin-line" :value="$stats['bases']" :active="$cobertura === ''"
            wire:click="setCoverage('')" title="Mostrar todas as regionais" />
        <x-ops.stat :tone="$stats['noProgrammer'] ? 'red' : 'green'" label="Sem programador" icon="ri-user-unfollow-line" :value="$stats['noProgrammer']" :active="$cobertura === 'sem_programador'"
            wire:click="setCoverage('sem_programador')" title="Mostrar só as regionais sem programador" />
        <x-ops.stat :tone="$stats['noResponsible'] ? 'amber' : 'green'" label="Sem responsável" icon="ri-user-search-line" :value="$stats['noResponsible']" :active="$cobertura === 'sem_responsavel'"
            wire:click="setCoverage('sem_responsavel')" title="Mostrar só as regionais sem responsável pela base (o responsável pela empresa não entra nesta conta)" />
        <x-ops.stat :tone="$stats['uncoveredWorks'] ? 'amber' : 'green'" label="Obras sem programador" icon="ri-calendar-todo-line" :value="number_format($stats['uncoveredWorks'], 0, ',', '.')" disabled
            title="Obras sem programação em regionais sem programador" />
    </section>

    @if ($withoutBase)
        <div class="ops-notice ops-notice--warn" role="status">
            <i class="ri-map-pin-line" aria-hidden="true"></i>
            <div><strong>{{ number_format($withoutBase, 0, ',', '.') }} {{ $withoutBase === 1 ? 'obra' : 'obras' }} sem regional.</strong> O município não está cadastrado ou não tem base de construção, então só a Gestão e o responsável pela empresa contratada enxergam {{ $withoutBase === 1 ? 'essa obra' : 'essas obras' }}.</div>
        </div>
    @endif

    <section class="ops-toolbar" aria-label="Busca das regionais">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar regional, região ou pessoa" label="Buscar regional, região ou pessoa" />

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar tudo</button>
            @endif
        </div>
    </section>

    <section class="mp-panel" aria-label="Regionais">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Regionais</h2>
                <div class="mp-panel-sub">{{ $rows->count() }} {{ $rows->count() === 1 ? 'regional' : 'regionais' }}@if ($hasCriteria) com os filtros atuais @endif</div>
            </div>
            <span class="mp-pill" wire:loading.delay>Atualizando…</span>
        </div>

        @if ($rows->isEmpty())
            <div class="mp-panel-body" wire:key="work-schedules-members-empty">
                <x-closure.empty-state icon="ri-map-pin-line"
                    :title="$hasCriteria ? 'Nenhuma regional para os filtros escolhidos' : 'Nenhuma regional cadastrada'"
                    :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais regionais.' : 'As regionais vêm da base de construção dos municípios.'" />
                @if ($hasCriteria)
                    <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                @endif
            </div>
        @else
            <div class="ops-table-wrap" wire:key="work-schedules-members-table">
                <table class="table ops-table">
                    <colgroup>
                        <col style="width: 190px">
                        <col style="width: 120px">
                        <col style="width: 90px">
                        <col style="width: 340px">
                        <col style="width: 340px">
                    </colgroup>
                    <thead>
                        <tr>
                            <th class="is-left">Regional</th>
                            <th class="is-left">Região</th>
                            <th title="Obras sem programação na regional">Obras</th>
                            <th class="is-left">Programadores</th>
                            <th class="is-left">Responsáveis</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="base-{{ md5($row['base']) }}">
                                <td class="is-left"><strong>{{ $row['base'] }}</strong></td>
                                <td class="is-left">{{ $row['region'] ?: '—' }}</td>
                                <td>{{ number_format($row['pending'], 0, ',', '.') }}</td>
                                <td class="is-left">
                                    <div class="ops-cell-stack">
                                        @forelse ($row['programmers'] as $programmer)
                                            <x-ops.badge tone="blue" icon="ri-user-line" :label="$programmer['name']" hint="Atividade Programação no cadastro, com esta base associada" />
                                        @empty
                                            <x-ops.badge tone="red" icon="ri-user-unfollow-line" label="Sem programador" hint="Libere a atividade Programação e associe esta base no cadastro do usuário (Administração, Usuários)" />
                                        @endforelse
                                    </div>
                                </td>
                                <td class="is-left">
                                    <div class="ops-cell-stack">
                                        @forelse ($row['responsibles'] as $responsible)
                                            <x-ops.badge tone="teal" icon="ri-user-star-line" :label="$responsible['name']" hint="Chave Responsável no cadastro, com esta base associada" />
                                        @empty
                                            <x-ops.badge tone="amber" icon="ri-user-search-line" label="Sem responsável" hint="Ligue a chave Responsável e associe esta base no cadastro do usuário (Administração, Usuários)" />
                                        @endforelse
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
