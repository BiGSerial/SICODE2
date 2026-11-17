<?php

namespace App\Services\HiringStatus\Rules;

use App\Models\Note;
use App\Services\HiringStatus\RuleInterface;
use App\Support\SicodeRules;

class NoApprovalRule implements RuleInterface
{
    /**
    * Esta regra se aplica quando a nota não possui um Approval.
    */
    public function supports(Note $note): bool
    {
        // Sem a etapa de Validação de Projetos na região (SP), a aprovação não define a posição da obra.
        if (!SicodeRules::projectValidationEnabled()) {
            return false;
        }

        if ($note->txpriority === 'Emergente') {
            return false;
        }

        return $note->approval === null;
    }

    /**
     * Monta os atributos para upsert de notas sem Approval.
     */
    public function handle(Note $note): array
    {
        return [
            'last_date'   => $note->dt_status,
            'position'    => 'PILHA PROGRAMADORES',
            'local'       => 'PILHA AGUARDANDO PARA APROVAÇÃO',
            'register'    => null,
            'responsible' => null,
            'tacit'       => false,
        ];
    }
}
