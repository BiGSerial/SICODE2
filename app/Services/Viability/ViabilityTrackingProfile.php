<?php

namespace App\Services\Viability;

/**
 * Perfil das telas de ACOMPANHAMENTO de viabilidade que o Responsável e a Engenharia dividem: "Histórico" e "Em tratativa".
 *
 * As duas telas têm uma base só (consulta, filtros, view); o que é de um perfil só mora AQUI e é decidido no servidor
 * (o `WithListFilters` descarta filtro que o perfil não declara; a ação confere a capacidade antes de agir).
 * O Responsável nunca recebe o que só a Engenharia tem: filtros Empreiteira e Responsável e o atalho de mês.
 */
final class ViabilityTrackingProfile
{
    public const RESPONSIBLE = 'responsible';

    public const ENGINEER = 'engineer';

    /** Capacidades por perfil (o que cada tela legada expunha, preservado). */
    private const CAPABILITIES = [
        self::RESPONSIBLE => [
            'filter_company'     => false, // Empreiteira: só Engenharia
            'filter_responsible' => false, // Responsável (engenheiro da viabilidade): só Engenharia
            'month'              => false, // atalho "mês de referência" no período do histórico: só Engenharia
            'open_treating'      => true,  // abrir a resposta de viabilidade já em tratativa (duplo clique legado): só Responsável
        ],
        self::ENGINEER => [
            'filter_company'     => true,
            'filter_responsible' => true,
            'month'              => true,
            'open_treating'      => false,
        ],
    ];

    /** Filtros de nota/localidade dos dois perfis (os da tela legada). */
    private const COMMON_FILTERS = ['rubrica', 'region', 'city'];

    public static function normalize(string $profile): string
    {
        return $profile === self::ENGINEER ? self::ENGINEER : self::RESPONSIBLE;
    }

    public static function allows(string $profile, string $capability): bool
    {
        return (bool) (self::CAPABILITIES[self::normalize($profile)][$capability] ?? false);
    }

    /** Gate que libera a tela (o mesmo `can:` das rotas). */
    public static function gate(string $profile): string
    {
        return self::normalize($profile);
    }

    /** Rótulo da área no hero ("Responsável · Viabilidade"). */
    public static function area(string $profile): string
    {
        return self::normalize($profile) === self::ENGINEER ? 'Engenharia' : 'Responsável';
    }

    /** Nome de rota da área do perfil (`responsible.viab_list` / `engineers.viab_list`). */
    public static function route(string $profile, string $name): string
    {
        return (self::normalize($profile) === self::ENGINEER ? 'engineers.' : 'responsible.') . $name;
    }

    /** Filtros da tela, na ordem de exibição. */
    public static function filterKeys(string $profile): array
    {
        return array_merge(
            self::allows($profile, 'filter_company') ? ['company'] : [],
            self::allows($profile, 'filter_responsible') ? ['responsible'] : [],
            self::COMMON_FILTERS,
        );
    }
}
