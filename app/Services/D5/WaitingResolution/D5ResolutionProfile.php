<?php

namespace App\Services\D5\WaitingResolution;

use App\Services\D5\D5StageResolver;
use App\Services\Engineers\D5ConsultAnalytics;

/**
 * Perfil da lista "Notas D5 aguardando resolução" (Responsável e Engenharia usam a mesma tela).
 *
 * O que cada perfil vê e pode fazer é decidido AQUI, no servidor; a view e os métodos de ação só perguntam ao perfil.
 *  - Os dois perfis veem a MESMA tela: D5 de todas as etapas em aberto (fornecedor, fiscalização, medição; também as criadas
 *    pela fiscalização), sem as finalizadas; etapas com contagem, Rubrica, período por despacho/conclusão, colunas de acompanhamento
 *    (informe, ordens, retorno, carimbo de previsão, etapa, situação e responsável) e o histórico de status no selo.
 *  - Responsável (`responsible`): recortado pelas empresas do usuário (o superadm vê todas); sem Meta/Passivo e sem Excel.
 *  - Engenharia (`engineer`): sem recorte por empresa; Meta/Passivo e Excel. Com `consult` (Consulta geral D5) traz também o painel.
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

    /** Etapas (Fornecedor, Fiscalização, Medição e, na consulta, Finalizado), iguais para os dois perfis. */
    public function stages(): array
    {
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
        return true;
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

    /** Período por despacho, conclusão ou ambos (os dois perfis). */
    public function canChoosePeriodColumn(): bool
    {
        return true;
    }

    /** Filtros multi-seleção (`WithListFilters`), na ordem da tela. */
    public function filterDefinitions(): array
    {
        return ['company' => ['label' => 'Empreiteira'], 'rubrica' => ['label' => 'Rubrica'], 'city' => ['label' => 'Município']];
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
