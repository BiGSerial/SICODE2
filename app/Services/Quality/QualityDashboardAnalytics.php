<?php

namespace App\Services\Quality;

use App\Enum\{QualityProcessState, QualityProcessStatus, QualityStageType};
use App\Models\{QualityProcess, User};
use Illuminate\Database\Eloquent\Builder;

/**
 * Dados da Visão geral da Qualidade (Gestão). Tudo o que a tela mostra sai daqui.
 * Filtros: from/to (data do despacho), company_id e phase.
 */
class QualityDashboardAnalytics
{
    /** Obra "parada" na lista de atenção: na mesma etapa há mais de N dias. */
    public const STALLED_LIST_DAYS = 2;

    /** Obra "parada" no indicador: na mesma etapa há mais de N dias. */
    public const STALLED_ALERT_DAYS = 5;

    public function __construct(
        private readonly QualityRoles $roles,
        private readonly QualityEligibilityService $eligibility,
    ) {
    }

    /** @param array{from?: ?string, to?: ?string, company_id?: mixed, phase?: ?string} $filters */
    public function snapshot(User $user, array $filters): array
    {
        $visible = $this->visible($user, $filters);
        $isN2    = $this->roles->isN2($user);
        $active  = fn (array $states) => (clone $visible)->active()->whereIn('state', array_map(fn ($s) => $s->value, $states))->count();

        $flow = [
            ['key' => 'n1_dispatch', 'label' => 'No N1', 'detail' => 'despachar ou devolvidos', 'tone' => 'amber', 'icon' => 'ri-send-plane-2-line', 'count' => $active([QualityProcessState::AWAITING_N1_DISPATCH, QualityProcessState::N2_RETURNED]), 'url' => route('quality.queue', ['fila' => 'aguardando-despacho'])],
            ['key' => 'designer', 'label' => 'Com os usuários', 'detail' => 'em execução', 'tone' => 'teal', 'icon' => 'ri-user-settings-line', 'count' => $active([QualityProcessState::AWAITING_DESIGNER]), 'url' => route('quality.queue', ['fila' => 'aguardando-desenhista'])],
            ['key' => 'n1_review', 'label' => 'Análise do N1', 'detail' => 'aguardando conferência', 'tone' => 'blue', 'icon' => 'ri-file-search-line', 'count' => $active([QualityProcessState::AWAITING_N1_REVIEW]), 'url' => route('quality.queue', ['fila' => 'em-andamento'])],
            ['key' => 'n2_review', 'label' => 'Decisão do N2', 'detail' => 'aprovar ou devolver', 'tone' => 'violet', 'icon' => 'ri-user-star-line', 'count' => $isN2 ? $active([QualityProcessState::AWAITING_N2_REVIEW, QualityProcessState::CLOSING, QualityProcessState::SAP_FAILED]) : 0, 'url' => route('quality.queue', ['fila' => 'aguardando-n2'])],
            ['key' => 'completed', 'label' => 'Concluídas', 'detail' => 'Qualidade encerrada', 'tone' => 'green', 'icon' => 'ri-checkbox-circle-line', 'count' => (clone $visible)->where('status', QualityProcessStatus::COMPLETED->value)->count(), 'url' => route('quality.history', ['status' => 'COMPLETED'])],
        ];
        $flowTotal = max(1, array_sum(array_column($flow, 'count')));
        $flow      = array_map(fn ($stage) => $stage + ['pct' => round($stage['count'] / $flowTotal * 100, 1)], $flow);

        $completed = (clone $visible)->whereNotNull('completed_at')->get(['dispatched_at', 'completed_at']);
        $with      = ['Note', 'Company', 'CurrentDesigner', 'N1User', 'Rejections'];

        return [
            'flow'       => $flow,
            'flow_total' => array_sum(array_column($flow, 'count')),
            'summary'    => [
                'pool'          => $this->roles->canDispatch($user) ? $this->eligibility->query()->count() : null,
                'stalled'       => (clone $visible)->active()->where('state_changed_at', '<', now()->subDays(self::STALLED_ALERT_DAYS))->count(),
                'rejected'      => (clone $visible)->whereHas('Rejections')->count(),
                'active'        => (clone $visible)->active()->count(),
                'pending_close' => $isN2 ? $active([QualityProcessState::SAP_FAILED]) : 0,
                'average_hours' => $completed->isEmpty() ? null : round($completed->avg(fn ($item) => (int) $item->dispatched_at->diffInMinutes($item->completed_at, true)) / 60, 1),
                'completed'     => $completed->count(),
                'by_phase'      => [
                    QualityStageType::PROJECT->value => (clone $visible)->active()->where('phase', QualityStageType::PROJECT->value)->count(),
                    QualityStageType::BUDGET->value  => (clone $visible)->active()->where('phase', QualityStageType::BUDGET->value)->count(),
                ],
            ],
            'stalled'    => (clone $visible)->active()->with($with)->where('state_changed_at', '<', now()->subDays(self::STALLED_LIST_DAYS))->orderBy('state_changed_at')->limit(8)->get(),
            'recent'     => (clone $visible)->with($with)->latest('updated_at')->limit(8)->get(),
            'by_company' => $this->byCompany($visible),
        ];
    }

    /** Duração legível: "45 min", "6 h", "3 d 4 h". */
    public static function duration(?float $hours): string
    {
        if ($hours === null) {
            return '—';
        }

        if ($hours < 1) {
            return max(1, (int) round($hours * 60)) . ' min';
        }

        if ($hours < 24) {
            return rtrim(rtrim(number_format($hours, 1, ',', '.'), '0'), ',') . ' h';
        }

        $days = intdiv((int) round($hours), 24);
        $rest = (int) round($hours) % 24;

        return $days . ' d' . ($rest ? ' ' . $rest . ' h' : '');
    }

    private function visible(User $user, array $filters): Builder
    {
        return QualityProcess::query()->visibleTo($user)
            ->when(!empty($filters['company_id']), fn ($q) => $q->where('company_id', $filters['company_id']))
            ->when(!empty($filters['phase']), fn ($q) => $q->where('phase', $filters['phase']))
            ->when(!empty($filters['from']), fn ($q) => $q->whereDate('dispatched_at', '>=', $filters['from']))
            ->when(!empty($filters['to']), fn ($q) => $q->whereDate('dispatched_at', '<=', $filters['to']));
    }

    /** Por empresa: quantas obras ativas estão com usuários, no N1 e no N2, e quantas paradas. */
    private function byCompany(Builder $visible): array
    {
        return (clone $visible)->active()->with('Company:id,name')->get(['company_id', 'state', 'state_changed_at'])
            ->groupBy('company_id')
            ->map(function ($group) {
                $users = $group->where('state', QualityProcessState::AWAITING_DESIGNER)->count();
                $n1    = $group->whereIn('state', [QualityProcessState::AWAITING_N1_DISPATCH, QualityProcessState::AWAITING_N1_REVIEW, QualityProcessState::N2_RETURNED])->count();
                $n2    = $group->whereIn('state', [QualityProcessState::AWAITING_N2_REVIEW, QualityProcessState::CLOSING, QualityProcessState::SAP_FAILED])->count();
                $total = $group->count();

                return [
                    'company' => $group->first()->Company?->name ?? 'Empresa',
                    'total'   => $total,
                    'late'    => $group->filter(fn ($p) => $p->state_changed_at && $p->state_changed_at->lt(now()->subDays(self::STALLED_ALERT_DAYS)))->count(),
                    'parts'   => [
                        ['label' => 'Com usuários', 'tone' => 'teal', 'count' => $users, 'pct' => $total ? round($users / $total * 100, 1) : 0],
                        ['label' => 'No N1', 'tone' => 'amber', 'count' => $n1, 'pct' => $total ? round($n1 / $total * 100, 1) : 0],
                        ['label' => 'No N2', 'tone' => 'violet', 'count' => $n2, 'pct' => $total ? round($n2 / $total * 100, 1) : 0],
                    ],
                ];
            })
            ->sortByDesc('total')->values()->all();
    }
}
