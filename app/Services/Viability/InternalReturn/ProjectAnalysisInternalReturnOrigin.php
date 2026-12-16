<?php

namespace App\Services\Viability\InternalReturn;

/** Origem "Análise de Projeto" do módulo de Retorno Interno. */
class ProjectAnalysisInternalReturnOrigin extends ViabilityInternalReturnOrigin
{
    public const KEY = 'project_analysis';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Análise de Projeto';
    }
}
