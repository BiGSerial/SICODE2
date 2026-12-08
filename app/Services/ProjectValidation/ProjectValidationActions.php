<?php

namespace App\Services\ProjectValidation;

use App\Models\{Note, Production, Reclaim, Service, User, ViabilityApproval};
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

    /** Sem arquivo "PROJETO…" na obra, abre retorno ao Desenho pedindo o PDF (regra do Responsável, igual ao legado). */
    private function askForProjectPdf(Note $note, ViabilityApproval $approval, string $designId): void
    {
        if ($note->Files()->where('file_name', 'like', 'PROJETO%')->exists() || Reclaim::hasActiveForService($note->id, $designId)) {
            return;
        }

        // Já houve Desenho concluído: reabre para o mesmo desenhista e empresa.
        $last = Production::where('service_id', $designId)
            ->where('note_id', $note->id)
            ->where('completed', true)
            ->orderBy('completed_at', 'desc')
            ->first();

        $production = $last ? Production::create([
            'note_id'     => $note->id,
            'service_id'  => $designId,
            'completed'   => false,
            'd5'          => true,
            'att_at'      => now(),
            'att_by'      => $approval->user_id,
            'dispatch_at' => now(),
            'dispatch_by' => $approval->user_id,
            'user_id'     => $last->user_id,
            'company_id'  => $last->company_id,
            'status'      => 2,
            'dt_note'     => $note->dt_status,
            'dhstats'     => $note->dt_status,
            'status_note' => $note->nstats,
            'centroTrab'  => $note->centerjob,
        ]) : null;

        $reclaim = $approval->Reclaims()->create([
            'service_id'    => $designId,
            'note_id'       => $note->id,
            'production_id' => $production?->id,
            'category'      => 'ANEXAR PDF',
        ]);

        $reclaim->Comments()->create([
            'user_id' => $approval->user_id,
            'message' => "Gentileza Anexar PDF.\n >> Enviado automáticamente por System Admin <<",
        ]);
    }
}
