<?php

namespace App\Services\InternalReturn\Models;

use Illuminate\Database\Eloquent\Model;

/** Configuração da atividade de origem: pode abrir RI e prazo de validação (null = sem prazo). */
class OriginSetting extends Model
{
    protected $table = 'internal_return_origin_settings';

    protected $guarded = ['id'];

    protected $casts = [
        'enabled'                  => 'boolean',
        'validation_days'          => 'integer',
        'validation_business_days' => 'boolean',
    ];
}
