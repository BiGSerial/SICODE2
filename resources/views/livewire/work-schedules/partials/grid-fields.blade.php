{{-- Campos da grade de programação, com os erros de `form.*`. Usados pela equipe interna (programar e alterar, na tela da obra) e pela
     parceira (propor data, no portal). Parâmetros: $options (serviceTypes), $withDate, $dateMin, $orderChoices e $internal (opcionais). --}}
@php
    $field        = fn (string $name) => 'form.' . $name;
    $orderChoices = $orderChoices ?? null;
@endphp
<div class="row g-3">
    @if ($withDate)
        <div class="col-md-4">
            <label class="form-label" for="ws-date">Data</label>
            <input id="ws-date" type="date" class="form-control" wire:model.defer="form.planned_date" @if (!empty($dateMin)) min="{{ $dateMin }}" @endif>
            @error($field('planned_date')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
        </div>
    @endif
    <div class="col-md-4">
        <label class="form-label" for="ws-start">Início</label>
        <input id="ws-start" type="time" class="form-control" wire:model.defer="form.start_time">
        @error($field('start_time')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label class="form-label" for="ws-end">Término</label>
        <input id="ws-end" type="time" class="form-control" wire:model.defer="form.end_time">
        @error($field('end_time')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-8">
        <label class="form-label" for="ws-service">Tipo de serviço</label>
        <select id="ws-service" class="form-select" wire:model.defer="form.service_type_id">
            <option value="">{{ $options['serviceTypes']->isEmpty() ? 'Nenhum tipo cadastrado' : 'Escolha…' }}</option>
            @foreach ($options['serviceTypes'] as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </select>
        @if ($options['serviceTypes']->isEmpty() && !empty($internal))
            <div class="form-text">A Gestão cadastra os tipos em Administração → Catálogos → Tipos de serviço.</div>
        @endif
        @error($field('service_type_id')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label class="form-label" for="ws-planned">% programado</label>
        <input id="ws-planned" type="number" min="1" max="100" class="form-control" wire:model.defer="form.planned_percent">
        @error($field('planned_percent')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
    </div>
    @foreach (['teams_lm' => 'Equipes LM', 'teams_regularization' => 'Equipes de regularização', 'teams_lv' => 'Equipes LV'] as $key => $label)
        <div class="col-md-4">
            <label class="form-label" for="ws-{{ $key }}">{{ $label }}</label>
            <input id="ws-{{ $key }}" type="number" min="0" class="form-control" wire:model.defer="form.{{ $key }}">
            @error($field($key)) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
        </div>
    @endforeach
    @if ($orderChoices !== null)
        <div class="col-12">
            <div class="form-label">Ordens que esta programação cobre</div>
            @foreach ($orderChoices as $order)
                <div class="form-check form-check-inline" wire:key="choice-{{ $order['id'] }}">
                    <input class="form-check-input" type="checkbox" id="ws-order-{{ $order['id'] }}" value="{{ $order['id'] }}" wire:model.defer="form.orders">
                    <label class="form-check-label" for="ws-order-{{ $order['id'] }}">{{ $order['ordem'] }}@if (!$order['eligible']) <span class="ops-sub d-inline">fora da Programação</span>@endif</label>
                </div>
            @endforeach
            @error($field('orders')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
        </div>
    @endif
    <div class="col-12">
        <label class="form-label" for="ws-note">Observação</label>
        <textarea id="ws-note" rows="2" class="form-control" maxlength="2000" wire:model.defer="form.note"></textarea>
        @error($field('note')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
    </div>
</div>
