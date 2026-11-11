<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Motivo (macro) do "Não executado" do Levantamento. Catálogo `levantamento-ne`. */
class SurveyNeReason extends Model
{
    protected $fillable = ['name', 'description', 'active', 'display_order'];

    protected $casts = ['active' => 'boolean', 'display_order' => 'integer'];

    public function Causes()
    {
        return $this->hasMany(SurveyNeCause::class, 'survey_ne_reason_id');
    }

    public function Analises()
    {
        return $this->hasMany(Analise::class, 'ne_reason_id');
    }
}
