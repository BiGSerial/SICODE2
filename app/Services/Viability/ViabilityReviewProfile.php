<?php

namespace App\Services\Viability;

use InvalidArgumentException;

/**
 * Perfil das telas "Avaliação de justificativas" (ADS tácita) e "Retorno interno" da viabilidade, que o Responsável e a
 * Engenharia dividem (mesma base, mesma view). O que difere entre os perfis mora AQUI e é decidido no servidor: o
 * componente descarta filtro que o perfil não tem e confere a capacidade dentro de cada ação, não só ao desenhar o botão.
 *
 * Estado preservado das telas legadas:
 *  - Deferir/indeferir a justificativa: os dois perfis (as duas telas abriam o mesmo `responsible.actions.tacit-justify`).
 *  - Responder o retorno interno: os dois perfis (as duas telas abriam o mesmo `responsible.actions.return-intern-response`).
 *  - Filtros Empreiteira e Responsável no retorno interno: só a Engenharia.
 *  - Recorte do retorno interno: Responsável = status 13 ("Concluído RI"); Engenharia = viabilidade ainda não concluída.
 *  - Arquivos da justificativa: Responsável vê os da Nota; Engenharia, os anexados à viabilidade.
 */
final class ViabilityReviewProfile
{
    public const RESPONSIBLE = 'responsible';

    public const ENGINEER = 'engineer';

    /** Status da viabilidade "Concluído RI" (`App\Custom\Viabilitiesstatus`). */
    public const STATUS_RI_CONCLUDED = 13;

    private const CAPABILITIES = [
        self::RESPONSIBLE => [
            'decide_justification'  => true,
            'respond_intern_return' => true,
            'export'                => true,
            'filter_company'        => false,
            'filter_responsible'    => false,
        ],
        self::ENGINEER => [
            'decide_justification'  => true,
            'respond_intern_return' => true,
            'export'                => true,
            'filter_company'        => true,
            'filter_responsible'    => true,
        ],
    ];

    private function __construct(public readonly string $key)
    {
    }

    public static function for(string $key): self
    {
        if (!isset(self::CAPABILITIES[$key])) {
            throw new InvalidArgumentException("Perfil de avaliação de viabilidade desconhecido: {$key}");
        }

        return new self($key);
    }

    public function allows(string $capability): bool
    {
        return (bool) (self::CAPABILITIES[$this->key][$capability] ?? false);
    }

    /** Gate do perfil (as rotas já usam `can:responsible` / `can:engineer`; o componente confere de novo a cada ação). */
    public function gate(): string
    {
        return $this->key;
    }

    public function isEngineer(): bool
    {
        return $this->key === self::ENGINEER;
    }

    /** Rótulo da área no hero e no Excel. */
    public function label(): string
    {
        return $this->isEngineer() ? 'Engenharia' : 'Responsável';
    }

    /** De onde vêm os arquivos mostrados na Avaliação de justificativas: `note` (Nota) ou `viability` (anexos da viabilidade). */
    public function justificationFiles(): string
    {
        return $this->isEngineer() ? 'viability' : 'note';
    }
}
