<?php

namespace App\Services\ProjectValidation;

use App\Models\{Note, Production, Service, User, ViabilityApproval};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Ações da Validação de projetos. Cada uma confere o perfil (gate) e age só sobre as obras que a tela do perfil mostra
 * (mesma consulta da lista), para que um id forjado no navegador não alcance obra fora do escopo.
 */
final class ProjectValidationActions
{
    /**
     * Assumir obras para validar. Responsável: sem PDF do projeto, abre retorno "ANEXAR PDF" ao Desenho
     * (com nova Production para o último desenhista, se houver). Obras já assumidas são ignoradas.
     *
     * @param array<int, int> $noteIds
     * @return int quantidade assumida
     */
    public function assume(ProjectValidationProfile $profile, User $user, array $noteIds): int
    {
        $this->authorize($profile, $user);

        $notes = ProjectValidationQuery::build(ProjectValidationQuery::PENDING, $profile, $user, ProjectValidationQuery::normalize(['ids' => $noteIds], $profile))
            ->whereDoesntHave('Approval')
            ->get();

        if ($notes->isEmpty()) {
            return 0;
        }

        $designId = null;

        if ($profile->createsPdfReclaimOnAssume()) {
            $designId = Service::where('service', 'Desenho')->value('uuid');

            if (!$designId) {
                throw new \RuntimeException('Serviço de Desenho não encontrado. Não é possível prosseguir com a atribuição.');
            }
        }

        DB::transaction(function () use ($notes, $user, $designId) {
            foreach ($notes as $note) {
                $approval = $note->Approval()->create([
                    'user_id'   => $user->id,
                    'status'    => $note->nstats,
                    'dt_status' => $note->dt_status,
                ]);

                if ($designId) {
                    $this->askForProjectPdf($note, $approval, $designId);
                }
            }
        });

        return $notes->count();
    }

    /**
     * Aprovar (liberar para contratação) obras em validação. Uma = "APROVADO INDIVIDUALMENTE", várias = "LIBERADO EM MASSA".
     *
     * @param array<int, int> $noteIds
     * @return int quantidade aprovada
     */
    public function approve(ProjectValidationProfile $profile, User $user, array $noteIds): int
    {
        $this->authorize($profile, $user);

        $notes = ProjectValidationQuery::build(ProjectValidationQuery::CONTROL, $profile, $user, ProjectValidationQuery::normalize(['ids' => $noteIds], $profile))
            ->with('Approval')
            ->get();

        if ($notes->isEmpty()) {
            return 0;
        }

        $reason = ($notes->count() > 1 ? 'LIBERADO EM MASSA POR ' : 'APROVADO INDIVIDUALMENTE POR ') . $user->name;

        DB::transaction(function () use ($notes, $reason) {
            foreach ($notes as $note) {
                $note->Approval?->update(['approved' => true, 'reason' => $reason, 'approved_at' => now()]);
            }
        });

        return $notes->count();
    }

    /** Remover a atribuição de uma obra em validação (só a Engenharia). Devolve a validação removida, ou null. */
    public function removeAttribution(ProjectValidationProfile $profile, User $user, int $noteId): ?ViabilityApproval
    {
        $this->authorize($profile, $user);

        if (!$profile->canRemoveAttribution()) {
            throw new AuthorizationException('Só a Engenharia remove a atribuição de uma validação.');
        }

        $approval = $this->approvalInControl($profile, $user, $noteId);

        $approval?->delete();

        return $approval;
    }

    /** Validação de uma obra visível no "Em validação" do perfil (para confirmar antes de agir). */
    public function approvalInControl(ProjectValidationProfile $profile, User $user, int $noteId): ?ViabilityApproval
    {
        $note = ProjectValidationQuery::build(ProjectValidationQuery::CONTROL, $profile, $user, ProjectValidationQuery::normalize(['ids' => [$noteId]], $profile))
            ->with('Approval.User:id,name')
            ->first();

        return $note?->Approval;
    }

    public function authorize(ProjectValidationProfile $profile, ?User $user): void
    {
        if (!$profile->allows($user)) {
            throw new AuthorizationException('Você não tem permissão para esta ação da validação de projetos.');
        }
    }

    /**
     * Sem arquivo "PROJETO…" na obra, pede ao Desenho o PDF por RI (módulo de Retorno Interno; regra do Responsável, igual ao legado).
     * O RI vai ao último desenhista ativo ou à fila do despachante. Pedido recusado pelo módulo (origem desligada, rota fechada)
     * não impede a atribuição: é só registrado no log.
     */
    private function askForProjectPdf(Note $note, ViabilityApproval $approval, string $designId): void
    {
        if ($note->Files()->where('file_name', 'like', 'PROJETO%')->exists()
            || app(\App\Services\InternalReturn\Contracts\InternalReturnQuery::class)->activeFor((int) $note->id, $designId)->isNotEmpty()) {
            return;
        }

        $last = Production::where('service_id', $designId)->where('note_id', $note->id)->where('completed', true)
            ->orderBy('completed_at', 'desc')->value('user_id');

        try {
            \App\Services\Viability\InternalReturn\ViabilityInternalReturn::forApproval(
                $approval,
                (int) $note->id,
                $designId,
                "Gentileza Anexar PDF.\n >> Enviado automaticamente pelo sistema <<",
                \App\Services\Viability\InternalReturn\ProjectAnalysisInternalReturnOrigin::KEY,
                User::query()->findOrFail($approval->user_id),
                'ANEXAR PDF',
                null,
                $last,
            );
        } catch (\App\Services\InternalReturn\Exceptions\InternalReturnException $e) {
            report($e);
        }
    }
}
