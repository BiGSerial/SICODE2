@php
    use App\Custom\Viabilitiesstatus;
    use App\Custom\Notestatus;
    use App\Helpers\SelectOptions;
    use Carbon\Carbon;
    use App\Helpers\DaysLeft;

@endphp
<div>
    <x-show-loading />

    <div wire:ignore.self class="modal fade" id="rejectProject" tabindex="-1" aria-labelledby="rejectProjectLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-xl bg-edp-gray">
            @if ($note)
                @php
                    $attachedFiles = $note->files ?? collect();
                    $groupedFiles = $attachedFiles
                        ->groupBy(fn ($file) => mb_strtoupper($file->service->service ?? 'OUTROS'))
                        ->sortKeys();
                    $fileModalScope = 'reject-files-' . $note->id;
                @endphp
                <div class="modal-content">
                    <div class="modal-header edp-bg-sprucegreen-70 text-edp-verde">
                        <h5 class="modal-title" id="rejectProjectLabel">VALIDAR PROJETO DE {{ $note->note }}</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                            aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="container-fluid">
                            <div class="row">
                                <div class="col-md-6">
                                    <!-- Informações do Produto/Serviço Sendo Devolvido -->
                                    <div class="card mb-3">
                                        <div class="card-header edp-bg-sprucegreen-70 text-edp-verde">
                                            <h5 class="my-0 py-1 text-uppercase">Informações da Nota</h5>
                                        </div>
                                        <div class="card-body">
                                            <p class="py-0 my-0"><strong>Número da Nota:</strong> {{ $note->note }}
                                            </p>

                                            @php
                                                $orders = $note->orders
                                                    ->map(function ($order) {
                                                        return $order->ordem .
                                                            ' (' .
                                                            explode(' ', $order->statusSist)[0] .
                                                            ')';
                                                    })
                                                    ->toArray();
                                                $ordens = implode(', ', $orders);
                                            @endphp
                                            <p class="py-0 my-0"><strong>Ordens:</strong> <span
                                                    class="{{ strpos($ordens, 'ENT') !== false || strpos($ordens, 'ENCE') !== false ? 'text-danger' : '' }}">{{ $ordens }}</span>
                                            </p>
                                            <p class="py-0 my-0"><strong>Status:</strong> {{ $note->nstats }}</p>
                                            <p class="py-0 my-0"><strong>CentroTrabalho:</strong>
                                                {{ $note->centerjob }}</p>
                                            <p class="py-0 my-0"><strong>Material:</strong>
                                                {{ $note->material }}</p>
                                            <p class="py-0 my-0"><strong>Rubrica:</strong> {{ $note->rubrica }}</p>
                                            <p class="py-0 my-0"><strong>Municipio:</strong> {{ $note->lexp }}</p>
                                            <p class="py-0 my-0"><strong>Data Status:</strong> <span
                                                    class="fw-bold text-primary">{{ $note->dt_status->format('d/m/Y H:i') }}</span>
                                            </p>
                                            <p class="py-0 my-0"><strong>Tácito:</strong> <span
                                                    class="fw-bold text-danger">
                                                    {{ $note->approval?->tacit ? 'SIM' : 'NÃO' }}</span>
                                            </p>
                                            @php
                                                $businessDays = (int) $note->approval->created_at
                                                    ->startOfDay()
                                                    ->diffInDaysFiltered(function (Carbon $date) {
                                                        return $date->isWeekday(); // Segunda a sexta
                                                    }, now()->startOfDay(), true);

                                            @endphp
                                            <p class="py-0 my-0"><strong>Data em Validação:</strong>
                                                <span class="fw-bold text-primary">
                                                    {{ $note->approval?->created_at->format('d/m/Y H:i:s') }}</span>
                                                <span class="fw-bold text-danger">
                                                    ({{ $businessDays }} dias úteis)</span>
                                            </p>

                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">

                                    @if ($retornoInternos)
                                        @foreach ($retornoInternos as $reclaim)
                                            <div class="card">
                                                <h5
                                                    class="card-header py-1 my-0 edp-bg-sprucegreen-70 text-edp-verde d-flex justify-content-between align-items-center">
                                                    <span>RETORNO INTERNO</span>
                                                    @if (!$retornoInternos->last()->completed)
                                                        <button type="button" class="btn btn-sm btn-primary"
                                                            wire:click="preCancelReclaims">
                                                            Cancelar Rejeição
                                                        </button>
                                                    @endif
                                                </h5>
                                                <div class="table-responsive">
                                                    <table class="table table-sm table-condensed table-striped-columns">
                                                        <tbody>

                                                            <tr>
                                                                <td class="text-end fw-bold col-3">Serviço:</td>
                                                                <td class="col text-uppercase fw-bold">
                                                                    {{ $reclaim->service->service }}
                                                                </td>
                                                            </tr>
                                                            <tr>
                                                                <td class="text-end fw-bold col-3">Motivo:</td>
                                                                <td class="col">
                                                                    {{ $reclaim->category }}
                                                                </td>
                                                            </tr>
                                                            <tr>
                                                                <td class="text-end fw-bold col-3">Solicitação:</td>
                                                                <td class="col">
                                                                    @if ($reclaim->Comments->isNotEmpty())
                                                                        @foreach ($reclaim->Comments as $comment)
                                                                            <p class="my-1 py-0">
                                                                                {{ $comment->message }}
                                                                            </p>
                                                                        @endforeach
                                                                    @endif
                                                                </td>
                                                            </tr>
                                                            <tr>
                                                                <td class="text-end fw-bold col-3">Data Envio:</td>
                                                                <td class="col align-middle">
                                                                    <span class="fw-bold text-primary align-middle">
                                                                        {{ $reclaim->created_at->format('d/m/Y H:i') }}
                                                                    </span>

                                                                </td>
                                                            </tr>
                                                            @if ($reclaim->completed)
                                                                <tr>
                                                                    <td colspan="2"
                                                                        class="edp-bg-sprucegreen-70 text-edp-verde">
                                                                        RETORNO DE PRODUÇÃO
                                                                    </td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="text-end fw-bold col-3">Data Att:</td>
                                                                    <td class="col align-middle">
                                                                        @if ($reclaim->production)
                                                                            <span
                                                                                class="fw-bold text-primary">{{ $reclaim->Production->att_at?->format('d/m/Y H:i') }}</span>
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="text-end fw-bold col-3">Status:</td>
                                                                    <td class="col align-middle">
                                                                        @if ($reclaim->production)
                                                                            <span
                                                                                class="badge {{ Notestatus::status($reclaim->Production->status)->colorbg }}">{{ Notestatus::status($reclaim->Production->status)->status }}</span>
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="text-end fw-bold col-3">Data Conclusao:
                                                                    </td>
                                                                    <td class="col align-middle">
                                                                        @if ($reclaim->Production)
                                                                            <span
                                                                                class="fw-bold text-success">{{ $reclaim->Production->completed_at?->format('d/m/Y H:i') }}</span>
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="text-end fw-bold col-3">Resposta:</td>
                                                                    <td class="col align-middle">
                                                                        @if ($reclaim->production && $reclaim->production->analise)
                                                                            @php
                                                                                $texts = [];
                                                                                if (
                                                                                    $reclaim->Production->Analise->info
                                                                                ) {
                                                                                    $texts = explode(
                                                                                        "\n",
                                                                                        $reclaim->Production->Analise
                                                                                            ->info,
                                                                                    );
                                                                                }
                                                                            @endphp
                                                                            @foreach ($texts as $text)
                                                                                <p class="my-0 py-0 mx-2">
                                                                                    {{ $text }}
                                                                                </p>
                                                                            @endforeach
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                                <tr>
                                                                    <td class="text-end fw-bold col-3">Atendido Por:
                                                                    </td>
                                                                    <td class="col align-middle">
                                                                        @if ($reclaim->Production)
                                                                            <p class="my-1 py-0">
                                                                                {{ $reclaim->Production->User->name }}
                                                                            </p>
                                                                            <p class="my-1 py-0 text-primary">
                                                                                {{ $reclaim->Production->User->email }}
                                                                            </p>
                                                                        @endif
                                                                    </td>
                                                                </tr>
                                                            @endif
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        @endforeach

                                        @if ($retornoInternos->isNotEmpty())
                                            <div class="d-flex justify-content-between align-items-center my-2">
                                                <button type="button" class="btn btn-sm btn-secondary"
                                                    @if ($retornoInternos->onFirstPage()) disabled @else wire:click="previousPage" @endif>
                                                    Retroceder
                                                </button>
                                                <span>Página {{ $retornoInternos->currentPage() }} de
                                                    {{ $retornoInternos->lastPage() }}</span>
                                                <button type="button" class="btn btn-sm btn-secondary"
                                                    @if (!$retornoInternos->hasMorePages()) disabled @else wire:click="nextPage" @endif>
                                                    Avançar
                                                </button>

                                            </div>
                                        @endif
                                    @endif
                                </div>
                            </div>
                            <div class="col-12">

                                <div class="card  mb-3">
                                    <h5 class="card-header py-1 my-0 edp-bg-sprucegreen-70 text-edp-verde">ARQUIVOS
                                        ANEXADOS
                                    </h5>
                                    <div class="card-body py-2 px-3">
                                        @if ($attachedFiles->isNotEmpty())
                                            {{-- Arquivos no padrão (<x-ops.files>, docs/PADRAO_TELAS.md §9): um bloco por serviço, todos no mesmo
                                                 carrossel; a imagem abre por cima do modal e fechar o carrossel não fecha o modal. --}}
                                            <div class="reject-files" x-data="{ service: 0 }">
                                                <ul class="nav nav-pills gap-2 mb-3" role="tablist">
                                                    @foreach ($groupedFiles as $serviceName => $group)
                                                        <li class="nav-item" role="presentation">
                                                            <button class="nav-link py-1 px-3" type="button" role="tab"
                                                                :class="{ active: service === {{ $loop->index }} }"
                                                                :aria-selected="service === {{ $loop->index }}"
                                                                x-on:click="service = {{ $loop->index }}">
                                                                {{ $serviceName }}
                                                                <span class="badge text-bg-light ms-1">{{ $group->count() }}</span>
                                                            </button>
                                                        </li>
                                                    @endforeach
                                                </ul>

                                                @foreach ($groupedFiles as $serviceName => $group)
                                                    <div role="tabpanel" x-show="service === {{ $loop->index }}"
                                                        wire:key="{{ $fileModalScope }}-files-{{ $loop->index }}">
                                                        <x-ops.files :files="$group->sortBy('file_name')->values()" :gallery="$fileModalScope . '-files'" />
                                                    </div>
                                                @endforeach
                                            </div>
                                        @else
                                            <div class="reject-empty-files">
                                                <i class="ri-folder-open-line"></i>
                                                <span>Sem arquivos anexados.</span>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header edp-bg-sprucegreen-70 text-edp-verde">
                                        <h5 class="my-0 py-1">RESPONDER A ANALISE</h5>
                                    </div>
                                    <div class="card-body">
                                        @if (count($retornoInternos) && !$retornoInternos->last()->completed)
                                            <div class="card text-bg-danger">
                                                <div class="card-body">
                                                    <h4 class="text-center">ATENÇÃO</h4>
                                                    <p class="text-center">
                                                        Esta obra ainda aguarda retorno da <strong>Resolução
                                                            Interna</strong> enviado em:
                                                        <strong
                                                            class="text-warning">{{ $retornoInternos->last()->created_at->format('d/m/Y H:i') }}</strong>
                                                        para
                                                        <strong class="text-warning text-uppercase">
                                                            {{ $retornoInternos->last()->service->service }}</strong>
                                                        com o motivo de <strong
                                                            class="text-warning">{{ $retornoInternos->last()->category }}</strong>.
                                                        <br>
                                                        Aguarde ou prossiga se realmente considerar nescessário.
                                                    </p>
                                                </div>
                                            </div>
                                        @endif
                                        <div class="row">
                                            <div class="col-4">
                                                <label for="select1" class="form-label">Selecione uma Decisão:</label>
                                                <select class="form-select border-secondary" wire:model.live="decision">
                                                    <option selected value="">Selecione uma Opção</option>
                                                    <option value="APROVADO">Aprovado</option>
                                                    <option value="REPROVADO">Reprovado</option>
                                                </select>
                                                @error('decision')
                                                    <small class="text-danger">{{ $message }}</small>
                                                @enderror
                                            </div>
                                            @if ($decision == 'APROVADO')
                                                <div class="col-8">
                                                    <div class="card text-bg-danger">
                                                        <div class="card-body">
                                                            <p class="fw-bold py-2 text-center">
                                                                Ao Aprovar, essa obra estará disponível para
                                                                contratação,
                                                                não sendo mais possível reverter para analise
                                                            </p>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>

                            @if ($decision == 'REPROVADO')
                                <div class="row">
                                    <div class="col-md-6">
                                        @if ($production)
                                            <div class="card mb-3">
                                                <div class="card-header edp-bg-sprucegreen-70 text-edp-verde">
                                                    Retorno para {{ $production->service->service }}
                                                </div>
                                                <div class="card-body">
                                                    <p><strong>Usuário:</strong> {{ $production->User->name }}</p>
                                                    <p><strong>Data:</strong>
                                                        {{ $production->completed_at->format('d/m/Y H:i:s') }}</p>
                                                </div>
                                            </div>
                                        @else
                                            <div class="card mb-3">
                                                <div class="card-body">
                                                    <h5 class="text-center">NENHUM USUÁRIO ENCONTRADO</h5>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="col-md-6">
                                        <!-- Formulário de Devolução -->
                                        <x-ri.category-picker class="mb-3" :categories="$this->riCategories" :subcategories="$this->riSubcategories" />
                                        <div class="mb-3">
                                            <label for="categoriaDevolucao" class="form-label">Devolver para: <span
                                                    class="text-danger">*</span></label>
                                            <select class="form-select border border-secondary" id="service"
                                                wire:model.live="service">
                                                <option value="">Selecione...</option>
                                                @foreach ($serviceList as $tService)
                                                    <option value="{{ $tService->uuid }}">{{ $tService->service }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="mb-3">
                                            <label for="motivoDevolucao" class="form-label">Motivo Detalhado: <span
                                                    class="text-danger">*</span></label>
                                            <textarea class="form-control border border-secondary" id="motivoDevolucao" rows="5"
                                                wire:model="details" placeholder="Detalhar informação a atividade a ser feita."></textarea>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        @livewire('files.manager.create-gen-files', ['note' => $note, 'service' => 'REJEITAR'], key('files-note'))
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="button" class="btn btn-primary" wire:click.prevent="preReject">Enviar</button>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var rejectModal = document.getElementById('rejectProject');
            rejectModal.addEventListener('hidden.bs.modal', function(event) {
                livewire.emitTo('responsible.actions.reject-project', 'clearAll');
            });
        });
    </script>

{{-- Livewire 3: um elemento raiz por componente; o que estava fora da raiz veio para dentro dela. --}}
<style>
        .reject-empty-files {
            display: grid;
            place-items: center;
            min-height: 110px;
            border: 1px dashed #cfd6dd;
            border-radius: 8px;
            background: #fff;
            color: #6c757d;
            font-weight: 700;
            text-align: center;
        }

        .reject-empty-files i {
            font-size: 2rem;
        }
    </style>
</div>

@pushOnce('css')
    @endpushOnce

@pushOnce('script')
    <script>
        document.addEventListener('hidden.bs.modal', function() {
            if (document.querySelector('.modal.show')) {
                document.body.classList.add('modal-open');
            }
        });
    </script>
@endpushOnce
