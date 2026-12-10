<?php

namespace App\Services\InternalReturn\Models;

use Illuminate\Database\Eloquent\Model;

/** Produção (veículo de trabalho) de cada ciclo do RI (`internal_return_productions`). */
class CycleProduction extends Model
{
    protected $table = 'internal_return_productions';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['created_at' => 'datetime'];
}
