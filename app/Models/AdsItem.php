<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Linha da aba "ADS" numa leitura (AdsExtraction): ordem × operação × material, quantidades e valores. */
class AdsItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'ads_extraction_id', 'ads_operation_id', 'ads_material_id', 'order_number', 'row_number',
        'planned', 'applied', 'added', 'removed', 'total_material', 'unit_cost',
    ];

    protected $casts = [
        'planned'        => 'float',
        'applied'        => 'float',
        'added'          => 'float',
        'removed'        => 'float',
        'total_material' => 'float',
        'unit_cost'      => 'float',
    ];

    public function Extraction(): BelongsTo
    {
        return $this->belongsTo(AdsExtraction::class, 'ads_extraction_id');
    }

    public function Operation(): BelongsTo
    {
        return $this->belongsTo(AdsOperation::class, 'ads_operation_id');
    }

    public function Material(): BelongsTo
    {
        return $this->belongsTo(AdsMaterial::class, 'ads_material_id');
    }
}
