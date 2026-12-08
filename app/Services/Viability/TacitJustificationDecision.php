<?php

namespace App\Services\Viability;

use App\Models\{User, Viability};
use Illuminate\Support\Facades\DB;

/**
 * Decisão sobre a justificativa de ADS tácita da parceira (Avaliação de justificativas, Responsável e Engenharia).
 * Mesma gravação da tela legada (`responsible.actions.tacit-justify`): quem decidiu, o texto, quando e o resultado.
 * Deferir = acatar a justificativa (sem penalidade); indeferir = aplicar as penalidades do contrato.
 */
final class TacitJustificationDecision
{
    /** Grava a decisão na justificativa pendente; false quando não há justificativa pendente (já decidida por outra pessoa). */
    public function decide(Viability $viability, User $user, bool $granted, string $response): bool
    {
        return DB::transaction(function () use ($viability, $user, $granted, $response) {
            $justification = $viability->Justification()
                ->where('granted', false)
                ->where('dismissed', false)
                ->orderByDesc('justified_at')
                ->lockForUpdate()
                ->first();

            if (!$justification) {
                return false;
            }

            return $justification->update([
                'responsible_id' => $user->id,
                'response'       => $response,
                'answered_at'    => now(),
                'granted'        => $granted,
                'dismissed'      => !$granted,
            ]);
        });
    }
}
