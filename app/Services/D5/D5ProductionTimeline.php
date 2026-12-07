<?php

namespace App\Services\D5;

use App\Models\{Notetimeline, Production};
use Illuminate\Support\Collection;

/**
 * Histórico de produções do detalhe da D5 (`components.d5.d5details`), item pronto para a view. Cada atividade diz claramente em que
 * situação está (ícone e selo: Atribuída, Em andamento, Em pausa, Concluída), e só a CONCLUÍDA mostra "Resultado"; a pausa mostra
 * desde quando, quem pausou e o motivo (registro de status 4 da própria atividade na linha do tempo da nota). Uma consulta para as pausas.
 */
final class D5ProductionTimeline
{
    public const ASSIGNED = 'assigned';

    public const PROGRESS = 'progress';

    public const PAUSED = 'paused';

    public const DONE = 'done';

    /** `node` = ícone do marcador da linha do tempo; `motion` = pulsa (aberta), brilha (pausa) ou estático (concluída). */
    private const STATES = [
        self::ASSIGNED => ['label' => 'Atribuída', 'icon' => 'ri-user-received-line', 'node' => 'ri-user-received-fill', 'tone' => 'blue', 'motion' => 'is-active'],
        self::PROGRESS => ['label' => 'Em andamento', 'icon' => 'ri-run-line', 'node' => 'ri-run-fill', 'tone' => 'teal', 'motion' => 'is-active'],
        self::PAUSED   => ['label' => 'Em pausa', 'icon' => 'ri-pause-circle-line', 'node' => 'ri-pause-fill', 'tone' => 'amber', 'motion' => 'is-paused'],
        self::DONE     => ['label' => 'Concluída', 'icon' => 'ri-checkbox-circle-line', 'node' => 'ri-user-follow-fill', 'tone' => 'green', 'motion' => ''],
    ];

    /**
     * @param Collection<int, Production> $productions
     *
     * @return array<int, array<string, mixed>> mais recente primeiro
     */
    public static function rows(Collection $productions): array
    {
        $pauses = self::latestPauses($productions->where('status', 4)->pluck('id')->all());

        return $productions
            ->sortByDesc(fn (Production $p) => $p->completed_at ?? $p->att_at ?? $p->created_at)
            ->map(function (Production $p) use ($pauses) {
                $state = self::state($p);
                $pause = $state === self::PAUSED ? ($pauses[$p->id] ?? null) : null;

                return self::STATES[$state] + [
                    'state'      => $state,
                    'service'    => $p->Service->service ?? 'Atividade',
                    'user'       => $p->User->name ?? null,
                    'company'    => $p->Company->name ?? null,
                    'assignedAt' => $p->att_at ?? $p->created_at,
                    'doneAt'     => $state === self::DONE ? ($p->completed_at ?? null) : null,
                    // Resultado só existe depois de concluída; antes disso a atividade ainda não respondeu nada.
                    'result'     => $state === self::DONE ? ($p->Analise->conclusion ?? null) : null,
                    'resultInfo' => $state === self::DONE ? ($p->Analise->info ?? null) : null,
                    'pause'      => $pause ? [
                        'since' => $pause->created_at,
                        'user'  => $pause->User->name ?? null,
                        'info'  => $pause->info,
                    ] : null,
                ];
            })
            ->values()
            ->all();
    }

    /** Concluída (flag ou status 5), em pausa (4), em andamento (3) ou atribuída (o resto: 1/2). */
    public static function state(Production $p): string
    {
        $status = (int) ($p->status ?? 0);

        return match (true) {
            (bool) $p->completed || $status === 5 => self::DONE,
            $status === 4                         => self::PAUSED,
            $status === 3                         => self::PROGRESS,
            default                               => self::ASSIGNED,
        };
    }

    /**
     * Último registro de pausa (status 4) de cada atividade, numa consulta.
     *
     * @param array<int, int> $productionIds
     *
     * @return array<int, Notetimeline>
     */
    private static function latestPauses(array $productionIds): array
    {
        if (!$productionIds) {
            return [];
        }

        return Notetimeline::query()
            ->with('User:id,name')
            ->whereIn('production_id', $productionIds)
            ->where('status', 4)
            ->orderBy('id')
            ->get()
            ->keyBy('production_id')
            ->all();
    }
}
