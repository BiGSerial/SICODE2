<?php

namespace App\Models\Closure;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RuntimeException;

/** Causa de uma pausa no Encerramento; alimenta o tempo parado por causa no Painel analítico. */
class ClosurePauseCategory extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'active', 'display_order'];

    protected $casts = ['active' => 'boolean', 'display_order' => 'integer'];

    protected static function booted(): void
    {
        static::creating(function (self $category) {
            $category->slug = Str::slug((string) $category->name);

            if ($category->slug === '') {
                throw new RuntimeException('Informe um nome válido para a causa da pausa.');
            }
        });

        static::updating(function (self $category) {
            if ($category->isDirty('slug')) {
                throw new RuntimeException('O identificador da causa não pode ser alterado.');
            }
        });
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function States()
    {
        return $this->hasMany(ClosureOrderState::class, 'pause_category_id');
    }

    public function Periods()
    {
        return $this->hasMany(ClosureOrderStatePeriod::class, 'pause_category_id');
    }
}
