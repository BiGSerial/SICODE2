<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Decisão do fiscal "Vale a mesma": a ADS que ele já entregou vale contra uma versão nova da parceira (com justificativa). */
class AdsFiscalKeep extends Model
{
    protected $fillable = ['fiscal_extraction_id', 'partner_extraction_id', 'reason', 'user_id'];

    public function User(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
