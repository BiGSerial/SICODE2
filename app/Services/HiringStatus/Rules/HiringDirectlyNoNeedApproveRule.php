<?php

namespace App\Services\HiringStatus\Rules;

use App\Models\Note;
use App\Services\HiringStatus\RuleInterface;
use App\Support\SicodeRules;
use Illuminate\Support\Str;

/**
 * Se viability approved e not hired → CONTRATANTE
 */
class HiringDirectlyNoNeedApproveRule implements RuleInterface
{
    public function supports(Note $note): bool
    {

        if (!$note->viabilities->isEmpty()) {
            return false;
        }

        if ($note->txpriority === 'Emergente') {
            return true;
        }

        // Sem a etapa de Validação de Projetos na região (SP), a obra no escopo e com ordem em aberto vai direto para a Contratação.
        return !SicodeRules::projectValidationEnabled()
            && FinishedOrNotNeedHiring::matchesOriginalFilter($note)
            && $note->orders->contains(fn ($order) => !Str::startsWith((string) $order->statusSist, ['ENTE', 'ENCE', 'CANC']));
    }

    public function handle(Note $note): array
    {
        return [
            'last_date'   => $note->dt_status,
            'position'    => 'CONTRATANTE',
            'local'       => 'CONTRATAÇÃO SEM NECESSIDADE DE APROVAÇÃO DE PROJETO',
            'register'    => null,
            'responsible' => null,
            'tacit'       => false,
        ];
    }
}
