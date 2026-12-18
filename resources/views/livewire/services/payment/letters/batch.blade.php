{{-- Cartas de pagamento em lote (docs/pagamento/CARTA_DE_PAGAMENTO.md): envio → resumo. Regra em PaymentLetterBatch. --}}
<div>
    @if ($open)
        <x-ops.modal title="Cartas de pagamento em lote" eyebrow="Medição · sua pilha" close="close" size="modal-xl" tour="cartas-lote">
            @if ($results === [])
                <div class="ops-modal-section" data-tour="cartaslote.tipo">
                    <div>
                        <h6>O lote é de</h6>
                        <p>Só entra a medição do mesmo tipo que está na sua pilha.</p>
                    </div>
                    <div class="ops-segmented" role="radiogroup" aria-label="Tipo do lote">
                        <input type="radio" class="btn-check" id="lote-final" value="final" wire:model.live="kind">
                        <label class="ops-segmented-item" for="lote-final">Informes finais</label>
                        <input type="radio" class="btn-check" id="lote-parcial" value="partial" wire:model.live="kind">
                        <label class="ops-segmented-item" for="lote-parcial">Informes parciais</label>
                    </div>
                </div>

                <div class="ops-modal-box mt-3" data-tour="cartaslote.nome">
                    <p class="m-0">
                        <i class="ri-information-line text-primary" aria-hidden="true"></i>
                        Cada arquivo acha a obra pelo nome: <strong>ORDEM - CENTRO DE TRABALHO - NOTA/OV</strong> (ex.: <code>{{ $example }}</code>).
                        A ordem acha a obra na sua pilha e a Nota/OV confere. A carta fica guardada e só vai para a parceira quando você encerrar a medição.
                    </p>
                </div>

                <div class="mt-3" data-tour="cartaslote.arquivos">
                    <x-ops.dropzone model="files" :files="$files" multiple accept=".pdf,.jpg,.jpeg,.png"
                        :hint="'PDF, JPG ou PNG, até 20 MB cada · até ' . \App\Services\Payment\Letters\PaymentLetterBatch::MAX_FILES . ' por lote'" />
                    @error('files') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                    @error('files.*') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                </div>
            @else
                <div class="row g-3" data-tour="cartaslote.resumo">
                    <div class="col-md-4">
                        <x-home.hero-card class="is-compact h-100" tone="blue" icon="ri-file-list-3-line" label="Arquivos no lote" :value="count($results)" :note="$kind === 'partial' ? 'Informes parciais' : 'Informes finais'" />
                    </div>
                    <div class="col-md-4">
                        <x-home.hero-card class="is-compact h-100" tone="green" icon="ri-checkbox-circle-line" label="Associadas" :value="$ok->count()" note="Vão para a parceira no encerramento" />
                    </div>
                    <div class="col-md-4">
                        <x-home.hero-card class="is-compact h-100" :tone="$failed->isEmpty() ? 'green' : 'red'" :icon="$failed->isEmpty() ? 'ri-check-double-line' : 'ri-error-warning-line'" label="Não associadas" :value="$failed->count()" :note="$failed->isEmpty() ? 'Todas entraram' : 'Corrija e envie de novo'" />
                    </div>
                </div>

                @if ($failed->isNotEmpty())
                    <h6 class="mp-section-title mt-4">Não associadas</h6>
                    <div class="ops-table-wrap ops-modal-scroll" data-tour="cartaslote.falhas">
                        <table class="table ops-table">
                            <colgroup>
                                <col style="width: 320px">
                                <col style="width: 220px">
                                <col>
                            </colgroup>
                            <thead>
                                <tr>
                                    <th class="is-left">Arquivo</th>
                                    <th class="is-left">Situação</th>
                                    <th class="is-left">Motivo</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($failed as $r)
                                    @php [$label, $tone, $icon] = $labels[$r['status']]; @endphp
                                    <tr wire:key="lote-falha-{{ $loop->index }}">
                                        <td class="is-left text-truncate" title="{{ $r['file'] }}">{{ $r['file'] }}</td>
                                        <td class="is-left"><x-ops.badge :tone="$tone" :icon="$icon" :label="$label" sm /></td>
                                        <td class="is-left">{{ $r['message'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if ($ok->isNotEmpty())
                    <h6 class="mp-section-title mt-4">Associadas</h6>
                    <div class="ops-table-wrap ops-modal-scroll">
                        <table class="table ops-table">
                            <colgroup>
                                <col style="width: 320px">
                                <col style="width: 140px">
                                <col style="width: 130px">
                                <col style="width: 220px">
                                <col>
                            </colgroup>
                            <thead>
                                <tr>
                                    <th class="is-left">Arquivo</th>
                                    <th>Ordem</th>
                                    <th>Nota/OV</th>
                                    <th class="is-left">Situação</th>
                                    <th class="is-left">Detalhe</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($ok as $r)
                                    @php [$label, $tone, $icon] = $labels[$r['status']]; @endphp
                                    <tr wire:key="lote-ok-{{ $loop->index }}">
                                        <td class="is-left text-truncate" title="{{ $r['file'] }}">{{ $r['file'] }}</td>
                                        <td>{{ $r['order'] }}</td>
                                        <td><x-ops.note :note="$r['note']" /></td>
                                        <td class="is-left"><x-ops.badge :tone="$tone" :icon="$icon" :label="$label" sm /></td>
                                        <td class="is-left small text-muted">{{ $r['message'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif

            <x-slot name="footer">
                @if ($results === [])
                    <button type="button" class="btn btn-light" wire:click="close">Cancelar</button>
                    <button type="button" class="btn btn-primary" wire:click="attach" wire:loading.attr="disabled" wire:target="attach,files" @disabled(empty($files)) data-tour="cartaslote.associar">
                        <span wire:loading.remove wire:target="attach"><i class="ri-links-line" aria-hidden="true"></i> Associar {{ count($files) ?: '' }} {{ count($files) === 1 ? 'carta' : 'cartas' }}</span>
                        <span wire:loading wire:target="attach"><i class="ri-loader-4-line" aria-hidden="true"></i> Associando…</span>
                    </button>
                @else
                    <button type="button" class="btn btn-light" wire:click="again"><i class="ri-upload-cloud-2-line" aria-hidden="true"></i> Enviar outro lote</button>
                    <button type="button" class="btn btn-primary" wire:click="close">Concluir</button>
                @endif
            </x-slot>
        </x-ops.modal>
    @endif
</div>
