<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Causa (opcional) de um motivo de "Não executado" do Levantamento. */
class SurveyNeCause extends Model
{
    protected $fillable = ['survey_ne_reason_id', 'name', 'description', 'active', 'display_order'];

    protected $casts = ['active' => 'boolean', 'display_order' => 'integer'];

    public function Reason()
    {
        return $this->belongsTo(SurveyNeReason::class, 'survey_ne_reason_id');
    }

    public function Analises()
    {
        return $this->hasMany(Analise::class, 'ne_cause_id');
    }
}
