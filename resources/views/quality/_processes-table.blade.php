{{-- Lista de obras (padrão .ops-table). Espera $processes; opcionais $showCompany (padrão true), $ageLabel. --}}
<div class="ops-table-wrap"><table class="ops-table wk-table">
    @include('quality._obra-table-head', ['showCompany' => $showCompany ?? true])
    <tbody>
    @forelse ($processes as $process)
        @include('quality._obra', ['process' => $process, 'showCompany' => $showCompany ?? true, 'ageLabel' => $ageLabel ?? 'nesta etapa', 'action' => 'Abrir'])
    @empty
        <tr><td colspan="8"><x-closure.empty-state icon="ri-inbox-2-line" title="Nenhuma obra encontrada" text="Ajuste os filtros ou volte mais tarde." /></td></tr>
    @endforelse
    </tbody>
</table></div>
