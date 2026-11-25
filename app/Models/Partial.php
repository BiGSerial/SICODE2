<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{HasMany, MorphToMany};

class Partial extends Model
{
    use HasFactory;

    protected $fillable = [
        'note_id',
        'scope',
        'company_id',
        'user_id',
        'observation',
        'engineer_info',
        'allow',
        'deny',
        'payment',
        'supervision',
        'engineer_id',
        'supervision_id',
        'payment_id',
        'decision_at',
        'informed_at',
        'payment_at',
        'supervision_at',
        'complete',
        'responsible',
        'value',
    ];

    protected $casts = [
        'decision_at'    => 'datetime',
        'informed_at'    => 'datetime',
        'payment_at'     => 'datetime',
        'supervision_at' => 'datetime',
        'complete'       => 'boolean',
        'allow'          => 'boolean',
        'deny'           => 'boolean',
        'payment'        => 'boolean',
        'supervision'    => 'boolean',
        'value'          => 'decimal:2',
    ];

    /**
     * `created_at` é a entrega do informe pelo parceiro e nunca muda. `informed_at` é a data do informe para prazos e relatórios:
     * nasce igual à entrega e, quando o engenheiro aprova, passa a ser a data da aprovação (`decision_at`). Rejeição não mexe nela.
     */
    protected static function booted(): void
    {
        static::creating(function (Partial $partial) {
            $partial->informed_at ??= ($partial->allow && $partial->decision_at) ? $partial->decision_at : ($partial->created_at ?? now());
        });

        static::saving(function (Partial $partial) {
            if (!$partial->exists || !$partial->allow || !$partial->decision_at) {
                return;
            }

            if ($partial->isDirty('allow') || $partial->isDirty('decision_at')) {
                $partial->informed_at = $partial->decision_at;
            }
        });
    }

    /** Data do informe para prazos e relatórios (aprovação do engenheiro; antes dela, a entrega). */
    public function informedAt(): ?\Illuminate\Support\Carbon
    {
        return $this->informed_at ?? $this->created_at;
    }

    public function scopeLabel(): string
    {
        return match ($this->scope) {
            'network'    => 'Rede',
            'connection' => 'Ligação',
            default      => 'Geral',
        };
    }

    /** Selo do escopo para o carimbo (<x-ops.informe-tag>), no mesmo formato de `WorkReport::finalScopeTags()`. */
    public function scopeTags(): array
    {
        return [[
            'label' => $this->scopeLabel(),
            'tone'  => match ($this->scope) {
                'network'    => 'blue',
                'connection' => 'amber',
                default      => 'muted',
            },
            'hint' => 'Escopo da parcial: ' . $this->scopeLabel(),
        ]];
    }

    public function Note()
    {
        return $this->belongsTo(Note::class);
    }

    // public function Order()
    // {
    //     return $this->belongsToMany(Order::class, 'order_partial');
    // }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function engineer()
    {
        return $this->belongsTo(User::class, 'engineer_id', 'id');
    }

    public function supervisor()
    {
        return $this->belongsTo(User::class, 'supervision_id', 'id');
    }

    public function payer()
    {
        return $this->belongsTo(User::class, 'payment_id', 'id');
    }

    public function orders()
    {
        return $this->belongsToMany(Order::class, 'order_partial');
    }

    public function files()
    {
        return $this->belongsToMany(File::class, 'file_partial');
    }

    public function productions(): MorphToMany
    {
        return $this->morphToMany(
            Production::class,
            'productionable',
            'productionables',
            'productionable_id',
            'production_id'
        )->withTimestamps();
    }

    public function measurementProductionContexts(): HasMany
    {
        return $this->hasMany(MeasurementProductionContext::class);
    }

}
