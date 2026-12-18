<?php

namespace App\Models;

use App\Enum\{WorkScheduleRequestStatus, WorkScheduleStatus};
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/**
 * Obra enviada pelo programador à parceira para ela propor as datas (docs/programacao/README.md, "Fluxo"). A parceira só enxerga as
 * obras que recebeu por aqui, nunca a carteira. Nunca é apagado: retirar ou aprovar fecha o pedido e o histórico guarda o caminho.
 */
class WorkScheduleRequest extends Model
{
    protected $fillable = [
        'note_id', 'company_id', 'status', 'message', 'sent_by', 'sent_at', 'answered_at', 'closed_at', 'closed_by', 'close_reason',
    ];

    protected $casts = [
        'status'      => WorkScheduleRequestStatus::class,
        'sent_at'     => 'datetime',
        'answered_at' => 'datetime',
        'closed_at'   => 'datetime',
    ];

    public function Note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    public function Company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function Sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by')->withTrashed();
    }

    public function Schedules(): HasMany
    {
        return $this->hasMany(WorkSchedule::class);
    }

    public function Proposals(): HasMany
    {
        return $this->hasMany(WorkSchedule::class)->where('status', WorkScheduleStatus::PROPOSED);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', WorkScheduleRequestStatus::openValues());
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }
}
