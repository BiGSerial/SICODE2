<?php

namespace App\Models;

use App\Models\Closure\ClosureOrderState;
use App\Models\SicodeSql\Production as SicodeSqlProduction;
use App\Services\WorkReports\WorkReportFinalScopeResolver;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{HasOne, MorphToMany};
use Illuminate\Support\Collection;

class Production extends Model
{
    use HasFactory;

    public const STATUS_IN_PROJECT_REVIEW       = 30;
    public const STATUS_REJECTED_PROJECT_REVIEW = 31;
    public const STATUS_RELEASED_TO_FINISH      = 32;

    /** Atribuído, em andamento, em pausa e reprovado na análise (retorno para o desenhista): o que está de fato nas mãos da pessoa. */
    public const OWNED_OPEN_STATUSES = [2, 3, 4, self::STATUS_REJECTED_PROJECT_REVIEW];

    protected $fillable = [
        'note_id',
        'service_id',
        'user_id',
        'company_id',
        'dispatch_by',
        'att_by',
        'dt_note',
        'status_note',
        'dispatch_at',
        'att_at',
        'completed_at',
        'partial_at',
        'confirmed_at',
        'stopped',
        'odi',
        'odd',
        'ods',
        'postes_u',
        'postes_l',
        'completed',
        'confirmed',
        'returned',
        'priority',
        'status',
        'block',
        'transferred',
        'tries',
        'mmgd',
        'conf_manual',
        'rejected',
        'manual',
        'dhstats',
        'postes_c',
        'eo',
        'iproject',
        'cadastro',
        'centroTrab',
        'block_wpa',
        'noinconsistency',
        'd5',
        'dfive', // Added for D5 integration
        'cad',
        'partial',
        'ma', //Meio Ambiente
        'not_executed', // Não executado (NE) do Levantamento
        'supervision_by_partner_photos',
    ];

    protected $casts = [
        'manual'                        => 'boolean',
        'mmgd'                          => 'boolean',
        'dfive'                         => 'boolean',
        'd5'                            => 'boolean',
        'cad'                           => 'boolean',
        'partial'                       => 'boolean',
        'not_executed'                  => 'boolean',
        'supervision_by_partner_photos' => 'boolean',
        'completed'                     => 'boolean',
        'confirmed'                     => 'boolean',
        'returned'                      => 'boolean',
        'priority'                      => 'boolean',
        'block'                         => 'boolean',
        'dispatch_at'                   => 'datetime',
        'att_at'                        => 'datetime',
        'completed_at'                  => 'datetime',
        'partial_at'                    => 'datetime',
        'confirmed_at'                  => 'datetime',
        'dt_note'                       => 'datetime',
        'dhstats'                       => 'datetime',
    ];

    protected static function booted(): void
    {
        // Impede abrir nova atividade (no serviço da Qualidade) para uma Nota com Qualidade aberta.
        // Só o workflow da Qualidade cria a sua (Production::withoutQualityGuard).
        static::creating(function (Production $production) {
            if (self::$qualityGuardBypass) {
                return;
            }

            $serviceIds = app(\App\Services\Quality\QualityActivities::class)->serviceIds();

            if ($serviceIds && in_array($production->service_id, $serviceIds, true) && QualityProcess::query()->where('note_id', $production->note_id)->active()->exists()) {
                $activity = Service::query()->where('uuid', $production->service_id)->value('service') ?: 'esta atividade';

                throw \App\Services\Quality\QualityWorkflowException::of(
                    \App\Support\Errors\ErrorCode::NoteInQuality,
                    "Esta Nota está em processo de Qualidade: somente o N1 da Qualidade pode despachar {$activity}."
                );
            }
        });

        // Delete fisico remove o vinculo com o informe/D5: recalcula o consolidado da nota.
        static::deleted(function (Production $production) {
            \App\Jobs\ResyncNoteInformFlowsJob::dispatchForNotes([$production->note_id]);
        });

        static::updated(function (Production $production) {
            if (!$production->wasChanged(['completed', 'confirmed', 'completed_at', 'confirmed_at', 'status', 'att_at'])) {
                return;
            }

            app(\App\Services\WorkReports\WorkReportCurrentStatusRefresher::class)
                ->refreshByProductionId((int) $production->id);
        });
    }

    public function Note()
    {
        return $this->belongsTo(Note::class);
    }

    public function User()
    {
        return $this->belongsTo(User::class)->withTrashed();

    }

    public function Dispatcher()
    {
        return $this->belongsTo(User::class, 'dispatch_by', 'id')->withTrashed();
    }

    public function Att()
    {
        return $this->belongsTo(User::class, 'att_by', 'id')->withTrashed();
    }

    public function Company()
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function Service()
    {
        return $this->belongsTo(Service::class, 'service_id', 'uuid');
    }

    public function Analise()
    {
        return $this->hasOne(Analise::class);
    }

    public function Transfer()
    {
        return $this->hasMany(Prodtransfer::class);
    }

    public function LogProductions()
    {
        return $this->hasMany(SicodeSqlProduction::class);
    }

    public function Wpas()
    {
        return $this->hasMany(Wpa::class);
    }

    public function Priorities()
    {
        return $this->hasMany(Priority::class);
    }

    public function Files()
    {
        return $this->belongsToMany(File::class);
    }

    public function morphFiles(): MorphToMany
    {
        return $this->morphToMany(File::class, 'fileable')->withTimestamps();
    }

    public function Reclaim()
    {
        return $this->hasOne(Reclaim::class);
    }

    public function d5Return()
    {
        return $this->hasOne(D5Return::class);
    }

    public function Notetimelines()
    {
        return $this->hasMany(Notetimeline::class);
    }

    public function ProjectReviewCycles()
    {
        return $this->hasMany(ProjectReviewCycle::class)->orderBy('round_number');
    }

    public function LatestProjectReviewCycle()
    {
        return $this->hasOne(ProjectReviewCycle::class)->ofMany('round_number', 'max');
    }

    public function ProjectReviewMessages()
    {
        return $this->hasMany(ProjectReviewMessage::class);
    }

    private static bool $qualityGuardBypass = false;

    public static function withoutQualityGuard(callable $callback): mixed
    {
        self::$qualityGuardBypass = true;

        try {
            return $callback();
        } finally {
            self::$qualityGuardBypass = false;
        }
    }

    public function QualityProcess()
    {
        return $this->hasOne(QualityProcess::class);
    }

    public function activeQualityProcess()
    {
        return $this->hasOne(QualityProcess::class)->where('status', \App\Enum\QualityProcessStatus::ACTIVE->value);
    }

    public function hasActiveQualityProcess(): bool
    {
        return $this->activeQualityProcess()->exists();
    }

    public function fiveNotes(): MorphToMany
    {
        return $this->morphedByMany(
            FiveNote::class,
            'productionable',   // usa productionable_type/_id
            'productionables',  // pivot
            'production_id',    // FK deste model na pivot
            'productionable_id' // FK do outro model na pivot
        )->withTimestamps();
    }

    /**
     * A Parcial DESTA produção: a do vínculo gravado no despacho (`partialInforms`). Só produção antiga, sem vínculo, cai na regra
     * antiga (a última Parcial da nota). Nunca use "a última da nota" para uma produção de Parcial: a nota pode ter várias em fluxo.
     */
    public function partialForThis(): ?Partial
    {
        return $this->linkedPartial()
            ?? ($this->Note?->relationLoaded('Partials') ? $this->Note->Partials->sortByDesc('id')->first() : $this->Note?->Partials()->orderByDesc('id')->first());
    }

    /** Só a Parcial do vínculo (sem cair na última da nota). */
    public function linkedPartial(): ?Partial
    {
        return $this->relationLoaded('partialInforms')
            ? $this->partialInforms->sortByDesc('id')->first()
            : $this->partialInforms()->orderByDesc('partials.id')->first();
    }

    public function partialInforms(): MorphToMany
    {
        return $this->morphedByMany(
            Partial::class,
            'productionable',
            'productionables',
            'production_id',
            'productionable_id'
        )->withTimestamps();
    }

    public function WorkReportFlowProductions()
    {
        return $this->hasMany(WorkReportFlowProduction::class);
    }

    public function ClosureOrderStates()
    {
        return $this->hasMany(ClosureOrderState::class);
    }

    /** Contexto obrigatório para novas Productions de Medição/Pagamento. */
    public function measurementContext(): HasOne
    {
        return $this->hasOne(MeasurementProductionContext::class);
    }

    public function currentWorkReportsForStage(?string $stage = null): Collection
    {
        $links = $this->relationLoaded('WorkReportFlowProductions')
            ? $this->WorkReportFlowProductions
            : $this->WorkReportFlowProductions()
                ->with(['WorkReport.Orders.Operations', 'WorkReport.Company'])
                ->get();

        return $links
            ->filter(function (WorkReportFlowProduction $link) use ($stage) {
                return $link->is_current
                    && (!$stage || $link->stage === $stage)
                    && $link->WorkReport;
            })
            ->sortBy(fn (WorkReportFlowProduction $link) => match ($link->final_scope) {
                WorkReportFinalScopeResolver::SCOPE_NETWORK    => 1,
                WorkReportFinalScopeResolver::SCOPE_CONNECTION => 2,
                default                                        => 3,
            })
            ->pluck('WorkReport')
            ->unique('id')
            ->values();
    }

    public function currentWorkReportOrders(?string $stage = null): Collection
    {
        $orders = $this->currentWorkReportsForStage($stage)
            ->flatMap(fn (WorkReport $workReport) => $workReport->Orders ?? collect())
            ->unique('id')
            ->values();

        if ($orders->isNotEmpty()) {
            return $orders;
        }

        return $this->Note?->WorkForm?->Orders ?? collect();
    }

    public function currentWorkReportFlowScopeBadges(?string $stage = null): array
    {
        $query = $this->WorkReportFlowProductions()
            ->where('is_current', true);

        if ($stage) {
            $query->where('stage', $stage);
        }

        return $query
            ->orderByRaw("CASE final_scope WHEN 'network' THEN 1 WHEN 'connection' THEN 2 ELSE 3 END")
            ->get(['final_scope'])
            ->pluck('final_scope')
            ->unique()
            ->map(fn (string $scope) => [
                'scope' => $scope,
                'label' => $this->workReportFinalScopeLabel($scope),
                'class' => $this->workReportFinalScopeBadgeClass($scope),
            ])
            ->values()
            ->all();
    }

    public function inferredWorkReportScopeBadges(): array
    {
        if (!$this->Note?->WorkForm) {
            return [];
        }

        return $this->Note->WorkForm->finalScopeBadges();
    }

    public function visibleWorkReportScopeBadges(?string $stage = null): array
    {
        $linked = $this->currentWorkReportFlowScopeBadges($stage);

        return !empty($linked) ? $linked : $this->inferredWorkReportScopeBadges();
    }

    public function workReportFinalScopeLabel(string $scope): string
    {
        return match ($scope) {
            WorkReportFinalScopeResolver::SCOPE_NETWORK    => 'Rede',
            WorkReportFinalScopeResolver::SCOPE_CONNECTION => 'Ligacao',
            default                                        => 'Geral',
        };
    }

    public function workReportFinalScopeBadgeClass(string $scope): string
    {
        return match ($scope) {
            WorkReportFinalScopeResolver::SCOPE_NETWORK    => 'text-bg-primary',
            WorkReportFinalScopeResolver::SCOPE_CONNECTION => 'text-bg-warning',
            default                                        => 'text-bg-secondary',
        };
    }

    // Redução para ultimo registro
    public function latestWpa()
    {
        return $this->hasOne(Wpa::class)->latest('id');
    }

    // Encerramento de Parcial
    public function partialFiscalDone(): ?\App\Models\Partial
    {
        // A Parcial desta produção; sem vínculo (produção antiga), a última pendente da nota.
        $partial = $this->linkedPartial() ?? $this->Note->Partials()
            ->orderBy('id', 'desc')
            ->where('allow', true)
            ->where('deny', false)
            ->where('complete', false)
            ->where('supervision', false)
            ->first();

        if ($partial) {
            $partial->supervision    = true;
            $partial->supervision_at = now();
            $partial->supervision_id = auth()->user()->id;
            $partial->save();
        }

        return $partial;
    }

    public function partialPaymentDone(): ?\App\Models\Partial
    {
        $partial = $this->linkedPartial() ?? $this->Note->Partials()
            ->orderBy('id', 'desc')
            ->where('allow', true)
            ->where('deny', false)
            ->where('complete', false)
            ->where('supervision', true)
            ->where('payment', false)
            ->first();

        if ($partial) {
            $partial->payment    = true;
            $partial->complete   = true;
            $partial->payment_at = now();
            $partial->payment_id = auth()->user()->id;
            $partial->save();
        } else {
            return null;
        }

        return $partial;
    }

    public function partialReject(string $motivo, bool $payment = false): ?\App\Models\Partial
    {
        $partial = $this->linkedPartial() ?? $this->Note->Partials()
            ->orderBy('id', 'desc')
            ->where('allow', true)
            ->where('deny', false)
            ->where('complete', false)
            ->first();

        if ($partial) {

            $partial->payment        = $payment;
            $partial->complete       = false;
            $partial->payment_at     = $payment ? now() : null;
            $partial->payment_id     = $payment ? auth()->user()->id : null;
            $partial->engineer_info  = $motivo;
            $partial->complete       = false;
            $partial->supervision    = !$payment ? true : false;
            $partial->supervision_at = !$payment ? now() : null;
            $partial->supervision_id = !$payment ? auth()->user()->id : null;
            $partial->allow          = false;
            $partial->deny           = true;
            $partial->save();

        } else {
            return null;
        }

        return $partial;
    }

}
