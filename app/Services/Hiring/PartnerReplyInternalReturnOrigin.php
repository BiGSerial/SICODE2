<?php

namespace App\Services\Hiring;

use App\Services\Viability\InternalReturn\ViabilityInternalReturnOrigin;

/**
 * Origem "Contestação da parceira" do módulo de Retorno Interno. Sem prazo de validação por padrão (decisão 10: a Contratação depende do
 * retorno para concluir a própria atividade).
 */
class PartnerReplyInternalReturnOrigin extends ViabilityInternalReturnOrigin
{
    public const KEY = 'partner_reply';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Contestação da parceira';
    }
}
