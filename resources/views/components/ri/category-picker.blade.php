@props(['categories', 'subcategories', 'cols' => 'col-md-6'])

{{-- Categoria → subcategoria do RI pelo catálogo (trait PicksInternalReturnCategory). Subcategoria com "Exige arquivo" pede anexo. --}}
<div {{ $attributes->class(['row g-2']) }}>
    <div class="{{ $cols }}">
        <label class="form-label text-uppercase small fw-bold" for="ri-category">Categoria <span class="text-danger">*</span></label>
        <select id="ri-category" class="form-select @error('riCategoryId') is-invalid @enderror" wire:model.live="riCategoryId" @disabled($categories->isEmpty())>
            <option value="">{{ $categories->isEmpty() ? 'Escolha primeiro para quem devolver…' : 'Selecione…' }}</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}">{{ $category->name }}</option>
            @endforeach
        </select>
        @error('riCategoryId') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="{{ $cols }}">
        <label class="form-label text-uppercase small fw-bold" for="ri-subcategory">Subcategoria <span class="text-danger">*</span></label>
        <select id="ri-subcategory" class="form-select @error('riSubcategoryId') is-invalid @enderror" wire:model.live="riSubcategoryId" @disabled($subcategories->isEmpty())>
            <option value="">{{ $subcategories->isEmpty() ? 'Escolha a categoria primeiro…' : 'Selecione…' }}</option>
            @foreach ($subcategories as $subcategory)
                <option value="{{ $subcategory->id }}">{{ $subcategory->name }}{{ $subcategory->needFile ? ' (exige arquivo)' : '' }}</option>
            @endforeach
        </select>
        @error('riSubcategoryId') <div class="invalid-feedback">{{ $message }}</div> @enderror
        @error('category') <div class="text-danger small">{{ $message }}</div> @enderror
    </div>
</div>
