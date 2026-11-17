@push('css')
    <style>
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: rgba(0, 0, 0, 0.2);
            z-index: 9999;
        }

        .loading-message {
            background-color: white;
            padding: 20px;
            border-radius: 5px;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
    </style>
@endpush

@php
    use App\Helpers\SelectOptions;
@endphp

<div class=" min-vh-100 d-flex flex-column">
    <x-show-loading />

    @if ($view_form)
        <main class="container my-5 flex-grow-1">

            {{-- Seção 1: Informações da Nota --}}
            <section id="info-nota" class="mb-5">
                <h2 class="h4 mb-3">1. Informações da Nota</h2>
                <div class="row g-4">
                    <div class="col-md-6">
                        <div class="card shadow-sm h-100">
                            <div class="card-body">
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
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card shadow-sm h-100">
                            <div class="card-body">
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
            </section>

            {{-- Seção 2: Resultado Levantamento --}}
            <section id="resultado-levantamento" class="mb-5">
                <h2 class="h4 mb-1">2. Resultado do Levantamento</h2>
                <p class="text-muted small mb-3"><span class="text-danger">*</span> Campo obrigatório para encerrar.</p>
                <div class="card shadow-sm">
                    <div class="card-body">
                        <form class="row g-4">

                            <div class="col-lg-3">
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

                            <div class="col-md-3">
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
                                    <div style="max-width: 220px; width: 100%;">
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
            </section>

            {{-- Seção 3: Arquivos & Informações --}}
            <section id="arquivos-info" class="mb-5">
                <h2 class="h4 mb-3">3. Arquivos & Informações</h2>
                <div class="card shadow-sm">
                    <div class="card-body">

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
                                <i class="ri-file-copy-line copyButton" data-id="infoTextArea"
                                    style="cursor: pointer;"></i>
                            </label>
                            <textarea id="infoTextArea" class="form-control border border-1 @error('info') is-invalid @enderror" rows="6"
                                wire:model.lazy="info"></textarea>
                            @error('info')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                    </div>
                </div>
            </section>

        </main>

        <footer class="next-step-dock">
            @php
                $closeSummary = $this->closeStepSummary;
                $canFinish    = $this->canCloseFinish;
                $closeAlerts  = [];

                if (!$hasFile) {
                    $closeAlerts[] = ['icon' => 'ri-attachment-2', 'label' => 'Sem arquivos', 'hint' => 'Anexe os arquivos do levantamento antes de encerrar.'];
                }
            @endphp

            <div class="container d-flex justify-content-between align-items-center flex-wrap gap-3">
                <x-closure.next-step :summary="$closeSummary" :alerts="$closeAlerts" />

                <div class="d-flex gap-2">
                    <button class="btn btn-warning" wire:click.prevent="to_pause">Pausar</button>
                    <button class="btn btn-primary" wire:click.prevent="save_info">Salvar</button>
                    <span @if (!$canFinish) title="{{ $closeSummary['message'] }}" @endif>
                        <button class="btn btn-success" @disabled(!$canFinish)
                            wire:click.prevent="to_finish({{ $analise->production_id }})">Encerrar</button>
                    </span>
                </div>
            </div>
        </footer>
    @else
        <div class="loading-overlay">
            <div class="loading-message">
                <h1>Carregando Dados...</h1>
            </div>
        </div>
    @endif

    @livewire('components.pausenote.pausenote2', key('pausenote-levantamento'))
</div>
