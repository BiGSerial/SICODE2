<?php

namespace App\Services\Survey;

use App\Models\{Analise, Production, SurveyNeCause, SurveyNeReason};
use Illuminate\Support\Collection;

/**
 * "Não executado (NE)" no encerramento do Levantamento (normal e da Qualidade).
 *
 * - NE = SIM abre o Motivo (catálogo `levantamento-ne`); se o motivo tem causas ativas, a Causa é obrigatória;
 *   e as informações adicionais passam a ser obrigatórias.
 * - NE = NAO limpa motivo e causa.
 * O flag NE fica na production; motivo e causa na analise. Grava o id (vínculo) e o nome (cópia): o relatório não muda se o admin renomear o item.
 */
class NotExecutedRules
{
    public const YES = 'SIM';

    public const NO = 'NAO';

    /** @return Collection<int, SurveyNeReason> motivos ativos com as causas ativas (relação `Causes`), na ordem do catálogo. */
    public function options(): Collection
    {
        return SurveyNeReason::query()->where('active', true)
            ->with(['Causes' => fn ($q) => $q->where('active', true)->orderBy('display_order')->orderBy('name')])
            ->orderBy('display_order')->orderBy('name')->get();
    }

    /** Causas ativas de um motivo (para o select dependente da tela). */
    public function causesOf(?int $reasonId): Collection
    {
        return $reasonId
            ? SurveyNeCause::query()->where('survey_ne_reason_id', $reasonId)->where('active', true)->orderBy('display_order')->orderBy('name')->get()
            : collect();
    }

    /**
     * @param  array{ne?: mixed, ne_reason_id?: mixed, ne_cause_id?: mixed, info?: mixed}  $data
     * @return array{ne: string, ne_reason_id: ?int, ne_cause_id: ?int, ne_reason: ?string, ne_cause: ?string}
     *
     * @throws NotExecutedException mensagem pronta para o usuário.
     */
    public function validate(array $data): array
    {
        $ne = (string) ($data['ne'] ?? '');

        if (!in_array($ne, [self::YES, self::NO], true)) {
            throw new NotExecutedException('Informe se o Levantamento foi Não executado (NE).');
        }

        if ($ne === self::NO) {
            return ['ne' => self::NO, 'ne_reason_id' => null, 'ne_cause_id' => null, 'ne_reason' => null, 'ne_cause' => null];
        }

        $reason = SurveyNeReason::query()->where('active', true)->find((int) ($data['ne_reason_id'] ?? 0));

        if (!$reason) {
            throw new NotExecutedException('Informe o motivo do Não executado.');
        }

        $cause     = null;
        $hasCauses = $this->causesOf($reason->id)->isNotEmpty();

        if ($hasCauses) {
            $cause = SurveyNeCause::query()->where('active', true)->where('survey_ne_reason_id', $reason->id)->find((int) ($data['ne_cause_id'] ?? 0));

            if (!$cause) {
                throw new NotExecutedException('Informe a causa do motivo "' . $reason->name . '".');
            }
        }

        if (trim((string) ($data['info'] ?? '')) === '') {
            throw new NotExecutedException('Descreva nas informações adicionais o motivo do Não executado.');
        }

        return ['ne' => self::YES, 'ne_reason_id' => $reason->id, 'ne_cause_id' => $cause?->id, 'ne_reason' => $reason->name, 'ne_cause' => $cause?->name];
    }

    /** Grava o NE normalizado (`validate()`) na production. */
    public function persist(Production $production, array $ne): void
    {
        $production->update(['not_executed' => $ne['ne'] === self::YES]);
        $this->analiseOf($production)->update(['ne_reason_id' => $ne['ne_reason_id'], 'ne_reason' => $ne['ne_reason'], 'ne_cause_id' => $ne['ne_cause_id'], 'ne_cause' => $ne['ne_cause']]);
    }

    /**
     * Rascunho (botão Salvar): guarda o que já foi escolhido, sem exigir motivo, causa nem informações.
     * A validação completa só vale no Encerrar.
     */
    public function draft(Production $production, array $data): void
    {
        $ne     = (string) ($data['ne'] ?? '');
        $reason = $ne === self::YES ? SurveyNeReason::query()->where('active', true)->find((int) ($data['ne_reason_id'] ?? 0)) : null;
        $cause  = $reason ? SurveyNeCause::query()->where('active', true)->where('survey_ne_reason_id', $reason->id)->find((int) ($data['ne_cause_id'] ?? 0)) : null;

        $production->update(['not_executed' => in_array($ne, [self::YES, self::NO], true) ? $ne === self::YES : null]);
        $this->analiseOf($production)->update(['ne_reason_id' => $reason?->id, 'ne_reason' => $reason?->name, 'ne_cause_id' => $cause?->id, 'ne_cause' => $cause?->name]);
    }

    private function analiseOf(Production $production): Analise
    {
        return Analise::query()->firstOrCreate(['production_id' => $production->id]);
    }

    /** Valor do select (`SIM`/`NAO`) a partir do que está gravado; vazio = ainda não respondido. */
    public static function choice(?Production $production): string
    {
        return match ($production?->not_executed) {
            true    => self::YES,
            false   => self::NO,
            default => '',
        };
    }

    /** Texto único para listas e Excel: "MOTIVO" ou "MOTIVO › CAUSA"; vazio quando não é NE. */
    public static function label(?Production $production): string
    {
        if (!$production?->not_executed) {
            return '';
        }

        $analise = $production->Analise;

        return trim($analise?->ne_reason . ($analise?->ne_cause ? ' › ' . $analise->ne_cause : ''));
    }
}
