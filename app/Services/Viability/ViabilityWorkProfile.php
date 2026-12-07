<?php

namespace App\Services\Viability;

/**
 * Perfis das telas internas de viabilidade (Responsável × Engenharia): "Em viabilidade" e "Aguardando liberação".
 * As duas telas são uma só por perfil; tudo o que muda entre eles é decidido AQUI, no servidor, nunca só na view:
 * o Responsável não ganha filtro, coluna ou ação que seja só da Engenharia.
 */
final class ViabilityWorkProfile
{
    public const RESPONSIBLE = 'responsible';

    public const ENGINEER = 'engineer';

    /** Filtros de localidade/nota comuns aos dois perfis. */
    private const COMMON_FILTERS = ['rubrica', 'region', 'regional', 'city'];

    public static function normalize(string $profile): string
    {
        return $profile === self::ENGINEER ? self::ENGINEER : self::RESPONSIBLE;
    }

    /** Gate que libera a tela para o perfil (o mesmo `can:` das rotas). */
    public static function gate(string $profile): string
    {
        return self::normalize($profile) === self::ENGINEER ? 'engineer' : 'responsible';
    }

    /** Rótulo da área no hero ("Responsável · Viabilidade"). */
    public static function area(string $profile): string
    {
        return self::normalize($profile) === self::ENGINEER ? 'Engenharia' : 'Responsável';
    }

    /**
     * Filtros de "Em viabilidade". Empreiteira e Responsável só existem na Engenharia (como na tela antiga);
     * o Responsável enxerga apenas a própria hierarquia e não escolhe empreiteira nem responsável.
     */
    public static function inProgressFilterKeys(string $profile): array
    {
        return self::normalize($profile) === self::ENGINEER
            ? array_merge(['company', 'responsible'], self::COMMON_FILTERS)
            : self::COMMON_FILTERS;
    }

    /** Filtros de "Aguardando liberação": Empreiteira já existia para os dois perfis. */
    public static function waitingFilterKeys(string $profile): array
    {
        return array_merge(['company'], self::COMMON_FILTERS);
    }

    /** Coluna "Responsável" (engenheiro da viabilidade) em "Em viabilidade": só na Engenharia. */
    public static function showsResponsibleColumn(string $profile): bool
    {
        return self::normalize($profile) === self::ENGINEER;
    }
}
