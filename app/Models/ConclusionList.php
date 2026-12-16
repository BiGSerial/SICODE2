<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Lista de conclusões de uma atividade (docs/admin/CATALOGOS.md). As listas nascem com o código; só as opções são do admin. */
class ConclusionList extends Model
{
    protected $fillable = ['slug', 'name', 'description', 'display_order'];

    public function Conclusions(): HasMany
    {
        return $this->hasMany(ActivityConclusion::class);
    }
}
