{{-- Formulário do RI nas atividades sem formulário próprio de correção (docs/ri/PLANO_RI.md). Padrão da Pré-análise (.ops-finish-form). --}}
<div class="closure-dash">
    @if ($production)
        <div class="ops-finish-form">
        <div class="container-fluid">
            <div class="card note-summary-card" data-tour="encerrar.pedido">
                <h4 class="card-header">
                    Nota/OV {{ $production->Note?->note }}
                    <span class="small fw-normal text-muted">{{ collect([$production->Note?->rubrica, $production->Note?->lexp])->filter()->implode(' · ') ?: '—' }}</span>
                    @if ($ri)
                        <button type="button" class="btn btn-outline-primary btn-sm btn-dash ms-auto" wire:click="$dispatchTo('internal-returns.show', 'openRi', [{{ $ri->ref->id }}])"><i class="ri-chat-3-line" aria-hidden="true"></i> RI #{{ $ri->ref->id }}: conversa e anexos</button>
                    @endif
                </h4>
                <div class="card-body">
                    <p class="mb-1"><strong>{{ $ri?->originLabel ?? 'Pedido' }}</strong>@if ($ri?->requesterName) · {{ $ri->requesterName }}@endif @if ($ri?->categoryLabel()) · {{ $ri->categoryLabel() }}@endif</p>
                    <p class="mb-0 text-break">{{ $ri?->requestMessage ?: '—' }}</p>
                </div>
            </div>

            <div class="card">
                <h4 class="card-header">Resolução</h4>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-5" data-tour="riencerrar.conclusao">
                            <label class="form-label" for="ri-form-conclusion">Conclusão</label>
                            <select id="ri-form-conclusion" class="form-select @error('conclusion') is-invalid @enderror" wire:model.live="conclusion">
                                <option value="">Selecione…</option>
                                <x-conclusion-options list="retorno_interno" />
                            </select>
                            @error('conclusion') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-7">
                            <label class="form-label" for="ri-form-files">Anexos</label>
                            <input id="ri-form-files" type="file" multiple class="form-control" wire:model.live="attachments">
                            @error('attachments.*') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-12" data-tour="riencerrar.info">
                            <label class="form-label" for="ri-form-info">O que foi feito</label>
                            <textarea id="ri-form-info" rows="5" maxlength="5000" class="form-control @error('info') is-invalid @enderror" wire:model.lazy="info"></textarea>
                            @error('info') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>
            </div>

            <x-ops.finish-steps :steps="$this->finishSteps" />

            <x-ops.finish-bar :steps="$this->finishSteps">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="saveAndClose"><i class="ri-save-line" aria-hidden="true"></i> Salvar e fechar</button>
                <button type="button" class="btn btn-outline-warning btn-dash" wire:click="pause"><i class="ri-pause-line" aria-hidden="true"></i> Pausar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="finish" wire:loading.attr="disabled"
                    data-confirm="Quem pediu será avisado para validar." data-confirm-title="Entregar o RI?" data-confirm-ok="Entregar"><i class="ri-check-double-line" aria-hidden="true"></i> Encerrar e entregar</button>
            </x-ops.finish-bar>
        </div>
        </div>
    @else
        <x-closure.empty-state icon="ri-arrow-go-back-line" title="Nenhum RI aberto" text="Escolha um RI na lista." />
        <div class="text-center mt-2"><button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button></div>
    @endif
</div>
