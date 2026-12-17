{{-- Prazo extra da viabilidade: modal no padrão (<x-ops.modal>, aberto por estado). Regras em App\Http\Livewire\Responsible\Actions\AddTimeToViab. --}}
<div>
    @if ($viabilityId && ($viab = $this->viability))
        @php
            $used      = $viab->getDays();
            $remaining = max(0, $limitDays - $used);
            $sent      = \Carbon\Carbon::parse($viab->sended_at);
            $eyebrow   = 'Viabilidade · Nota/OV ' . ($viab->Note?->note ?? '—');
        @endphp
        <x-ops.modal title="Adicionar prazo" :eyebrow="$eyebrow" close="closeAll" tour="viab-prazo">
            <div class="ops-modal-box mb-3" data-tour="viabprazo.resumo">
                <div class="row g-2 text-center">
                    <div class="col-6 col-md-3"><div class="small text-muted">Prazo original</div><strong>{{ $sent->copy()->addDays(\App\Http\Livewire\Responsible\Actions\AddTimeToViab::BASE_DAYS)->format('d/m/Y') }}</strong></div>
                    <div class="col-6 col-md-3"><div class="small text-muted">Prazo atual</div><strong class="text-primary">{{ $sent->copy()->addDays(\App\Http\Livewire\Responsible\Actions\AddTimeToViab::BASE_DAYS + $used)->format('d/m/Y') }}</strong></div>
                    <div class="col-6 col-md-3"><div class="small text-muted">Dias já somados</div><strong>{{ $used }}</strong></div>
                    <div class="col-6 col-md-3"><div class="small text-muted">Ainda pode somar</div><strong>{{ $remaining }} de {{ $limitDays }}</strong></div>
                </div>
            </div>
            <p class="ops-modal-note">O prazo da parceira é de {{ \App\Http\Livewire\Responsible\Actions\AddTimeToViab::BASE_DAYS }} dias a partir do envio. Some até {{ $limitDays }} dias no total, com o motivo; número negativo devolve dias já somados.</p>

            <div class="row g-3">
                <div class="col-sm-4">
                    <label class="form-label" for="addTimeDays">Dias</label>
                    <input id="addTimeDays" type="number" step="1" class="form-control @error('days') is-invalid @enderror" wire:model.defer="days" data-tour="viabprazo.dias">
                    @error('days')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-sm-8">
                    <label class="form-label" for="addTimeReason">Motivo</label>
                    <textarea id="addTimeReason" rows="3" maxlength="255" class="form-control @error('reason') is-invalid @enderror" wire:model.defer="reason" data-tour="viabprazo.motivo"
                        placeholder="Por que a parceira precisa de mais prazo"></textarea>
                    @error('reason')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeAll">Fechar</button>
                <button type="button" class="btn btn-primary" wire:click="addTimeToViab" wire:loading.attr="disabled" wire:target="addTimeToViab" data-tour="viabprazo.salvar">
                    <i class="ri-map-pin-time-line" aria-hidden="true"></i> Ajustar prazo
                </button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
