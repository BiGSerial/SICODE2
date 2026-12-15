<?php

namespace App\Http\Livewire\Concerns;

use App\Models\Subcategory;
use App\Services\InternalReturn\Support\RiCategoryCatalog;

/**
 * Categoria → subcategoria do RI pelo catálogo único (Administração → Catálogos → Categorias e motivos), em toda tela que pede RI.
 * Na view: <x-ri.category-picker :categories="$this->riCategories" :subcategories="$this->riSubcategories" />.
 * Só aparecem as categorias da atividade que recebe (riDestination()), marcadas no catálogo em "Vale para".
 * Ao pedir: [$category, $subcategoryId] = $this->riClassification(); valide com $this->riCategoryRules().
 */
trait PicksInternalReturnCategory
{
    public $riCategoryId = '';

    public $riSubcategoryId = '';

    public function getRiCategoriesProperty()
    {
        return RiCategoryCatalog::categoriesFor($this->riDestination());
    }

    public function getRiSubcategoriesProperty()
    {
        return RiCategoryCatalog::subcategoriesFor($this->riCategoryId, $this->riDestination());
    }

    /** Atividade que vai receber o RI (uuid): só as categorias dela aparecem. A tela com outro campo sobrescreve. */
    protected function riDestination(): ?string
    {
        foreach (['service_s', 'service'] as $field) {
            if (property_exists($this, $field) && is_string($this->{$field}) && $this->{$field} !== '') {
                return $this->{$field};
            }
        }

        return null;
    }

    /** Trocou o destino: a categoria que não vale para ele sai da escolha (hook do Livewire para o trait). */
    public function updatedPicksInternalReturnCategory(): void
    {
        if ($this->riCategoryId && !$this->riCategories->contains('id', (int) $this->riCategoryId)) {
            $this->resetRiCategory();
        }
    }

    public function updatedRiCategoryId(): void
    {
        $this->riSubcategoryId = '';
        $this->mirrorLegacyCategory();
    }

    public function updatedRiSubcategoryId(): void
    {
        $this->mirrorLegacyCategory();
    }

    /** Telas antigas validam e mostram `$category` (texto): ela passa a ser o nome da subcategoria escolhida. */
    private function mirrorLegacyCategory(): void
    {
        if (property_exists($this, 'category')) {
            $this->category = $this->riSubcategoryId ? (string) Subcategory::query()->whereKey($this->riSubcategoryId)->value('name') : null;
        }
    }

    /** @return array<string, string> */
    protected function riCategoryRules(): array
    {
        return [
            'riCategoryId'    => 'required|integer|exists:categories,id',
            'riSubcategoryId' => 'required|integer|exists:subcategories,id',
        ];
    }

    /** @return array<string, string> */
    protected function riCategoryMessages(): array
    {
        return [
            'riCategoryId.required'    => 'Escolha a categoria do RI.',
            'riSubcategoryId.required' => 'Escolha a subcategoria do RI.',
        ];
    }

    /** @return array{0: ?string, 1: ?int} nome da categoria e id da subcategoria escolhidas */
    protected function riClassification(): array
    {
        $sub = $this->riSubcategoryId ? Subcategory::query()->with('Category:id,name')->find($this->riSubcategoryId) : null;

        return [$sub?->Category?->name, $sub ? (int) $sub->id : null];
    }

    /** "Categoria · Subcategoria" escolhidas, para confirmações. */
    protected function riCategoryLabel(): string
    {
        [$category] = $this->riClassification();
        $sub        = $this->riSubcategoryId ? Subcategory::query()->whereKey($this->riSubcategoryId)->value('name') : null;

        return e(implode(' · ', array_filter([$category, $sub])));
    }

    /** A subcategoria escolhida exige arquivo (marca "Exige arquivo" do catálogo). */
    protected function riNeedsFile(): bool
    {
        return (bool) ($this->riSubcategoryId ? Subcategory::query()->whereKey($this->riSubcategoryId)->value('needFile') : false);
    }

    protected function resetRiCategory(): void
    {
        $this->riCategoryId    = '';
        $this->riSubcategoryId = '';
        $this->mirrorLegacyCategory();
    }
}
