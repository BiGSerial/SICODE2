<?php

namespace App\Models;

use App\Enum\{InternalReturnCancelledAs, InternalReturnClosureMode, InternalReturnStatus};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class Reclaim extends Model
{
    use HasFactory;

    protected $fillable = [
        'note_id',
        'service_id',
        'production_id',
        'completed',
        'completed_at',
        'category',
        'subcategory_id',
        // Módulo de Retorno Interno (docs/ri/PLANO_RI.md §3.3). Só App\Services\InternalReturn grava estas colunas.
        'status',
        'closure_mode',
        'origin_key',
        'origin_type',
        'origin_id',
        'origin_production_id',
        'requested_by',
        'request_type_id',
        'request_message',
        'faulty_production_id',
        'faulty_user_id',
        'executor_user_id',
        'assigned_at',
        'started_at',
        'delivered_at',
        'closed_at',
        'stage_holder_user_id',
        'stage_entered_at',
        'cycle',
        'deadline_days',
        'business_days',
        'due_at',
        'breached_at',
        'validation_due_at',
        'conflict_with_id',
        'requeue_reason',
        'cancelled_by',
        'cancelled_as',
        'cancel_reason',
        'complement_count',
        'last_complemented_at',
    ];

    protected $casts = [
        'completed'            => 'boolean',
        'completed_at'         => 'datetime',
        'status'               => InternalReturnStatus::class,
        'closure_mode'         => InternalReturnClosureMode::class,
        'cancelled_as'         => InternalReturnCancelledAs::class,
        'assigned_at'          => 'datetime',
        'started_at'           => 'datetime',
        'delivered_at'         => 'datetime',
        'closed_at'            => 'datetime',
        'stage_entered_at'     => 'datetime',
        'due_at'               => 'datetime',
        'breached_at'          => 'datetime',
        'validation_due_at'    => 'datetime',
        'last_complemented_at' => 'datetime',
        'business_days'        => 'boolean',
        'cycle'                => 'integer',
        'deadline_days'        => 'integer',
        'complement_count'     => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('reclaims.completed', false);
    }

    public static function hasActiveForService(int $noteId, string $serviceId): bool
    {
        return self::query()
            ->where('note_id', $noteId)
            ->where('service_id', $serviceId)
            ->active()
            ->exists();
    }

    /** Solicitante (módulo de RI). */
    public function Requester()
    {
        return $this->belongsTo(User::class, 'requested_by')->withTrashed();
    }

    /** Executor atual (módulo de RI). */
    public function Executor()
    {
        return $this->belongsTo(User::class, 'executor_user_id')->withTrashed();
    }

    /** Com quem está agora (módulo de RI). */
    public function StageHolder()
    {
        return $this->belongsTo(User::class, 'stage_holder_user_id')->withTrashed();
    }

    public function Note()
    {
        return $this->belongsTo(Note::class);
    }

    public function Service()
    {
        return $this->belongsTo(Service::class, 'service_id', 'uuid');
    }

    public function Production()
    {
        return $this->belongsTo(Production::class);
    }

    public function Comments()
    {
        return $this->belongsToMany(Comment::class);
    }

    public function Viabilities()
    {
        return $this->belongsToMany(Viability::class);
    }

    public function Waiting()
    {
        return $this->hasOne(HiringWaiting::class);
    }

    public function Approvals()
    {
        return $this->belongsToMany(ViabilityApproval::class, 'viability_approval_reclaim');
    }

    public function Externals()
    {
        return $this->belongsToMany(External::class, 'external_reclaim')->withPivot('completed', 'completed_at');
    }

    public function Subcategory()
    {
        return $this->belongsTo(Subcategory::class);
    }

    public function Files(): MorphToMany
    {
        return $this->morphToMany(File::class, 'fileable')->withTimestamps();
    }
}
