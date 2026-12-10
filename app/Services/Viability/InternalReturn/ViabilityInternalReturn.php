<?php

namespace App\Services\Viability\InternalReturn;

use App\Enum\InternalReturnStatus;
use App\Models\{User, Viability, ViabilityApproval};
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\{InternalReturnRef, RequestData};
use Illuminate\Support\Facades\DB;

/**
 * Pedido de RI das telas de viabilidade e de aprovação de projeto (Engenharia, Responsável, Análise de Projeto).
 * O RI é do módulo de Retorno Interno; aqui fica só o que é da viabilidade: o vínculo e o status "Criado RI" (11).
 */
class ViabilityInternalReturn
{
    public const STATUS_RI_CREATED     = 11;
    public const STATUS_RI_IN_PROGRESS = 12;
    public const STATUS_RI_ANSWERED    = 13;
    public const DEFAULT_CATEGORY      = 'RESOLUÇAO DE VIABILIDADE';

    public static function forViability(Viability $viability, string $serviceId, string $message, string $originKey, User $actor, ?string $category = self::DEFAULT_CATEGORY, ?int $subcategoryId = null): InternalReturnRef
    {
        return self::forViabilities(collect([$viability]), (int) $viability->note_id, $serviceId, $message, $originKey, $actor, $category, $subcategoryId);
    }

    /**
     * Um RI para a obra, ligado a todas as viabilidades dela: "Criado RI" (11) na fila do despachante ou
     * "Em resolução RI" (12) quando o módulo já despachou ao executor.
     *
     * @param iterable<int, Viability> $viabilities
     */
    public static function forViabilities(iterable $viabilities, int $noteId, string $serviceId, string $message, string $originKey, User $actor, ?string $category = self::DEFAULT_CATEGORY, ?int $subcategoryId = null, ?string $preferredExecutorId = null): InternalReturnRef
    {
        $viabilities = collect($viabilities);
        $ref         = self::request($noteId, $serviceId, $message, $originKey, $actor, $viabilities->first(), $category, $subcategoryId, $preferredExecutorId);
        $assigned    = app(InternalReturnQuery::class)->find($ref)?->effectiveStatus === InternalReturnStatus::ASSIGNED;

        foreach ($viabilities as $viability) {
            DB::table('reclaim_viability')->insertOrIgnore(['reclaim_id' => $ref->id, 'viability_id' => $viability->id, 'created_at' => now(), 'updated_at' => now()]);
            $viability->update(['status' => $assigned ? self::STATUS_RI_IN_PROGRESS : self::STATUS_RI_CREATED]);
        }

        return $ref;
    }

    public static function forApproval(ViabilityApproval $approval, int $noteId, string $serviceId, string $message, string $originKey, User $actor, ?string $category = null, ?int $subcategoryId = null, ?string $preferredExecutorId = null): InternalReturnRef
    {
        $ref = self::request($noteId, $serviceId, $message, $originKey, $actor, $approval, $category, $subcategoryId, $preferredExecutorId);

        DB::table('viability_approval_reclaim')->insertOrIgnore(['reclaim_id' => $ref->id, 'viability_approval_id' => $approval->id]);

        return $ref;
    }

    private static function request(int $noteId, string $serviceId, string $message, string $originKey, User $actor, $subject, ?string $category, ?int $subcategoryId, ?string $preferredExecutorId = null): InternalReturnRef
    {
        return app(InternalReturns::class)->request(new RequestData(
            noteId: $noteId,
            originKey: $originKey,
            requestedBy: $actor->id,
            destinationServiceId: $serviceId,
            message: trim($message) !== '' ? trim($message) : 'Retorno interno.',
            category: $category,
            subcategoryId: $subcategoryId,
            originSubject: $subject,
            preferredExecutorId: $preferredExecutorId,
        ));
    }

    /**
     * Sem arquivo "PROJETO…" na obra, pede ao Desenho o PDF por RI (Análise de Projeto). Usado ao assumir a validação e pela
     * aprovação tácita. Não repete se a obra já tem RI aberto no Desenho. Pedido recusado pelo módulo (origem desligada, rota
     * fechada) não interrompe quem chamou: é só registrado no log.
     */
    public static function askProjectPdf(ViabilityApproval $approval, string $designId): ?InternalReturnRef
    {
        $note = $approval->note ?? $approval->Note;

        if (!$note || $note->Files()->where('file_name', 'like', 'PROJETO%')->exists()
            || app(InternalReturnQuery::class)->activeFor((int) $note->id, $designId)->isNotEmpty()) {
            return null;
        }

        $last = \App\Models\Production::query()->where('service_id', $designId)->where('note_id', $note->id)->where('completed', true)
            ->orderByDesc('completed_at')->value('user_id');

        try {
            return self::forApproval($approval, (int) $note->id, $designId, "Gentileza Anexar PDF.\n >> Enviado automaticamente pelo sistema <<",
                ProjectAnalysisInternalReturnOrigin::KEY, User::query()->findOrFail($approval->user_id), 'ANEXAR PDF', null, $last ? (string) $last : null);
        } catch (\App\Services\InternalReturn\Exceptions\InternalReturnException $e) {
            report($e);

            return null;
        }
    }

    /** RI entregue: as viabilidades ligadas passam a "RI respondido" (13), como os formulários do destino faziam. */
    public static function markAnswered(int $reclaimId): void
    {
        $ids = DB::table('reclaim_viability')->where('reclaim_id', $reclaimId)->pluck('viability_id');

        if ($ids->isNotEmpty()) {
            Viability::query()->whereIn('id', $ids)->update(['status' => self::STATUS_RI_ANSWERED]);
        }
    }
}
