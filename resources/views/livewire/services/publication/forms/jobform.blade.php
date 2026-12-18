@php
    use App\Helpers\SelectOptions;
@endphp

<div>
    <x-show-loading />

    <div wire:ignore.self class="modal fade ops-modal publication-close-modal" id="formProductionModal" data-tour-modal="publicacao_job-encerrar" tabindex="-1"
        aria-labelledby="formProductionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen modal-dialog-scrollable">
            @if ($production)
                <div class="modal-content h-100">
                    <div class="modal-header">
                        <h5 class="modal-title" id="formProductionModalLabel">
                            <span class="modal-eyebrow">Publicação</span>
                            {{ mb_strtoupper($production->Service->service) }} - {{ $production->Note->note }}
                            <span class="w-100 small fw-normal text-white-50">Encerramento e acompanhamento da publicação</span>
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                            aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <div class="ops-finish-form">
                        <div class="container">
                            <div class="card note-summary-card">
                                <h4 class="card-header">Informações</h4>
                                <div class="card-body">
                                    <div class="ops-finish-facts-title">Resumo do Registro</div>
                                    <div class="ops-finish-facts mb-3">
                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label">Nota/OV</div>
                                            <div class="ops-finish-fact-value">{{ $production->Note->note }}</div>
                                        </div>
                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label">Rubrica</div>
                                            <div class="ops-finish-fact-value text-uppercase">{{ $production->Note->rubrica }}</div>
                                        </div>
                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label">Município</div>
                                            <div class="ops-finish-fact-value">{{ $production->Note->lexp }}</div>
                                        </div>
                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label">Escopo</div>
                                            <div class="ops-finish-fact-value">
                                                @if ($production->Note->WorkForm)
                                                    @foreach ($production->Note->WorkForm->finalScopeBadges() as $scopeBadge)
                                                        <span class="badge {{ $scopeBadge['class'] }} fs-6 mb-1">
                                                            {{ $scopeBadge['label'] }}
                                                            @if ($scopeBadge['scope'] === 'network')
                                                                <span class="ms-1">Publicavel</span>
                                                            @endif
                                                        </span>
                                                    @endforeach
                                                @else
                                                    <span class="badge text-bg-secondary">Geral</span>
                                                @endif
                                            </div>
                                        </div>
                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label">Mudança no projeto</div>
                                            <div class="ops-finish-fact-value">
                                                @if (isset($production->Note->WorkForm))
                                                    {{ $production->Note->WorkForm->changes ? 'SIM' : 'NÃO' }}
                                                @else
                                                    ---
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    <div class="ops-finish-facts-title">Detalhamento</div>
                                    <div class="ops-finish-facts">
                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label">Ordem</div>
                                            <div class="ops-finish-fact-value">
                                                @if (isset($production->Note->WorkForm) && $production->Note->WorkForm->Orders->count())
                                                    @foreach ($production->Note->WorkForm->Orders as $order)
                                                        <div>{{ $order->ordem }}</div>
                                                    @endforeach
                                                @elseif (isset($production->Note->RamalForm) && $production->Note->RamalForm->Orders->count())
                                                    @foreach ($production->Note->RamalForm->Orders as $order)
                                                        <div>{{ $order->ordem }}</div>
                                                    @endforeach
                                                @else
                                                    ---
                                                @endif
                                            </div>
                                        </div>
                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label">Data informada</div>
                                            <div class="ops-finish-fact-value">
                                                @if (isset($production->Note->WorkForm))
                                                    {{ date('d/m/Y', strtotime($production->Note->WorkForm->date)) }}
                                                @else
                                                    ---
                                                @endif
                                            </div>
                                        </div>
                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label">Data no Sicode</div>
                                            <div class="ops-finish-fact-value">
                                                @if (isset($production->Note->WorkForm))
                                                    {{ date('d/m/Y H:i:s', strtotime($production->Note->WorkForm->informed_at)) }}
                                                @else
                                                    ---
                                                @endif
                                            </div>
                                        </div>
                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label">Equipe WPA</div>
                                            <div class="ops-finish-fact-value">{{ $production->Note->WorkForm->team ?? '---' }}</div>
                                        </div>
                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label">Responsável execução</div>
                                            <div class="ops-finish-fact-value">{{ $production->Note->WorkForm->responsible ?? '---' }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            @if ($production->Note->RamalForm && !$production->Note->WorkForm)
                                <div class="alert alert-danger text-center fw-bold mb-3">
                                    Favor não confirmar a 20 no SAP
                                </div>
                            @endif

                            <div class="card">
                                <h4 class="card-header">Resolução</h4>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-12 col-md-2" data-tour="publicacao_jobencerrar.ativos">
                                            <label for="ativos" class="form-label">Qtd Ativos</label>
                                            <input type="number" id="ativos" class="form-control border-secondary"
                                                wire:model.lazy="analise.postes" placeholder="Qtd Ativos">
                                        </div>
                                        <div class="col-12 col-md-4" data-tour="publicacao_jobencerrar.resultado">
                                            <label for="resultado" class="form-label">Resultado</label>
                                            <select id="resultado" class="form-select border-secondary"
                                                wire:model.live="analise.conclusion">
                                                <option value="">Selecione...</option>
                                                <x-conclusion-options list="publicacao" :current="data_get($analise, 'conclusion')" />
                                            </select>
                                        </div>
                                        <div class="col-12 col-md-6">
                                            <label for="info" class="form-label">Observação</label>
                                            <textarea id="info" class="form-control border-secondary" rows="4" wire:model="analise.info"
                                                placeholder="Observação"></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card">
                                <h4 class="card-header">Arquivos</h4>
                                <div class="card-body">
                                    @livewire('files.manager.create-prod-files', ['production' => $production, 'needFiles' => false, 'filesTypeMethod' => 'getPublicationFilesType'], key('create-prod-files-' . $production->id))
                                </div>
                            </div>

                            <x-ops.finish-steps :steps="$this->finishSteps" />

                            <x-ops.finish-bar :steps="$this->finishSteps">
                                <button type="button" class="btn btn-secondary" wire:click.prevent="saveForm()">Salvar</button>
                                <button type="button" class="btn btn-info" wire:click.prevent="waitingForm()">Esperar</button>
                                <button type="button" class="btn btn-warning"
                                    wire:click="$dispatchTo('components.pausenote.pausenote2', 'stop_note', [{{ $production }}])">Pausar</button>
                                @if ($production->Note->WorkForm)
                                    <button type="button" class="btn btn-success"
                                        wire:click.prevent="to_finish()">Encerrar</button>
                                @elseif($production->Note->RamalForm)
                                    <button type="button" class="btn btn-success"
                                        wire:click.prevent="to_Publish()">Encerrar</button>
                                @endif
                            </x-ops.finish-bar>
                        </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    @livewire('components.pausenote.pausenote2', key('PauseNotes2'))

    <script>
        document.getElementById('formProductionModal').addEventListener('hidden.bs.modal', () => {
            document.getElementById('formProductionModal').removeAttribute('data-backdrop');
            Livewire.emitTo('services.publication.forms.jobform', 'closeAll');
        });
    </script>
</div>
