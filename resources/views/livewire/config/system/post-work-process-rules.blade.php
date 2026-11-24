{{-- Administração → Configurações → Prazos do processo pós-obra (Livewire Config\System\PostWorkProcessRules). --}}
<div class="closure-dash my-panel">
    <section class="mp-panel mb-3" aria-labelledby="pwr-title">
        <div class="mp-panel-head">
            <div>
                <h3 id="pwr-title" class="mp-panel-title">Prazos do processo pós-obra ({{ $ruleset }})</h3>
                <div class="mp-panel-sub">
                    Valem para o relatório Processo de Medição – Pós Obra, o Meu painel, o Painel da equipe, os Excel e o vencimento da Lista para Fiscalização.
                </div>
            </div>
        </div>
        <div class="mp-panel-body">
            <div class="row g-3 align-items-end">
                @foreach (\App\Http\Livewire\Config\System\PostWorkProcessRules::STAGES as $stage)
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-semibold mb-1" for="pwr-{{ $stage }}">{{ $stageLabels[$stage] }} ({{ $unit }})</label>
                        <input id="pwr-{{ $stage }}" type="number" min="1" class="form-control form-control-sm @error('params.' . $stage) is-invalid @enderror" wire:model.defer="params.{{ $stage }}">
                        @error('params.' . $stage) <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                @endforeach
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold mb-1" for="pwr-unit">Contagem dos dias</label>
                    <select id="pwr-unit" class="form-select form-select-sm" wire:model="params.business_days">
                        <option value="1">Dias úteis</option>
                        <option value="0">Dias corridos</option>
                    </select>
                </div>
                <div class="col-12 col-md-5">
                    <label class="form-label small fw-semibold mb-1" for="pwr-start">Início da contagem</label>
                    <select id="pwr-start" class="form-select form-select-sm" wire:model.defer="params.start_basis">
                        <option value="inform">Data do informe</option>
                        <option value="ads_delivery">Data de entrega da ADS (tácita ou não)</option>
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <button type="button" class="btn btn-success btn-sm w-100" wire:click="save" wire:loading.attr="disabled" wire:target="save">
                        <i class="ri-save-3-line me-1" aria-hidden="true"></i> Salvar
                    </button>
                </div>
            </div>

            <ul class="small text-muted mt-3 mb-0">
                <li>Dias úteis não contam sábado, domingo e feriado do estado.</li>
                <li>O início pela ADS vale para o Informe Final; Parcial e D5 seguem a data do próprio informe.</li>
                <li>Fiscalização despachada antes do início (ex.: antes da ADS) conta do início; despachada antes do próprio informe não conta para ele.</li>
                <li>Medição/Pagamento conta do próprio despacho. Rejeição do informe abre um ciclo novo: fiscalização e prazos anteriores não contam.</li>
                <li>O Total inclui o despacho da medição, que não tem prazo próprio.</li>
            </ul>
        </div>
    </section>
</div>
