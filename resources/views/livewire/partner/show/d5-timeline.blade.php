{{-- D5 do informe: linha do tempo do fiscal (só as fiscalizações associadas à D5), aberta pelo selo em Obras informadas.
     Mesmo desenho da linha do tempo da obra na Contratação (`ops-tl`, resources/sass/ops/_timeline.scss). --}}
<div>
    @if ($report)
        @php
            $meta    = $state ? \App\Services\WorkReports\PartnerD5Pending::STATES[$state] : null;
            $eyebrow = 'Nota/OV ' . ($report->Note?->note ?? '—') . ($five?->note_d5 ? ' · D5 nº ' . $five->note_d5 : '');
        @endphp
        <x-ops.modal title="Linha do tempo da D5" :eyebrow="$eyebrow" close="close" size="modal-lg" tour="d5-linha-do-tempo">
            @if (!$five)
                <x-closure.empty-state icon="ri-file-warning-line" title="Este informe não tem D5" text="Quando o fiscal abrir uma pendência (D5), ela aparece aqui." />
            @else
                <div class="ops-modal-section" data-tour="d5linha.situacao">
                    <div>
                        <h6>Situação da pendência</h6>
                        <p>{{ $meta['hint'] }}</p>
                    </div>
                    <x-ops.badge :tone="$meta['tone']" :label="$meta['label']" />
                </div>

                <div data-tour="d5linha.eventos">
                    @if ($timeline->isEmpty())
                        <x-closure.empty-state icon="ri-history-line" title="Nenhuma etapa registrada" text="Ainda não há fiscalização associada a esta D5." />
                    @else
                        <ol class="ops-tl">
                            @foreach ($timeline as $step)
                                <li class="ops-tl-item">
                                    <span class="ops-tl-rail"><span class="ops-tl-node tone-{{ $step['tone'] }} {{ $step['motion'] }}"><i class="{{ $step['icon'] }}" aria-hidden="true"></i></span></span>
                                    <div class="ops-tl-body">
                                        <div class="ops-tl-head">
                                            <span class="d-inline-flex flex-wrap align-items-center gap-2">
                                                <strong>{{ $step['title'] }}</strong>
                                                @if ($step['badge'])
                                                    <x-ops.badge sm :tone="$step['badge']['tone']" :icon="$step['badge']['icon']" :label="$step['badge']['label']" />
                                                @endif
                                            </span>
                                            <time datetime="{{ $step['at']->toIso8601String() }}">{{ $step['at']->format('d/m/Y H:i') }}</time>
                                        </div>
                                        @if ($step['who'])<div class="ops-sub">{{ $step['who'] }}</div>@endif
                                        @if ($step['text'])<div class="ops-tl-text">{{ $step['text'] }}</div>@endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            @endif

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="close">Fechar</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
