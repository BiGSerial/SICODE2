@props(['steps' => [], 'title' => 'Para encerrar'])

{{-- Passo a passo do encerramento (docs/PADRAO_TELAS.md §9.1). `steps` = $this->finishSteps (trait HasFinishSteps):
     verde = pronto, amarelo = falta, seta = a ação final. Fica no fim do formulário, perto do botão. --}}
@if (count($steps))
    <section id="para-encerrar" class="ops-finish-steps" data-tour="encerrar.passos" aria-label="{{ $title }}">
        <h2 class="ops-finish-steps-title">{{ $title }}</h2>
        <ol class="ops-finish-steps-list">
            @foreach ($steps as $step)
                <li @class(['ops-finish-step', 'is-ok' => $step->ok, 'is-final' => $step->final, 'is-pending' => $step->pending()])>
                    <i @class([
                        'ops-finish-step-icon',
                        'ri-checkbox-circle-fill' => $step->ok,
                        'ri-arrow-right-circle-line' => $step->final,
                        'ri-error-warning-line' => $step->pending(),
                    ]) aria-hidden="true"></i>
                    <div>
                        <div class="ops-finish-step-label">{{ $loop->iteration }}. {{ $step->label }}<span class="visually-hidden">{{ $step->ok ? ' (pronto)' : ($step->final ? '' : ' (falta)') }}</span></div>
                        @if ($step->hint !== '')
                            <div class="ops-finish-step-hint">{{ $step->hint }}</div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    </section>
@endif
