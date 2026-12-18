@php
    use App\Helpers\SelectOptions;
@endphp







<div>

    {{-- Carrega o Loading da página --}}
    <x-show-loading />

    @if ($view_form)
        <div class="ops-finish-form">
        <div class="container">
            <div class="card note-summary-card">
                <h4 class="card-header">Informações da Nota</h4>
                <div class="card-body">
                    <div class="row">
                        <div class="col-6">
                            <dl class="row">
                                <dt class="col-sm-4">Nota/Ov:</dt>
                                <dd class="col-sm-8">{{ $note->note }}</dd>
                                <dt class="col-sm-4">Cliente:</dt>
                                <dd class="col-sm-8">{{ $note->client }}</dd>
                                <dt class="col-sm-4">Município</dt>
                                <dd class="col-sm-8">{{ $note->lexp }}</dd>
                                <dt class="col-sm-4 text-danger">MMGD</dt>
                                <dd class="col-sm-8 text-danger">{{ $note->mmgd ? 'SIM' : 'NÃO' }}</dd>
                            </dl>
                        </div>

                        <div class="col-6">
                            <dl class="row">
                                <dt class="col-sm-4">Tipo:</dt>
                                <dd class="col-sm-8">{{ $note->rubrica }}</dd>
                                <dt class="col-sm-4">Data:</dt>
                                <dd class="col-sm-8">{{ date('d/m/Y', strToTime($note->dt_status)) }}</dd>
                                <dt class="col-sm-4">Pedido:</dt>
                                <dd class="col-sm-8">{{ $note->numPedido }}</dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>





            <div class="card">
                <h4 class="card-header">Resultado Levantamento</h4>
                <div class="card-body">

                    <div class="row">
                        <div class="mb-3 col-3">
                            <label for="inputPassword" class="col-sm-12 col-form-label">Postes:</label>
                            <input type="number" min="0" max="500"
                                class="form-control border border-secondary" wire:model.defer="postes">
                        </div>



                        <div class="mb-3 col-3" data-tour="comissionamentoencerrar.conclusao">
                            <label for="inputPassword" class="col-sm-12 col-form-label">Conclusão:</label>
                            <select class="form-select border border-secondary" aria-label="Default select example"
                                wire:model="conclusion">
                                <option value="0" selected>Selecione</option>

                                <x-conclusion-options list="comissionamento" :current="$conclusion" />
                            </select>
                        </div>



                        <div class="mb-3">
                            <label for="inputPassword" class="col-sm-12 col-form-label">Informações: <span
                                    class="fw-bold"><i class="ri-file-copy-line copyButton" data-id="infoTextArea2"></i></span></label>
                            <textarea id="infoTextArea2" class="form-control border border-secondary" rows="8" wire:model.defer="info"></textarea>
                        </div>


                    </div>

                </div>
            </div>


            <x-ops.finish-steps :steps="$this->finishSteps" />

            <x-ops.finish-bar :steps="$this->finishSteps">
                <button class="btn btn-primary" wire:click.prevent="save_info">
                    <i class="ri-save-3-line"></i> SALVAR
                </button>
                <button class="btn btn-warning" wire:click.prevent="to_pause">
                    <i class="ri-pause-circle-line"></i> PAUSAR
                </button>
                <button class="btn btn-success"
                    wire:click.prevent="to_finish({{ $analise->production_id }})">
                    <i class="ri-check-double-line"></i> ENCERRAR
                </button>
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
</div>
