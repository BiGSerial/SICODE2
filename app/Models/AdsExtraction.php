<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/**
 * Uma leitura da aba "ADS" de um arquivo, por informe final e origem (parceira ou fiscal). Versionada: arquivo novo da mesma
 * origem vira a versão atual e a anterior fica como histórico; o mesmo arquivo (sha256) não gera versão (docs/ads/COMPONENTES_ADS.md).
 */
class AdsExtraction extends Model
{
    public const SOURCE_PARTNER = 'partner';

    public const SOURCE_FISCAL = 'fiscal';

    /** Envio da parceira (fila), entrega do fiscal na Fiscalização, processamento manual na Medição. */
    public const CHANNEL_AUTO = 'auto';

    public const CHANNEL_DELIVERY = 'delivery';

    public const CHANNEL_MANUAL = 'manual';

    protected $fillable = [
        'work_report_id', 'note_id', 'file_id', 'source', 'channel', 'version', 'is_current', 'sha256', 'orders', 'items_count',
        'total_material', 'against_partner_extraction_id', 'processed_by', 'superseded_at', 'superseded_by',
    ];

    protected $casts = [
        'is_current'     => 'boolean',
        'orders'         => 'array',
        'total_material' => 'float',
        'superseded_at'  => 'datetime',
    ];

    public function WorkReport(): BelongsTo
    {
        return $this->belongsTo(WorkReport::class);
    }

    public function File(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function Items(): HasMany
    {
        return $this->hasMany(AdsItem::class);
    }

    public function ProcessedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function AgainstPartner(): BelongsTo
    {
        return $this->belongsTo(self::class, 'against_partner_extraction_id');
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('is_current', true);
    }

    public function sourceLabel(): string
    {
        return $this->source === self::SOURCE_FISCAL ? 'Fiscal' : 'Parceira';
    }

    /** "N002" do nome do arquivo, ou "v2" quando o nome não traz o sufixo. */
    public function versionLabel(): string
    {
        $name = (string) ($this->File?->file_name ?? '');

        return preg_match('/_N(\d{3})\b/i', $name, $m) ? 'N' . $m[1] : 'v' . $this->version;
    }
}
