<?php

namespace App\Models\Payment;

use App\Models\{Company, FiveNote, Note, Partial, Production, User, WorkReport};
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

/**
 * Carta de pagamento de uma medição (docs/pagamento/CARTA_DE_PAGAMENTO.md). Gravada só pelo `PaymentLetterService`.
 *
 * - `retained`: anexada no 1º ciclo de uma D5, invisível para a parceira até a Medição encerrar a D5.
 * - `released`: disponível para a parceira dona do informe (ou da parcial) desde `released_at`.
 * - `missing`: a medição foi encerrada sem carta; o motivo fica em `missing_reason`.
 * - `staged`: associada em lote pela Medição, antes do encerramento; o encerramento a usa (libera ou retém, como a anexada ali).
 * - `discarded`: associada em lote e substituída (outro lote, outra carta no encerramento ou "Não há carta").
 */
class PaymentLetter extends Model
{
    public const KIND_FINAL   = 'final';
    public const KIND_PARTIAL = 'partial';

    public const STATUS_RETAINED = 'retained';
    public const STATUS_RELEASED = 'released';
    public const STATUS_MISSING  = 'missing';

    /** Associada em lote pela Medição (pela pilha): guardada, invisível para a parceira e a Engenharia até o encerramento. */
    public const STATUS_STAGED = 'staged';

    /** Associada em lote e deixada de lado (outra carta no lugar, ou "Não há carta" no encerramento). */
    public const STATUS_DISCARDED = 'discarded';

    /** Situações que existem para fora da Medição (Engenharia e parceira). */
    public const PUBLISHED_STATUSES = [self::STATUS_RETAINED, self::STATUS_RELEASED, self::STATUS_MISSING];

    protected $fillable = [
        'kind',
        'status',
        'note_id',
        'work_report_id',
        'partial_id',
        'five_note_id',
        'company_id',
        'scope_label',
        'production_id',
        'release_production_id',
        'original_name',
        'disk',
        'path',
        'mime',
        'extension',
        'size',
        'sha256',
        'missing_reason',
        'attached_by',
        'attached_at',
        'released_by',
        'released_at',
        'first_received_at',
        'signature',
        'signature_payload',
    ];

    protected $casts = [
        'attached_at'       => 'datetime',
        'released_at'       => 'datetime',
        'first_received_at' => 'datetime',
        'size'              => 'integer',
        'signature_payload' => 'array',
    ];

    public function Note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    public function WorkReport(): BelongsTo
    {
        return $this->belongsTo(WorkReport::class);
    }

    public function Partial(): BelongsTo
    {
        return $this->belongsTo(Partial::class);
    }

    public function FiveNote(): BelongsTo
    {
        return $this->belongsTo(FiveNote::class);
    }

    public function Company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function Production(): BelongsTo
    {
        return $this->belongsTo(Production::class);
    }

    public function AttachedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attached_by')->withTrashed();
    }

    public function ReleasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by')->withTrashed();
    }

    public function Receipts(): HasMany
    {
        return $this->hasMany(PaymentLetterReceipt::class)->orderBy('accepted_at');
    }

    /** O que a parceira enxerga: carta com arquivo já liberada. */
    public function scopeVisibleToPartner(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_RELEASED)->whereNotNull('path');
    }

    public function hasFile(): bool
    {
        return filled($this->path);
    }

    public function isReleased(): bool
    {
        return $this->status === self::STATUS_RELEASED;
    }
}
