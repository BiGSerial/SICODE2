<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Decisão da Medição sobre um par de versões (parceira × fiscal): "Conferido" ou pedido de correção ao fiscal por RI. */
class AdsComparison extends Model
{
    public const CHECKED = 'checked';

    public const CORRECTION = 'correction';

    protected $fillable = [
        'work_report_id', 'partner_extraction_id', 'fiscal_extraction_id', 'decision', 'partner_total', 'fiscal_total',
        'divergent_items', 'production_id', 'internal_return_id', 'resolved_at', 'note', 'user_id',
    ];

    protected $casts = ['partner_total' => 'float', 'fiscal_total' => 'float', 'resolved_at' => 'datetime'];

    public function User(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function Partner(): BelongsTo
    {
        return $this->belongsTo(AdsExtraction::class, 'partner_extraction_id');
    }

    public function Fiscal(): BelongsTo
    {
        return $this->belongsTo(AdsExtraction::class, 'fiscal_extraction_id');
    }
}
