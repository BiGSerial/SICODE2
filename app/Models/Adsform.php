<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Adsform extends Model
{
    use HasFactory;

    protected $fillable = [
        'work_report_id',
        'note_id',
        'user_id',
        'name',
        'obs',
        'contract',
        'center',
        'deposit',
        'amount',
        'partial',
        'tacit',
        'tacit_due_at',
        'tacit_delivered_at',
    ];

    protected $casts = [
        'amount'             => 'decimal:2',
        'partial'            => 'boolean',
        'tacit'              => 'boolean',
        'tacit_due_at'       => 'datetime',
        'tacit_delivered_at' => 'datetime',
        'user_id'            => 'string',
    ];

    protected static function booted(): void
    {
        $refresh = function (Adsform $adsform) {
            if (!$adsform->work_report_id) {
                return;
            }

            app(\App\Services\WorkReports\WorkReportCurrentStatusRefresher::class)
                ->refresh((int) $adsform->work_report_id);
        };

        static::created($refresh);
        static::updated($refresh);
        static::deleted($refresh);
    }

    /**
     * Data da ADS que vale para a medição. Tácita: a data em que a ADS venceu e virou tácita (`tacit_due_at`; sem ela, a criação da
     * tácita) — a entrega posterior (`tacit_delivered_at`) não muda a data. Normal: a entrega (criação do registro; uma nova entrega,
     * depois de rejeitada a anterior, é um novo registro).
     */
    public function measurementBaseAt(): ?\Illuminate\Support\Carbon
    {
        return $this->tacit ? ($this->tacit_due_at ?? $this->created_at) : $this->created_at;
    }

    /** O mesmo de `measurementBaseAt()` em SQL, sobre o alias `$alias` de `adsforms`. */
    public static function measurementBaseSql(string $alias = 'adsforms'): string
    {
        return "(CASE WHEN {$alias}.tacit = 1 THEN COALESCE({$alias}.tacit_due_at, {$alias}.created_at) ELSE {$alias}.created_at END)";
    }

    public function workReport()
    {
        return $this->belongsTo(WorkReport::class);
    }

    public function note()
    {
        return $this->belongsTo(Note::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function Files()
    {
        return $this->belongsToMany(File::class, 'adsforms_files');
    }
}
