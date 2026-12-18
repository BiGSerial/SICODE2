<div>
    <x-show-loading />

    <div wire:ignore.self class="modal fade" id="modal_resp_viability" tabindex="-1" aria-labelledby="exampleModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content edp-bg-stategrey-50">
                <div class="modal-header edp-bg-sprucegreen-70 text-edp-verde">
                    <h4 class="modal-title fw-bold">VIABILIDADE</h4>
                </div>

                <div class="modal-body">
                    @if ($viability)
                        @php
                            $status = null;

                            $dueDate = \Carbon\Carbon::parse($viability->sended_at)->addDays($viability->getDays() + 7);
                            $today = \Carbon\Carbon::now();
                            $daysDifference = 0;

                            if ($dueDate) {
                                $daysDifference = (int) $today->diffInDays($dueDate, true);
                                if ($dueDate->isBefore($today)) {
                                    $daysDifference *= -1;
                                }

                                if ($daysDifference < 1) {
                                    $status = ['color' => 'text-bg-danger', 'info' => 'VENCIDO'];
                                } elseif ($daysDifference < 3) {
                                    $status = ['color' => 'text-bg-warning', 'info' => 'VENCENDO'];
                                } else {
                                    $status = ['color' => 'text-bg-success', 'info' => 'NO PRAZO'];
                                }
                            }

                            $color = 'grey';
                            $days = new \App\Helpers\DaysLeft($viability->Note);
                            $days_left = $days->getDaysLeft();
                            $count = 0;
                            $files = $viability->Note->Files ?? collect();
                            $groupedFiles = $files
                                ->groupBy(fn($file) => mb_strtoupper($file->service->service ?? 'OUTROS'))
                                ->sortKeys();
                            $modalScope = 'viab-' . $viability->id;

                            if ($viability->approved) {
                                $count++;
                                $color = 'green';
                            } elseif ($viability->rejected) {
                                $count++;
                                $color = 'red';
                            }

                            if (($viability->rejected || $viability->approved) && !$viability->completed) {
                                $status = ['color' => 'text-bg-primary', 'info' => 'EM AVALIAÇÃO'];
                            }
                        @endphp

                        <div class="row g-3">

                            {{-- INFORMAÇÕES GERAIS --}}
                            <div class="col-md-6">
                                <div class="card work-card h-100">
                                    <div class="card-header edp-bg-sprucegreen-70 text-edp-verde fw-bold py-2">
                                        INFORMAÇÕES GERAIS</div>
                                    <div class="card-body">
                                        <div class="work-info-grid">
                                            <div class="work-info-row">
                                                <span>NOTA/OV</span>
                                                <strong>{{ $viability->Note->note }}</strong>
                                            </div>
                                            <div class="work-info-row">
                                                <span>ORDENS</span>
                                                @php
                                                    $orders = $viability->Note->orders->reject(function ($order) {
                                                        return str_starts_with($order->statusSist, 'ENT') ||
                                                            str_starts_with($order->statusSist, 'ENC');
                                                    });
                                                @endphp
                                                <strong>
                                                    @forelse($orders as $order)
                                                        <span class="badge text-bg-light border me-1 mb-1">{{ $order->ordem }}</span>
                                                    @empty
                                                        ---
                                                    @endforelse
                                                </strong>
                                            </div>
                                            <div class="work-info-row">
                                                <span>CLIENTE</span>
                                                <strong>{{ mb_strtoupper($viability->Note->client) }}</strong>
                                            </div>
                                            <div class="work-info-row">
                                                <span>DESCRIÇÃO</span>
                                                <strong>{{ mb_strtoupper($viability->Note->material) }}</strong>
                                            </div>
                                            <div class="work-info-row">
                                                <span>RÚBRICA</span>
                                                <strong>{{ mb_strtoupper($viability->Note->rubrica) }}</strong>
                                            </div>
                                            <div class="work-info-row">
                                                <span>CRITICIDADE</span>
                                                <strong>{{ mb_strtoupper($viability->Note->txpriority) }}</strong>
                                            </div>
                                            <div class="work-info-row">
                                                <span>MUNICÍPIO</span>
                                                <strong>{{ mb_strtoupper($viability->Note->lexp) }}</strong>
                                            </div>
                                            <div class="work-info-row">
                                                <span>STATUS VIABILIDADE</span>
                                                <strong>
                                                @if ($viability->approved && !$viability->rejected)
                                                    <span class="text-success">APROVADO</span>
                                                @elseif (!$viability->approved && $viability->rejected)
                                                    <span class="text-danger">REJEITADO</span>
                                                @else
                                                    <span class="text-muted">DESCONHECIDO</span>
                                                @endif
                                                </strong>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- STATUS E DATAS --}}
                            <div class="col-md-6">
                                <div class="card work-card h-100">
                                    <div class="card-header edp-bg-sprucegreen-70 text-edp-verde fw-bold py-2">STATUS E
                                        DATAS</div>
                                    <div class="card-body p-3">
                                        <div class="work-info-grid">
                                            <div class="work-info-row">
                                                <span>VIABILIZADO EM</span>
                                                <strong>{{ $viability->returned_at?->format('d/m/Y H:i:s') }}</strong>
                                            </div>
                                            <div class="work-info-row">
                                                <span>PRAZO VIABILIDADE</span>
                                                <strong class="text-danger">{{ $dueDate ? $dueDate->format('d/m/Y') : '---' }}</strong>
                                            </div>
                                            <div class="work-info-row">
                                                <span>PRAZO DA OBRA</span>
                                                <strong class="text-primary">
                                                    @php
                                                        $daysLeft = new \App\Helpers\DaysLeft($viability->Note);
                                                    @endphp
                                                    {{ $daysLeft->getLastDate() }}
                                                </strong>
                                            </div>
                                            <div class="work-info-row">
                                                <span>STATUS</span>
                                                <strong>
                                                @php $st = \App\Custom\Viabilitiesstatus::status($viability->status); @endphp
                                                <span class="badge {{ $st->colorbg }}">{{ $st->status }}</span>
                                                </strong>
                                            </div>
                                            <div class="work-info-row">
                                                <span>CONTRATAÇÃO</span>
                                                <strong>
                                                @if ($viability->hired)
                                                    <span class="text-success">CONTRATADO</span>
                                                @else
                                                    <span class="text-danger">NÃO CONTRATADO</span>
                                                @endif
                                                </strong>
                                            </div>
                                            <div class="work-info-row">
                                                <span>CONTRATADO EM</span>
                                                <strong>{{ $viability->hired_at ? $viability->hired_at->format('d/m/Y H:i:s') : '---' }}</strong>
                                            </div>
                                            <div class="work-info-row">
                                                <span>PROGRAMADOR RESPONSÁVEL</span>
                                                <strong>
                                                @if ($viability->Engineer)
                                                    <span
                                                        class="fw-bold text-primary">{{ $viability->Engineer->name }}</span>
                                                    ({{ $viability->Engineer->email }})
                                                @endif
                                                </strong>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- RETORNO DA VIABILIDADE --}}
                            @if ($viability->Form)
                                <div class="col-md-6">
                                    <div class="card work-card h-100">
                                        <div class="card-header edp-bg-sprucegreen-70 text-edp-verde fw-bold py-2">
                                            RETORNO VIABILIDADE</div>
                                        <div class="card-body">
                                            <div class="work-info-grid work-info-grid-return">
                                                <div class="work-info-row">
                                                    <span>MOTIVO</span>
                                                    <strong>{{ $viability->Form->reason }}</strong>
                                                </div>
                                                <div class="work-info-row">
                                                    <span>IMPACTO</span>
                                                    <strong>{{ $viability->Form->changes * 10 }}%</strong>
                                                </div>
                                                <div class="work-info-row">
                                                    <span>RESPONSÁVEL</span>
                                                    <strong>{{ mb_strtoupper($viability->Form->responsible) }}</strong>
                                                </div>
                                                <div class="work-info-row work-info-row-full">
                                                    <span>DESCRIÇÃO</span>
                                                    <strong>{{ $viability->Form->description }}</strong>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif

                            {{-- COMENTÁRIOS --}}
                            @if ($viability->comments->isNotEmpty())
                                <div class="col-6">
                                    <div class="card work-card">
                                        <div class="card-header edp-bg-sprucegreen-70 text-edp-verde fw-bold py-2">
                                            COMENTÁRIOS VIABILIDADE</div>
                                        <div class="card-body">
                                            <ul class="list-group">
                                                @foreach ($viability->comments->sortByDesc('created_at') as $index => $comment)
                                                    <li
                                                        class="list-group-item d-flex justify-content-between align-items-start shadow mb-2">
                                                        <div class="ms-2 me-auto">
                                                            <div class="fw-bold mb-2 border-bottom border-success">
                                                                #{{ $viability->comments->count() - $index }}
                                                                {{ $comment->User->name }}
                                                            </div>
                                                            {!! $comment->message !!}
                                                        </div>
                                                        <span
                                                            class="badge bg-light text-dark">{{ date('d/m/Y H:i', strtotime($comment->created_at)) }}</span>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            @endif

                            {{-- ARQUIVOS ANEXADOS --}}
                            <div class="col-12">
                                <div class="card work-card">
                                    <div
                                        class="card-header py-2 my-0 edp-bg-sprucegreen-70 text-edp-verde d-flex align-items-center justify-content-between gap-2 flex-wrap">
                                        <h5 class="my-0 fw-bold">ARQUIVOS ANEXADOS</h5>
                                        @if ($files->isNotEmpty())
                                            <span class="badge text-bg-light">{{ $files->count() }} arquivo(s)</span>
                                        @endif
                                    </div>
                                    <div class="card-body">
                                        @if ($files->isNotEmpty())
                                            {{-- Arquivos no padrão (<x-ops.files>, docs/PADRAO_TELAS.md §9): um bloco por serviço, todos no mesmo
                                                 carrossel; a imagem abre por cima do modal e fechar o carrossel não fecha o modal. --}}
                                            <div class="work-files" x-data="{ service: 0 }">
                                                <ul class="nav nav-pills work-file-tabs" role="tablist">
                                                    @foreach ($groupedFiles as $serviceName => $group)
                                                        <li class="nav-item" role="presentation">
                                                            <button class="nav-link" type="button" role="tab"
                                                                :class="{ active: service === {{ $loop->index }} }"
                                                                :aria-selected="service === {{ $loop->index }}"
                                                                x-on:click="service = {{ $loop->index }}">
                                                                {{ $serviceName }}
                                                                <span class="badge rounded-pill text-bg-light ms-1">{{ $group->count() }}</span>
                                                            </button>
                                                        </li>
                                                    @endforeach
                                                </ul>

                                                @foreach ($groupedFiles as $serviceName => $group)
                                                    <div class="mt-3" role="tabpanel" x-show="service === {{ $loop->index }}"
                                                        wire:key="{{ $modalScope }}-files-{{ $loop->index }}">
                                                        <x-ops.files :files="$group->sortBy('file_name')->values()" :gallery="$modalScope . '-files'" />
                                                    </div>
                                                @endforeach
                                            </div>
                                        @else
                                            <div class="work-empty-state">
                                                <i class="ri-folder-open-line"></i>
                                                <strong>NENHUM ARQUIVO ANEXADO</strong>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            @if ($viability->tacit && $viability->files->isEmpty())
                                <div class="mb-3">
                                    @livewire('files.manager.create-viab-files', ['viability' => $viability, 'service' => 'VIABILIDADE'], key('files_forms'))
                                </div>
                            @endif

                            {{-- RESPONDER ATIVIDADE --}}
                            @if ($viability->treplica && $viability->status == 5)
                                <div class="col-12">
                                    <div class="card work-card">
                                        <div class="card-header edp-bg-sprucegreen-70 text-edp-verde fw-bold py-2">
                                            RESPONDER ATIVIDADE</div>
                                        <div class="card-body">
                                            <div class="row g-3">
                                                <div class="col-md-4">
                                                    <label class="form-label">Decisão</label>
                                                    <select class="form-select form-select-sm border border-secondary"
                                                        wire:model="decision">
                                                        @foreach (\App\Helpers\SelectOptions::getResponserOptions() as $options)
                                                            <option @once selected @endonce
                                                                value="{{ $options->value }}">{{ $options->info }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-md-8">
                                                    <label class="form-label">Texto Descritivo</label>
                                                    <textarea class="form-control border border-secondary" rows="3" wire:model="responser"></textarea>
                                                </div>
                                                <div class="d-flex justify-content-end mt-3">
                                                    <button class="btn btn-sm btn-danger"
                                                        wire:click="toResponser()">ENVIAR</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif

                        </div> {{-- /row --}}
                    @endif
                </div>

                @if ($viability?->tacit && $viability?->files->isEmpty())
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                        <button type="button" class="btn btn-primary" data-bs-dismiss="modal"
                            wire:click="$dispatchTo('files.manager.create-viab-files', 'saveFiles')">Salvar</button>
                    </div>
                @endif
            </div>
        </div>
    </div>

{{-- Livewire 3: um elemento raiz por componente; o que estava fora da raiz veio para dentro dela. --}}
<style>
        .work-card {
            border: 1px solid rgba(0, 0, 0, .08);
            border-radius: 8px;
            box-shadow: 0 2px 12px rgba(15, 23, 42, .06);
        }

        .work-info-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .65rem;
        }

        .work-info-grid-return {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .work-info-row-full {
            grid-column: 1 / -1;
        }

        .work-info-row {
            min-height: 64px;
            border: 1px solid #e9ecef;
            border-radius: 8px;
            background: #fbfbfc;
            padding: .65rem .75rem;
        }

        .work-info-row span {
            display: block;
            color: #6c757d;
            font-size: .72rem;
            font-weight: 700;
            letter-spacing: 0;
            text-transform: uppercase;
        }

        .work-info-row strong {
            display: block;
            margin-top: .25rem;
            color: #212529;
            overflow-wrap: anywhere;
            line-height: 1.25;
        }

        .work-file-tabs {
            gap: .5rem;
            border-bottom: 1px solid #e9ecef;
            padding-bottom: .75rem;
        }

        .work-file-tabs .nav-link {
            border: 1px solid #d9dee3;
            border-radius: 8px;
            color: #495057;
            font-weight: 700;
            max-width: 100%;
            overflow-wrap: anywhere;
        }

        .work-file-tabs .nav-link.active {
            background: #1f6f54;
            border-color: #1f6f54;
            color: #fff;
        }

        .work-empty-state {
            display: grid;
            place-items: center;
            min-height: 120px;
            border: 1px dashed #cfd6dd;
            border-radius: 8px;
            background: #fff;
            color: #6c757d;
            text-align: center;
            padding: 1rem;
        }

        .work-empty-state i {
            font-size: 2rem;
        }

        @media (max-width: 576px) {
            .work-info-grid {
                grid-template-columns: 1fr;
            }

            .work-info-grid-return {
                grid-template-columns: 1fr;
            }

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
