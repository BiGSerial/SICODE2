<?php

namespace App\Services\ProjectReview;

use App\Models\User;

/**
 * Escopo de contrato da Análise de Projeto: usuário de contrato só vê as produções das empresas dele (a própria e as vinculadas).
 * `null` = sem restrição; lista vazia = não vê nada.
 */
final class ProjectReviewScope
{
    /** @return array<int, int|string>|null */
    public static function companyIds(?User $user): ?array
    {
        if (!$user?->contract) {
            return null;
        }

        return collect([$user->company_id])
            ->merge($user->Companies()->pluck('companies.id'))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
