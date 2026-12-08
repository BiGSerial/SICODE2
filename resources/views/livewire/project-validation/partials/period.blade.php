{{-- Período da validação (approved_at) no "Validados": na URL (`de`/`ate`), vale para a tela, os cartões e o Excel. --}}
<span class="ops-toolbar-label">Validada</span>
<label class="visually-hidden" for="pvHistoryFrom">De</label>
<input id="pvHistoryFrom" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="from" max="{{ $to ?: '' }}" title="Validada a partir de">
<span class="ops-sub">até</span>
<label class="visually-hidden" for="pvHistoryTo">Até</label>
<input id="pvHistoryTo" type="date" class="form-control form-control-sm w-auto" wire:model.lazy="to" min="{{ $from ?: '' }}" title="Validada até">
