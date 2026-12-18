<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Motivo da restrição da execução (catálogo em Administração → Catálogos). Só a equipe interna registra (RN08). */
class WorkScheduleRestrictionReason extends Model
{
    protected $fillable = ['name', 'active', 'display_order'];

    protected $casts = ['active' => 'boolean', 'display_order' => 'integer'];

    public function Schedules(): HasMany
    {
        return $this->hasMany(WorkSchedule::class, 'restriction_reason_id');
    }
}
