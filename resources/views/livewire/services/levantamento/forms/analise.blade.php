@php
    use App\Helpers\SelectOptions;
@endphp

<div>
    <x-show-loading />

    @if ($view_form)
        <div class="ops-finish-form">
        <div class="container">

            <div class="card note-summary-card" id="info-nota">
                <h4 class="card-header">Informações da Nota</h4>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <dl class="row mb-0">
                                <dt class="col-5">Nota/OV:</dt>
                                <dd class="col-7">{{ $note->note }}</dd>

                                <dt class="col-5">Cliente:</dt>
                                <dd class="col-7">{{ $note->client }}</dd>

                                <dt class="col-5">Município:</dt>
                                <dd class="col-7">{{ $note->lexp }}</dd>

                                <dt class="col-5 text-danger">MMGD:</dt>
                                <dd class="col-7 text-danger">{{ $note->mmgd ? 'SIM' : 'NÃO' }}</dd>
                            </dl>
                        </div>
                        <div class="col-md-6">
                            <dl class="row mb-0">
                                <dt class="col-5">Tipo:</dt>
                                <dd class="col-7">{{ $note->rubrica }}</dd>

                                <dt class="col-5">Data:</dt>
                                <dd class="col-7">{{ date('d/m/Y', strtotime($note->dt_status)) }}</dd>

                                <dt class="col-5">Pedido:</dt>
                                <dd class="col-7">{{ $note->numPedido }}</dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Resultado do levantamento --}}
            <div class="card" id="resultado-levantamento">
                <h4 class="card-header">Resultado do Levantamento</h4>
                <div class="card-body">
                    <p class="text-muted small mb-3"><span class="text-danger">*</span> Campo obrigatório para encerrar.</p>
                    <form class="row g-4">

                        <div class="col-lg-3" data-tour="levantamentoencerrar.postes">
                            <label class="form-label fw-semibold" for="survey-input-postes">Postes <span class="text-danger">*</span></label>
                            <input id="survey-input-postes" type="number" min="0" max="500"
                                class="form-control border border-1 @error('postes') is-invalid @enderror"
                                wire:model.lazy="postes">
                            @error('postes')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-md-3">
                            <x-survey.select label="Depende Órgão Externo" wire:model.lazy="doe" :options="SelectOptions::getSurveyDoe()" />
                        </div>

                        <div class="col-md-3">
                            <x-survey.select label="Haverá Interferência em Vegetação" wire:model.lazy="ma" :options="SelectOptions::getSurveyYesNo()" />
                        </div>

                        <div class="col-md-3" data-tour="levantamentoencerrar.conclusao">
                            <x-survey.select label="Conclusão" wire:model.live="conclusion" :options="SelectOptions::getSurveyConclusions()" />
                        </div>

                        <div class="col-md-3">
                            <x-survey.select label="Não Executado (NE)?" wire:model.live="ne" :options="SelectOptions::getSurveyYesNo()" />
                        </div>

                        @if ($ne === 'SIM')
                            @php
                                $neCauses = collect($neReasons->firstWhere('id', (int) $ne_reason_id)?->Causes ?? []);
                            @endphp

                            <div class="col-md-5">
                                <x-survey.select label="Motivo" wire:model.live="ne_reason_id" :options="$neReasons" />
                            </div>

                            @if ($neCauses->isNotEmpty())
                                <div class="col-md-4">
                                    <x-survey.select label="Causa" wire:model.live="ne_cause_id" :options="$neCauses" />
                                </div>
                            @endif
                        @endif

                        <div class="col-12 d-flex align-items-center gap-3 flex-wrap">
                            <div class="form-check mb-0">
                                <input class="form-check-input @error('cadastro') is-invalid @enderror" type="checkbox"
                                    wire:model.live="cadastro" id="levCadastroCheck">
                                <label class="form-check-label" for="levCadastroCheck">Cadastro</label>
                            </div>

                            @if ($cadastro)
                                <div class="ops-finish-narrow-field">
                                    <label class="form-label fw-semibold mb-1">Postes Cadastro <span class="text-danger">*</span></label>
                                    <input type="number" min="0" max="500"
                                        class="form-control border border-1 @error('postes_c') is-invalid @enderror"
                                        wire:model.lazy="postes_c">
                                    @error('postes_c')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            @endif
                        </div>

                    </form>
                </div>
            </div>

            {{-- Arquivos e informações --}}
            <div class="card" id="arquivos-info">
                <h4 class="card-header">Arquivos & Informações</h4>
                <div class="card-body">

                    @if (!$hasFile)
                        <div class="mb-3">
                            <x-ops.badge tone="amber" icon="ri-attachment-2" hint="Anexe os arquivos do levantamento antes de encerrar.">Sem arquivos</x-ops.badge>
                        </div>
                    @endif

                    @livewire(
                        'files.manager.create-prod-files',
                        [
                            'production' => $production,
                            'needFiles' => false,
                        ],
                        key('production_' . $production->id)
                    )

                    @if ($nota_divergente ?? false)
                        <div class="alert alert-danger mt-3">
                            O arquivo parece divergente da nota/OV trabalhada.
                        </div>
                    @endif

                    <div class="mt-4">
                        <label class="form-label fw-semibold">
                            Informações Adicionais @if ($ne === 'SIM') <span class="text-danger">*</span>@endif
                            <i class="ri-file-copy-line copyButton" data-id="infoTextArea"></i>
                        </label>
                        <textarea id="infoTextArea" class="form-control border border-1 @error('info') is-invalid @enderror" rows="6"
                            wire:model.lazy="info"></textarea>
                        @error('info')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                </div>
            </div>

            <x-ops.finish-steps :steps="$this->finishSteps" />

            @php
                $closeSummary = $this->closeStepSummary;
                $canFinish    = $this->canCloseFinish;
            @endphp

            <x-ops.finish-bar :steps="$this->finishSteps">
                <button class="btn btn-warning" wire:click.prevent="to_pause">
                    <i class="ri-pause-circle-line"></i> Pausar
                </button>
                <button class="btn btn-primary" wire:click.prevent="save_info">
                    <i class="ri-save-3-line"></i> Salvar
                </button>
                <span @if (!$canFinish) title="{{ $closeSummary['message'] }}" @endif>
                    <button class="btn btn-success" @disabled(!$canFinish)
                        wire:click.prevent="to_finish({{ $analise->production_id }})">
                        <i class="ri-check-double-line"></i> Encerrar
                    </button>
                </span>
            </x-ops.finish-bar>
        </div>
        </div>
    @else
        <div class="loading-overlay">
            <div class="loading-message">
                <h1>Carregando Dados...</h1>
            </div>
        </div>
    @endif

    @livewire('components.pausenote.pausenote2', key('pausenote-levantamento'))
</div>
