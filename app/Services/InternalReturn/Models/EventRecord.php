<?php

namespace App\Services\InternalReturn\Models;

use App\Enum\{InternalReturnEvent, InternalReturnStatus};
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Linha do histórico do RI (`internal_return_events`). Só inserção: update e delete são recusados. */
class EventRecord extends Model
{
    protected $table = 'internal_return_events';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'event'       => InternalReturnEvent::class,
        'from_status' => InternalReturnStatus::class,
        'to_status'   => InternalReturnStatus::class,
        'payload'     => 'array',
        'legacy'      => 'boolean',
        'created_at'  => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Histórico do RI é só de inserção.'));
        static::deleting(fn () => throw new LogicException('Histórico do RI é só de inserção.'));
    }
}
