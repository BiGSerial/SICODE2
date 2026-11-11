<?php

namespace App\Services\Survey;

use App\Helpers\SelectOptions;
use App\Services\Closure\CloseSteps;

/**
 * Etapas do encerramento do Levantamento: espelham as regras que o Encerrar valida
 * (`NotExecutedRules`, `SurveyInformRules`), para a barra "Próximo passo" e a validação nunca discordarem.
 */
class SurveyCloseSteps
{
    public function __construct(private readonly NotExecutedRules $notExecuted)
    {
    }

    /**
     * @param  array{postes?: mixed, doe?: mixed, ma?: mixed, conclusion?: mixed, ne?: mixed, ne_reason_id?: mixed, ne_cause_id?: mixed, info?: mixed, cadastro?: mixed, postes_c?: mixed, has_files?: bool}  $v
     * @return array<int, array<string, mixed>>
     */
    public function build(array $v): array
    {
        $ne        = (string) ($v['ne'] ?? '');
        $reasonId  = (int) ($v['ne_reason_id'] ?? 0);
        $hasCauses = $ne === NotExecutedRules::YES && $reasonId > 0 && $this->notExecuted->causesOf($reasonId)->isNotEmpty();
        $postes    = $v['postes'] ?? null;

        $steps = [
            CloseSteps::required('Postes', CloseSteps::filled($postes), 'Informe a quantidade de postes.', 'ri-lightbulb-flash-line'),
            CloseSteps::required('Depende de órgão externo', in_array($v['doe'] ?? '', collect(SelectOptions::getSurveyDoe())->pluck('value')->all(), true), 'Informe se depende de órgão externo.', 'ri-government-line'),
            CloseSteps::required('Interferência em vegetação', in_array($v['ma'] ?? '', collect(SelectOptions::getSurveyYesNo())->pluck('value')->all(), true), 'Informe se haverá interferência em vegetação.', 'ri-plant-line'),
            CloseSteps::required('Conclusão', CloseSteps::filled($v['conclusion'] ?? null), 'Selecione a conclusão do levantamento.', 'ri-checkbox-circle-line'),
            CloseSteps::required('Não executado (NE)', in_array($ne, [NotExecutedRules::YES, NotExecutedRules::NO], true), 'Informe se o levantamento foi Não executado (NE).', 'ri-forbid-line'),
        ];

        if ($ne === NotExecutedRules::YES) {
            $steps[] = CloseSteps::required('Motivo do NE', $reasonId > 0, 'Selecione o motivo do Não executado.', 'ri-error-warning-line');

            if ($hasCauses) {
                $steps[] = CloseSteps::required('Causa do NE', (int) ($v['ne_cause_id'] ?? 0) > 0, 'Selecione a causa do motivo.', 'ri-git-branch-line');
            }

            $steps[] = CloseSteps::required('Informações adicionais', CloseSteps::filled($v['info'] ?? null), 'Descreva o motivo nas informações adicionais.', 'ri-message-3-line');
        }

        if (filter_var($v['cadastro'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $steps[] = CloseSteps::required('Postes do cadastro', CloseSteps::filled($v['postes_c'] ?? null), 'Informe a quantidade de postes do cadastro.', 'ri-database-2-line');
        }

        $steps[] = CloseSteps::reminder('Arquivos', (bool) ($v['has_files'] ?? false), 'Revise se todos os arquivos foram anexados.', 'Lembrete: anexe os arquivos do levantamento antes de encerrar.', 'ri-attachment-2');

        if (CloseSteps::filled($postes) && (float) $postes === 0.0) {
            $steps[] = ['label' => 'Postes zerado', 'message' => 'Lembrete: a quantidade de postes está zerada.', 'icon' => 'ri-alert-line', 'required' => false, 'state' => 'warning'];
        }

        return CloseSteps::finish($steps);
    }
}
