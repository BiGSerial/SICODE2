<?php

namespace App\Services\Quality;

use App\Helpers\SelectOptions;
use App\Models\{Analise, Note, Production};
use App\Services\Survey\{NotExecutedException, NotExecutedRules};
use App\Support\Errors\ErrorCode;

/**
 * Informe de encerramento do LEVANTAMENTO (1º ciclo), com os mesmos campos e opções do encerramento normal
 * (Services\Levantamento\Forms\Analise): postes, DOE, interferência em vegetação, conclusão, Não executado (NE, com motivo e causa), cadastro e informações.
 */
class SurveyInformRules
{
    public function __construct(private readonly NotExecutedRules $notExecuted)
    {
    }

    /** @return array<string, mixed> informe normalizado; lança QualityWorkflowException se inválido. */
    public function validate(array $data): array
    {
        $conclusions = collect(SelectOptions::getSurveyConclusions())->pluck('value')->all();
        $conclusion  = trim((string) ($data['conclusion'] ?? ''));

        if (!in_array($conclusion, $conclusions, true)) {
            throw QualityWorkflowException::of(ErrorCode::QualitySurveyInformIncomplete, 'Informe a conclusão do Levantamento.');
        }

        $postes = $data['postes'] ?? null;

        if (!is_numeric($postes) || (int) $postes < 0 || (int) $postes > 500) {
            throw QualityWorkflowException::of(ErrorCode::QualitySurveyInformIncomplete, 'Informe a quantidade de postes (0 a 500).');
        }

        if (!in_array($data['doe'] ?? '', collect(SelectOptions::getSurveyDoe())->pluck('value')->all(), true)) {
            throw QualityWorkflowException::of(ErrorCode::QualitySurveyInformIncomplete, 'Informe se depende de órgão externo.');
        }

        if (!in_array($data['ma'] ?? '', collect(SelectOptions::getSurveyYesNo())->pluck('value')->all(), true)) {
            throw QualityWorkflowException::of(ErrorCode::QualitySurveyInformIncomplete, 'Informe se haverá interferência em vegetação.');
        }

        $info = trim((string) ($data['info'] ?? '')) ?: null;

        try {
            $ne = $this->notExecuted->validate($data);
        } catch (NotExecutedException $e) {
            throw QualityWorkflowException::of(ErrorCode::QualitySurveyInformIncomplete, $e->getMessage());
        }

        $cadastro = filter_var($data['cadastro'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $postesC  = $cadastro ? ($data['postes_c'] ?? null) : 0;

        if ($cadastro && (!is_numeric($postesC) || (int) $postesC < 0 || (int) $postesC > 500)) {
            throw QualityWorkflowException::of(ErrorCode::QualitySurveyInformIncomplete, 'Informe a quantidade de postes do cadastro (0 a 500).');
        }

        return [
            'conclusion' => $conclusion, 'postes' => (int) $postes, 'doe' => $data['doe'], 'ma' => $data['ma'],
            'cadastro'   => $cadastro, 'postes_c' => (int) $postesC, 'info' => $info,
        ] + $ne;
    }

    /** Grava o informe na análise e na atividade, como o encerramento normal faz ao salvar/encerrar. */
    public function persist(Production $production, array $inform): void
    {
        $analise = Analise::query()->firstOrCreate(['production_id' => $production->id]);
        $analise->update(['conclusion' => $inform['conclusion'], 'info' => $inform['info'], 'doe' => $inform['doe'], 'postes' => $inform['postes']]);
        $production->update(['postes_u' => $inform['postes'], 'cadastro' => $inform['cadastro'], 'postes_c' => $inform['postes_c'], 'ma' => $inform['ma'] === 'SIM']);
        $this->notExecuted->persist($production, $inform);
    }

    /** Efeito na Nota no encerramento do Levantamento (normal: doe, ma, postes). */
    public function applyToNote(Note $note, array $inform): void
    {
        $note->update(['doe' => $inform['doe'] === 'SIM', 'ma' => $inform['ma'] === 'SIM', 'postes' => $inform['postes']]);
    }
}
