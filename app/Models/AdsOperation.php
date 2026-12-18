<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Operação da ADS (código 2000, 2010…). Catálogo: um registro por código (docs/ads/COMPONENTES_ADS.md). */
class AdsOperation extends Model
{
    protected $fillable = ['code', 'description'];
}
