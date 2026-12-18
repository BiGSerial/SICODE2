<?php

namespace App\Models;

use App\Enum\{WorkScheduleResponsibility, WorkScheduleStatus};
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany, HasMany};

/**
 * Programação de uma obra (Nota/OV), ligada às Ordens que ela cobre. Regras em docs/programacao/README.md.
 * Nunca é apagada: cancelar muda a situação e toda alteração fica em `Events` (RN05).
 */
class WorkSchedule extends Model
{
    protected $fillable = [
        'note_id', 'company_id', 'work_schedule_request_id', 'status', 'planned_date', 'first_planned_date', 'start_time', 'end_time', 'service_type_id',
        'planned_percent', 'teams_lm', 'teams_regularization', 'teams_lv', 'executed_percent', 'executed_at', 'executed_by',
        'restriction_reason_id', 'restriction_responsibility', 'restriction_note', 'note', 'reschedules',
        'canceled_at', 'canceled_by', 'cancel_reason', 'created_by', 'updated_by',
        'approved_at', 'approved_by', 'returned_at', 'returned_by', 'return_reason',
        'reported_percent', 'reported_at', 'reported_by', 'report_note', 'report_returned_at', 'report_returned_by', 'report_return_reason',
    ];

    protected $casts = [
        'status'                     => WorkScheduleStatus::class,
        'restriction_responsibility' => WorkScheduleResponsibility::class,
        'planned_date'               => 'date',
        'first_planned_date'         => 'date',
        'executed_at'                => 'datetime',
        'canceled_at'                => 'datetime',
        'approved_at'                => 'datetime',
        'returned_at'                => 'datetime',
        'reported_at'                => 'datetime',
        'report_returned_at'         => 'datetime',
        'reported_percent'           => 'integer',
        'planned_percent'            => 'integer',
        'executed_percent'           => 'integer',
        'teams_lm'                   => 'integer',
        'teams_regularization'       => 'integer',
        'teams_lv'                   => 'integer',
        'reschedules'                => 'integer',
    ];

    public function Note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    public function Company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function Creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function Request(): BelongsTo
    {
        return $this->belongsTo(WorkScheduleRequest::class, 'work_schedule_request_id');
    }

    public function ServiceType(): BelongsTo
    {
        return $this->belongsTo(WorkScheduleServiceType::class, 'service_type_id');
    }

    public function RestrictionReason(): BelongsTo
    {
        return $this->belongsTo(WorkScheduleRestrictionReason::class, 'restriction_reason_id');
    }

    public function Orders(): BelongsToMany
    {
        return $this->belongsToMany(Order::class, 'order_work_schedule')->withTimestamps();
    }

    public function Events(): HasMany
    {
        return $this->hasMany(WorkScheduleEvent::class);
    }

    public function Reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by')->withTrashed();
    }

    /**
     * A parceira informou a execução e o programador ainda não confirmou nem devolveu. Devolver marca `report_returned_at`; informar de
     * novo limpa a marca (o motivo fica no histórico), então não há comparação de horários.
     */
    public function hasPendingReport(): bool
    {
        return $this->reported_at !== null && $this->executed_at === null && $this->report_returned_at === null;
    }

    /** O programador devolveu o informe de execução: a parceira informa de novo. */
    public function reportWasReturned(): bool
    {
        return $this->report_returned_at !== null && $this->executed_at === null;
    }

    /** Programações com informe de execução da parceira esperando o programador (mesma regra de hasPendingReport). */
    public function scopePendingReport(Builder $query): Builder
    {
        return $query->where('status', WorkScheduleStatus::OFFICIAL)
            ->whereNotNull('reported_at')
            ->whereNull('executed_at')
            ->whereNull('report_returned_at');
    }

    /** Oficiais em vigor cuja data chegou, sem execução confirmada e sem informe pendente: a parceira precisa informar. */
    public function scopeAwaitingReport(Builder $query): Builder
    {
        return $query->where('status', WorkScheduleStatus::OFFICIAL)
            ->whereNull('executed_at')
            ->whereDate('planned_date', '<=', now()->toDateString())
            ->where(fn (Builder $q) => $q->whereNull('reported_at')->orWhereNotNull('report_returned_at'));
    }

    public function isCanceled(): bool
    {
        return $this->status === WorkScheduleStatus::CANCELED;
    }

    public function isOfficial(): bool
    {
        return $this->status === WorkScheduleStatus::OFFICIAL;
    }

    public function isProposed(): bool
    {
        return $this->status === WorkScheduleStatus::PROPOSED;
    }

    public function isExecuted(): bool
    {
        return $this->executed_at !== null;
    }
}
