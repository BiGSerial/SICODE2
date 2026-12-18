<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tipo de serviço da programação (catálogo em Administração → Catálogos). */
class WorkScheduleServiceType extends Model
{
    protected $fillable = ['name', 'active', 'display_order'];

    protected $casts = ['active' => 'boolean', 'display_order' => 'integer'];

    public function Schedules(): HasMany
    {
        return $this->hasMany(WorkSchedule::class, 'service_type_id');
    }
}
