<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Material da ADS (código SAP). Catálogo: um registro por código (docs/ads/COMPONENTES_ADS.md). */
class AdsMaterial extends Model
{
    protected $fillable = ['code', 'description', 'unit'];
}
