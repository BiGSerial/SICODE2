<?php

namespace App\Services\D5\WaitingResolution;

use App\Services\D5\D5StageResolver;
use App\Services\Engineers\D5ConsultAnalytics;

/**
 * Perfil da lista "Notas D5 aguardando resolução" (Responsável e Engenharia usam a mesma tela).
 *
 * O que cada perfil vê e pode fazer é decidido AQUI, no servidor; a view e os métodos de ação só perguntam ao perfil.
 *  - Responsável (`responsible`): só as D5 que ainda estão com a empreiteira (visíveis à parceira e não concluídas), no escopo das
 *    empresas do usuário (o mesmo recorte do contador do menu). Busca, Tipo, Empreiteira, Município e período do despacho; ver a D5.
 *  - Engenharia (`engineer`): todas as D5 (também as criadas pela fiscalização), sem as finalizadas na tela "Aguardando resolução";
 *    além do que o Responsável tem: etapas, Meta/Passivo, Rubrica, período por despacho/conclusão, colunas de acompanhamento
 *    (informe, ordens, etapa, situação, responsável) e Excel. Com `consult` (Consulta geral D5) a tela traz também o painel analítico.
 */
final class D5ResolutionProfile
{
    public const RESPONSIBLE = 'responsible';

    public const ENGINEER = 'engineer';

    private function __construct(
        public readonly string $key,
        public readonly bool $hideFinalized,
        public readonly bool $consult,
    ) {
    }

    public static function responsible(): self
    {
        return new self(self::RESPONSIBLE, true, false);
    }

    /** `hideFinalized` = tela "Aguardando resolução" da Engenharia; sem ele é a Consulta geral D5 (painel + lista, com finalizadas). */
    public static function engineer(bool $hideFinalized): self
    {
        return new self(self::ENGINEER, $hideFinalized, !$hideFinalized);
    }

    public function isEngineer(): bool
    {
        return $this->key === self::ENGINEER;
    }

    /** Etapas (Fornecedor, Fiscalização, Medição e, na consulta, Finalizado). O Responsável só tem D5 com a empreiteira. */
    public function stages(): array
    {
        if (!$this->isEngineer()) {
            return [];
        }

        $stages = D5ConsultAnalytics::OPEN_STAGES;

        if (!$this->hideFinalized) {
            $stages[] = D5StageResolver::FINALIZED;
        }

        return $stages;
    }

    public function allowsStage(string $stage): bool
    {
        return in_array($stage, $this->stages(), true);
    }

    public function canExport(): bool
    {
        return $this->isEngineer();
    }

    /** Colunas de acompanhamento (informe, ordens, retorno, etapa, situação e responsável da etapa). */
    public function showsTracking(): bool
    {
        return $this->isEngineer();
    }

    /** Painel analítico (cartões e gráficos): só na Consulta geral D5. */
    public function showsDashboard(): bool
    {
        return $this->isEngineer() && $this->consult;
    }

    public function canFilterPassive(): bool
    {
        return $this->isEngineer();
    }

    /** Período por despacho, conclusão ou ambos (Engenharia). O Responsável filtra só pelo despacho. */
    public function canChoosePeriodColumn(): bool
    {
        return $this->isEngineer();
    }

    /** Filtros multi-seleção (`WithListFilters`), na ordem da tela. */
    public function filterDefinitions(): array
    {
        return $this->isEngineer()
            ? ['company' => ['label' => 'Empreiteira'], 'rubrica' => ['label' => 'Rubrica'], 'city' => ['label' => 'Município']]
            : ['company' => ['label' => 'Empreiteira'], 'city' => ['label' => 'Município']];
    }

    /** O Responsável só vê as D5 das empresas dele (o superadm vê todas); a Engenharia não tem recorte por empresa na tela. */
    public function scopesByCompany(): bool
    {
        return !$this->isEngineer();
    }

    /** Busca em massa: nota e D5; o Responsável também casa motivo, codificação e empreiteira (como a tela dele já fazia). */
    public function multiSearchesTexts(): bool
    {
        return !$this->isEngineer();
    }
}
