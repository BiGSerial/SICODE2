{{-- Entrega da ADS do fiscal (docs/ads/COMPONENTES_ADS.md). Obrigatória no 1º ciclo do informe final quando a conclusão aceita
     o informe; lida na hora e conferida contra o informe. Reenvio da parceira depois da entrega: ADS nova ou "Vale a mesma". --}}
<div class="card ads-delivery" data-tour="fiscalizacaoencerrar.ads">
    <div class="card-header justify-content-between">
        <span class="d-inline-flex align-items-center gap-2">
            <i class="ri-file-excel-2-line text-success"></i>
            Entrega da ADS <span class="close-required">*</span>
        </span>
        @switch($status)
            @case('ok')
                <x-ops.badge tone="green" icon="ri-check-line" label="Entregue" />
            @break
            @case('outdated')
                <x-ops.badge tone="amber" icon="ri-refresh-line" label="Parceira reenviou: decidir" />
            @break
            @case('correction')
                <x-ops.badge tone="amber" icon="ri-arrow-go-back-line" label="Medição pediu correção" />
            @break
            @default
                <x-ops.badge tone="red" icon="ri-time-line" label="Falta entregar" />
        @endswitch
    </div>
    <div class="card-body">
        <div class="ads-delivery__grid">
            <div class="ads-delivery__box">
                <div class="ads-delivery__label">ADS da parceira</div>
                @if ($partner)
                    <div class="ads-delivery__value">{{ $partner->File?->file_name ?? 'Versão ' . $partner->version }}</div>
                    <div class="ads-delivery__meta">
                        {{ $partner->items_count }} materiais · <x-ops.money :value="$partner->total_material" /> · lida em {{ $partner->created_at->format('d/m/Y H:i') }}
                    </div>
                @else
                    <div class="ads-delivery__meta">Ainda não lida no sistema. A comparação na Medição lê o arquivo do informe.</div>
                @endif
            </div>
            <div class="ads-delivery__box">
                <div class="ads-delivery__label">ADS da fiscalização</div>
                @if ($fiscal)
                    <div class="ads-delivery__value">{{ $fiscal->File?->file_name ?? 'Versão ' . $fiscal->version }}</div>
                    <div class="ads-delivery__meta">
                        {{ $fiscal->items_count }} materiais · <x-ops.money :value="$fiscal->total_material" /> ·
                        {{ $fiscal->ProcessedBy?->name ?? '—' }} em {{ $fiscal->created_at->format('d/m/Y H:i') }}
                    </div>
                @else
                    <div class="ads-delivery__meta">Nenhuma entregue neste informe.</div>
                @endif
            </div>
        </div>

        @if ($status === 'correction')
            <div class="close-alert-inline my-3">
                <i class="ri-arrow-go-back-line fs-5"></i>
                <div>
                    <div class="fw-bold mb-1">A Medição pediu correção da ADS (veja o pedido do RI).</div>
                    <p class="mb-0">Se você corrigiu valores, envie a ADS corrigida. Se a que você entregou está certa, marque "Vale a mesma" e justifique.</p>
                </div>
            </div>
        @elseif ($status === 'outdated')
            <div class="close-alert-inline my-3">
                <i class="ri-error-warning-line fs-5"></i>
                <div>
                    <div class="fw-bold mb-1">A parceira enviou uma ADS nova depois da sua entrega.</div>
                    <p class="mb-0">Se você corrigiu valores da empreiteira, envie a sua ADS de novo. Se a que você entregou continua sem diferença, marque "Vale a mesma" e justifique.</p>
                </div>
            </div>
        @endif

        <div class="ads-delivery__send">
            <x-ops.dropzone model="file" :files="$file" accept=".xlsx,.xlsm" tour="fiscalizacaoencerrar.adsenvio"
                hint="Planilha da ADS (.xlsx ou .xlsm, até 30 MB). Só a aba ADS é lida." />
            @error('file')
                <div class="close-help text-danger">{{ $message }}</div>
            @enderror
            <div class="d-flex flex-wrap gap-2 mt-2">
                <button type="button" class="btn btn-success" wire:click="deliver" wire:loading.attr="disabled" wire:target="deliver,file" @disabled(!$file)>
                    <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" wire:loading wire:target="deliver"></span>
                    <i class="ri-upload-cloud-2-line me-1" wire:loading.remove wire:target="deliver"></i>
                    {{ $fiscal ? 'Enviar ADS nova' : 'Entregar ADS' }}
                </button>
                @if (in_array($status, ['outdated', 'correction'], true))
                    <button type="button" class="btn btn-outline-secondary" wire:click="$toggle('showKeep')">
                        <i class="ri-check-double-line me-1"></i> Vale a mesma
                    </button>
                @endif
            </div>
        </div>

        @if (in_array($status, ['outdated', 'correction'], true) && $showKeep)
            <div class="ads-delivery__keep">
                <label class="form-label" for="ads-keep-reason">Por que a ADS que você entregou continua valendo? <span class="close-required">*</span></label>
                <textarea id="ads-keep-reason" rows="3" class="form-control @error('keepReason') is-invalid @enderror" wire:model.defer="keepReason"
                    placeholder="Mínimo de {{ $minKeep }} caracteres. Fica no histórico."></textarea>
                @error('keepReason')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
                <button type="button" class="btn btn-primary mt-2" wire:click="keep" wire:loading.attr="disabled" wire:target="keep">Confirmar "Vale a mesma"</button>
            </div>
        @endif
    </div>
</div>
