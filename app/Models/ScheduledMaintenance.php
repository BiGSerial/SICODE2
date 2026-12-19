<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Manutenção programada (docs/admin/MANUTENCAO_PROGRAMADA.md). Gravada só pelo `MaintenanceService`.
 *
 * - `scheduled`: agendada; o aviso aparece 2 h antes e fica fixo nos últimos 30 min.
 * - `active`: o sistema está em manutenção (down) desde `activated_at`; só sai quando o superadm libera.
 * - `released`: liberada (`released_by` nulo = alguém rodou `artisan up` no servidor).
 * - `canceled`: cancelada antes de começar.
 * - `missed`: o agendador não rodou na hora (mais de 10 min de atraso): o down não acontece sozinho, para não pegar ninguém de surpresa.
 */
class ScheduledMaintenance extends Model
{
    public const SCHEDULED = 'scheduled';
    public const ACTIVE    = 'active';
    public const RELEASED  = 'released';
    public const CANCELED  = 'canceled';
    public const MISSED    = 'missed';

    /** Situação => [rótulo, tom]. */
    public const STATUSES = [
        self::SCHEDULED => ['Agendada', 'blue'],
        self::ACTIVE    => ['Em manutenção', 'red'],
        self::RELEASED  => ['Liberada', 'green'],
        self::CANCELED  => ['Cancelada', 'muted'],
        self::MISSED    => ['Não executada', 'amber'],
    ];

    protected $fillable = [
        'starts_at', 'expected_minutes', 'message', 'status', 'secret', 'created_by',
        'activated_at', 'released_by', 'released_at', 'canceled_by', 'canceled_at',
    ];

    protected $hidden = ['secret'];

    protected $casts = [
        'starts_at'        => 'datetime',
        'activated_at'     => 'datetime',
        'released_at'      => 'datetime',
        'canceled_at'      => 'datetime',
        'expected_minutes' => 'integer',
    ];

    public function CreatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function ReleasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by')->withTrashed();
    }

    public function CanceledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'canceled_by')->withTrashed();
    }

    /** Previsão de volta (início + duração prevista; a volta de fato é quando o superadm libera). */
    public function expectedEnd(): \Carbon\Carbon
    {
        return $this->starts_at->copy()->addMinutes($this->expected_minutes);
    }
}
