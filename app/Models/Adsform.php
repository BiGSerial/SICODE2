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
     * Data da ADS que vale para a medição: a criação do registro da ADS. Na normal é a entrega (uma nova entrega, depois de rejeitada a
     * anterior, é um novo registro); na tácita é quando o sistema a gerou, o dia seguinte ao vencimento (`tacit_due_at` é o fim do
     * último dia do prazo). A entrega posterior da tácita (`tacit_delivered_at`) não muda a data.
     */
    public function measurementBaseAt(): ?\Illuminate\Support\Carbon
    {
        return $this->created_at;
    }

    /** O mesmo de `measurementBaseAt()` em SQL, sobre o alias `$alias` de `adsforms`. */
    public static function measurementBaseSql(string $alias = 'adsforms'): string
    {
        return "{$alias}.created_at";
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
