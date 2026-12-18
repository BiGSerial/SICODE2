<?php

namespace App\Support\Finish;

/**
 * Formulários de encerramento com o passo a passo "Para encerrar" (docs/PADRAO_TELAS.md §9.1). Cada um: componente (trait
 * HasFinishSteps), view do formulário e chave do modal (`data-tour-modal="<chave>-encerrar"`, tutorial
 * TourRegistry::finishTour('<chave>', …)). Layout no padrão da Pré-análise: conteúdo em `.ops-finish-form` e
 * rodapé fixo <x-ops.finish-bar>. Formulário novo de encerramento entra aqui; os testes conferem o resto.
 */
final class FinishForms
{
    /** @var array<class-string, array{0: string, 1: string}> classe => [view sem .blade.php, chave] */
    public const FORMS = [
        \App\Http\Livewire\Services\Desenho\Forms\Analise::class        => ['livewire/services/desenho/forms/analise', 'desenho'],
        \App\Http\Livewire\Services\Payment\Forms\Jobform::class        => ['livewire/services/payment/forms/jobform', 'medicao'],
        \App\Http\Livewire\Services\Supervision\Forms\Jobform::class    => ['livewire/services/supervision/forms/jobform', 'fiscalizacao'],
        \App\Http\Livewire\Services\Analises\Forms\Analise::class       => ['livewire/services/analises/forms/analise', 'analises'],
        \App\Http\Livewire\Services\Analises_pre\Forms\Analise::class   => ['livewire/services/analises_pre/forms/analise', 'analises_pre'],
        \App\Http\Livewire\Services\Cadastro\Forms\Analise::class       => ['livewire/services/cadastro/forms/analise', 'cadastro'],
        \App\Http\Livewire\Services\Incorporation\Forms\Analise::class  => ['livewire/services/incorporation/forms/analise', 'incorporacao'],
        \App\Http\Livewire\Services\Reverse\Forms\Analise::class        => ['livewire/services/reverse/forms/analise', 'reversao'],
        \App\Http\Livewire\Services\Comission\Forms\Analise::class      => ['livewire/services/comission/forms/analise', 'comissionamento'],
        \App\Http\Livewire\Services\Levantamento\Forms\Analise::class   => ['livewire/services/levantamento/forms/analise', 'levantamento'],
        \App\Http\Livewire\Services\Publication\Forms\Jobform::class    => ['livewire/services/publication/forms/jobform', 'publicacao_job'],
        \App\Http\Livewire\Services\InternalReturn\Form::class          => ['livewire/services/internal-return/form', 'ri'],
        \App\Http\Livewire\Services\Desenho\Forms\QualityClosing::class => ['livewire/services/desenho/forms/quality-closing', 'qualidade'],
    ];

    /** Views compartilhadas que também trazem âncoras do tutorial de encerramento. */
    public const SHARED_VIEWS = ['components/ops/finish-steps', 'components/ops/finish-pending', 'components/ops/finish-bar'];

    public static function viewOfKey(string $key): ?string
    {
        foreach (self::FORMS as [$view, $formKey]) {
            if ($formKey === $key) {
                return $view;
            }
        }

        return null;
    }
}
