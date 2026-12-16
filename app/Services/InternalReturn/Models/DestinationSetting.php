<?php

namespace App\Services\InternalReturn\Models;

use App\Models\Service;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Configuração da atividade de destino: recebe RI, prazo de execução e janela de "executor ativo". */
class DestinationSetting extends Model
{
    public const DEFAULT_DEADLINE_DAYS = 2;
    public const DEFAULT_ACTIVE_WINDOW = 21;

    protected $table = 'internal_return_destination_settings';

    protected $guarded = ['id'];

    protected $casts = [
        'enabled'            => 'boolean',
        'deadline_days'      => 'integer',
        'business_days'      => 'boolean',
        'active_window_days' => 'integer',
    ];

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_id', 'uuid');
    }
}
