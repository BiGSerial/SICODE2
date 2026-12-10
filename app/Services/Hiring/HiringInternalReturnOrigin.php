<?php

namespace App\Services\Hiring;

use App\Services\Viability\InternalReturn\ViabilityInternalReturnOrigin;

/**
 * Origem "Contratação" do módulo de Retorno Interno. Sem prazo de validação por padrão (decisão 10: a Contratação depende do
 * retorno para concluir a própria atividade).
 */
class HiringInternalReturnOrigin extends ViabilityInternalReturnOrigin
{
    public const KEY = 'hiring';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Contratação';
    }
}
