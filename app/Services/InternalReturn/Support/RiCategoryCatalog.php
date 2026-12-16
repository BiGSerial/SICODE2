<?php

namespace App\Services\InternalReturn\Support;

use App\Models\{Category, Subcategory};
use Illuminate\Database\Eloquent\Collection;

/**
 * Categoria e subcategoria do RI pelo catálogo único (Administração → Catálogos → Categorias e motivos, tabelas `categories` e
 * `subcategories`). Os motivos antigos eram texto livre em `reclaims.category` (listas fixas do SelectOptions): LEGACY diz a que
 * categoria/subcategoria cada um corresponde. Usado pelo backfill (migration 2026_12_14_130000) e pelo módulo, que classifica
 * qualquer pedido que ainda chegue com o texto antigo.
 */
class RiCategoryCatalog
{
    /**
     * Texto antigo (maiúsculo) => [categoria, subcategoria, exige arquivo].
     *
     * @var array<string, array{0: string, 1: string, 2: bool}>
     */
    public const LEGACY = [
        'ANEXAR PDF'                  => ['PROJETO', 'ANEXAR PDF', true],
        'ANEXO PDF'                   => ['PROJETO', 'ANEXAR PDF', true],
        'ALTERAR PROJETO'             => ['PROJETO', 'ALTERAR PROJETO', true],
        'ALTERAR ORÇAMENTO'           => ['ORÇAMENTO', 'ALTERAR ORÇAMENTO', true],
        'ALTERAR PROJETO E ORÇAMENTO' => ['PROJETO E ORÇAMENTO', 'ALTERAR PROJETO E ORÇAMENTO', true],
        'LIBERAR EO'                  => ['LIBERAÇÃO', 'LIBERAR EO', false],
        'ANEXAR E LIBERAR'            => ['LIBERAÇÃO', 'ANEXAR PDF E LIBERAR EO', true],
        'RESOLUÇÃO DE VIABILIDADE'    => ['VIABILIDADE', 'RESOLUÇÃO DE VIABILIDADE', false],
        'RESOLUÇAO DE VIABILIDADE'    => ['VIABILIDADE', 'RESOLUÇÃO DE VIABILIDADE', false],
        'REFAZER LEVANTAMENTO'        => ['LEVANTAMENTO', 'REFAZER LEVANTAMENTO', true],
    ];

    /**
     * Motivo antigo (valor do SelectOptions::getReclaimsOptions/getRejectOptions) do RI, para a conclusão da D5 no Desenho/Publicação:
     * o texto antigo quando é um deles; senão, o que a subcategoria do catálogo representa. Null quando não há correspondência.
     */
    public static function legacyMotive(?string $category, ?string $subcategoryName): ?string
    {
        $text = mb_strtoupper(trim((string) $category));

        if (isset(self::LEGACY[$text])) {
            return $text === 'ANEXO PDF' ? 'ANEXAR PDF' : ($text === 'RESOLUÇAO DE VIABILIDADE' ? 'RESOLUÇÃO DE VIABILIDADE' : $text);
        }

        $sub = mb_strtoupper(trim((string) $subcategoryName));

        foreach (self::LEGACY as $legacy => [, $name]) {
            if ($name === $sub) {
                return $legacy;
            }
        }

        return null;
    }

    /** Subcategoria do catálogo que corresponde ao texto antigo, criando categoria/subcategoria se faltarem; null se o texto não é conhecido. */
    public static function subcategoryForLegacy(?string $text, bool $create = true): ?Subcategory
    {
        $key = mb_strtoupper(trim((string) $text));

        if (!isset(self::LEGACY[$key])) {
            return null;
        }

        [$categoryName, $subName, $needFile] = self::LEGACY[$key];

        $category = Category::query()->where('name', $categoryName)->first()
            ?? ($create ? Category::query()->create(['name' => $categoryName]) : null);

        if (!$category) {
            return null;
        }

        return Subcategory::query()->where('category_id', $category->id)->where('name', $subName)->first()
            ?? ($create ? Subcategory::query()->create(['category_id' => $category->id, 'name' => $subName, 'needFile' => $needFile]) : null);
    }

    /**
     * Categoria (nome) e subcategoria (id) para gravar no RI: a subcategoria escolhida manda; sem ela, o texto antigo é traduzido.
     *
     * @return array{0: ?string, 1: ?int}
     */
    public static function resolve(?string $category, ?int $subcategoryId): array
    {
        if ($subcategoryId && ($sub = Subcategory::query()->with('Category:id,name')->find($subcategoryId))) {
            return [$sub->Category?->name ?? $category, (int) $sub->id];
        }

        if ($sub = self::subcategoryForLegacy($category, create: false)) {
            return [$category, (int) $sub->id]; // texto antigo fica (as conclusões da D5 ainda o usam), ligado à subcategoria
        }

        return [$category, null];
    }

    /** Categorias que a origem pode escolher ao devolver para a atividade (sem destino escolhido, nenhuma). */
    public static function categoriesFor(?string $serviceId): Collection
    {
        return $serviceId
            ? Category::query()->whereHas('Subcategories')->forActivity($serviceId)->orderBy('name')->get(['id', 'name'])
            : new Collection();
    }

    public static function subcategoriesFor(int|string|null $categoryId, ?string $serviceId): Collection
    {
        return $categoryId && $serviceId
            ? Subcategory::query()->where('category_id', $categoryId)->whereHas('Category', fn ($q) => $q->forActivity($serviceId))
                ->orderBy('name')->get(['id', 'category_id', 'name', 'needFile'])
            : new Collection();
    }

    public static function validFor(int $subcategoryId, string $serviceId): bool
    {
        return Subcategory::query()->whereKey($subcategoryId)->whereHas('Category', fn ($q) => $q->forActivity($serviceId))->exists();
    }
}
