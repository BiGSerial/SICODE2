@php
    $selectable  = !empty($selectable);
    $showCompany = $showCompany ?? true;
@endphp
<colgroup>
    @if ($selectable)<col style="width: 44px">@endif
    <col style="width: 150px"><col style="width: 230px"><col style="width: 220px">
    @if ($showCompany)<col style="width: 160px">@endif
    <col style="width: 200px"><col style="width: 170px"><col style="width: 190px">
</colgroup>
<thead>
    <tr>
        @if ($selectable)<th title="Selecionar obras" aria-label="Selecionar obras"><i class="ri-checkbox-multiple-line"></i></th>@endif
        <th>Nota</th>
        <th class="is-left">Material</th>
        <th class="is-left">Localização</th>
        @if ($showCompany)<th class="is-left">Empresa</th>@endif
        <th class="is-left">Responsável</th>
        <th>Progresso</th>
        <th class="is-right">Prazo / ação</th>
    </tr>
</thead>
