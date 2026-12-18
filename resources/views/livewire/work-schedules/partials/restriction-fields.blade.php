{{-- Responsabilidade, motivo e observação da restrição (RN08: só a equipe interna classifica). Usados ao reprogramar e ao confirmar a
     execução, na tela da obra e em "Enviadas à parceira". Parâmetros: $options (responsibilities, reasons) e $partialHint (opcional). --}}
@php
    $field = fn (string $name) => 'form.' . $name;
@endphp
                    <div class="col-md-4">
                        <label class="form-label" for="ws-resp">Responsabilidade{{ !empty($partialHint) ? ' (se parcial)' : '' }}</label>
                        <select id="ws-resp" class="form-select" wire:model.defer="form.restriction_responsibility">
                            <option value="">Escolha…</option>
                            @foreach ($options['responsibilities'] as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error($field('restriction_responsibility')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="ws-reason">Motivo da restrição</label>
                        <select id="ws-reason" class="form-select" wire:model.defer="form.restriction_reason_id">
                            <option value="">{{ $options['reasons']->isEmpty() ? 'Nenhum motivo cadastrado: descreva abaixo' : 'Escolha…' }}</option>
                            @foreach ($options['reasons'] as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        @error($field('restriction_reason_id')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="ws-rnote">Observação da restrição</label>
                        <textarea id="ws-rnote" rows="2" class="form-control" maxlength="2000" wire:model.defer="form.restriction_note"></textarea>
                        @error($field('restriction_note')) <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    </div>
