<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{Builder, MassPrunable, Model};

/** Uma busca no Ctrl+K: o termo, quantos resultados e o que foi aberto (docs/BUSCA_DE_TELAS.md). Guardada por 6 meses. */
class ScreenSearch extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'term', 'results', 'chosen', 'context'];

    protected $casts = ['results' => 'integer'];

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subMonths(6));
    }
}
