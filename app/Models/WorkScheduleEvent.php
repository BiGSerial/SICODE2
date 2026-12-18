<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Histórico da programação (RN05, RF12): quem fez o quê e quando, com o antes e o depois. Só se acrescenta, nunca se altera. */
class WorkScheduleEvent extends Model
{
    public const CREATED = 'created';

    public const UPDATED = 'updated';

    public const RESCHEDULED = 'rescheduled';

    public const EXECUTED = 'executed';

    public const CANCELED = 'canceled';

    // Pedido à parceira (fatia 3)

    public const SENT = 'sent';

    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

    /** Aprovou mudando a data ou outro campo da proposta: a proposta original fica em `from_date` e `changes`. */
    public const ADJUSTED = 'adjusted';

    public const RETURNED = 'returned';

    public const WITHDRAWN = 'withdrawn';

    // Retorno da execução (fatia 4)

    public const REPORTED = 'reported';

    public const REPORT_RETURNED = 'report_returned';

    public const LABELS = [
        self::CREATED         => 'Programou',
        self::UPDATED         => 'Alterou',
        self::RESCHEDULED     => 'Reprogramou',
        self::EXECUTED        => 'Confirmou a execução',
        self::CANCELED        => 'Cancelou',
        self::SENT            => 'Enviou à parceira',
        self::PROPOSED        => 'Parceira propôs data',
        self::APPROVED        => 'Aprovou a proposta',
        self::ADJUSTED        => 'Aprovou com ajuste',
        self::RETURNED        => 'Devolveu a proposta',
        self::WITHDRAWN       => 'Retirou da parceira',
        self::REPORTED        => 'Parceira informou a execução',
        self::REPORT_RETURNED => 'Devolveu o informe de execução',
    ];

    public const UPDATED_AT = null;

    protected $fillable = ['work_schedule_id', 'work_schedule_request_id', 'note_id', 'user_id', 'action', 'from_date', 'to_date', 'changes', 'reason'];

    protected $casts = [
        'from_date'  => 'date',
        'to_date'    => 'date',
        'changes'    => 'array',
        'created_at' => 'datetime',
    ];

    public function Schedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id');
    }

    public function Request(): BelongsTo
    {
        return $this->belongsTo(WorkScheduleRequest::class, 'work_schedule_request_id');
    }

    public function User(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
