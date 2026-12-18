<?php

namespace App\Services\WorkReports;

use App\Models\{FiveNote, Production, WorkReport};
use App\Services\D5\D5ProductionTimeline;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

/**
 * D5 (pendência) do informe no portal da parceira (Obras informadas): selo, filtro, contador e linha do tempo do fiscal.
 * A D5 do informe é a ligada a ele (`five_notes.work_report_id`); a legada, sem informe, é a da nota (`Note::FiveNote`).
 *
 *  - aberta:    a D5 existe, mas ainda não foi despachada para a empresa (`visible_partner` falso);
 *  - liberada:  despachada para a empresa, aguardando a conclusão dela;
 *  - realizada: concluída pela empresa ou arquivada.
 *
 * "Pendência" (cartão e atalho) = aberta ou liberada.
 */
final class PartnerD5Pending
{
    public const STATES = [
        'aberta'    => ['label' => 'D5 · Pendência aberta', 'tone' => 'amber', 'hint' => 'Pendência aberta pelo fiscal: a D5 ainda não foi despachada para a sua empresa.'],
        'liberada'  => ['label' => 'D5 · Liberada para conclusão', 'tone' => 'green', 'hint' => 'A D5 foi despachada para a sua empresa e aguarda a conclusão (menu Notas D5).'],
        'realizada' => ['label' => 'D5 · Realizada', 'tone' => 'muted', 'hint' => 'A D5 já foi concluída.'],
    ];

    public const PENDING = ['aberta', 'liberada'];

    public static function for(WorkReport $report): ?FiveNote
    {
        $five = $report->relationLoaded('FiveNote') ? $report->FiveNote : $report->FiveNote()->first();

        return $five ?? $report->Note?->FiveNote;
    }

    public static function state(?FiveNote $five): ?string
    {
        return match (true) {
            $five === null                            => null,
            $five->is_completed || $five->is_archived => 'realizada',
            (bool) $five->visible_partner             => 'liberada',
            default                                   => 'aberta',
        };
    }

    /**
     * Informes com D5 em algum dos estados.
     *
     * @param array<int, string> $states
     */
    public static function whereState(Builder $query, array $states): Builder
    {
        $states = array_values(array_intersect(array_keys(self::STATES), $states));

        if (!$states) {
            return $query;
        }

        $table = $query->getModel()->getTable();

        // Dois IN (D5 do informe; D5 legada da nota) em vez de um EXISTS com OR: o OR impede os índices (48 s contra frações de segundo).
        $five = fn (bool $legacy) => function (QueryBuilder $sub) use ($states, $legacy) {
            $sub->select($legacy ? 'd5.note_id' : 'd5.work_report_id')->from('five_notes as d5')
                ->when($legacy, fn ($q) => $q->whereNull('d5.work_report_id'), fn ($q) => $q->whereNotNull('d5.work_report_id'))
                ->where(function ($w) use ($states) {
                    foreach ($states as $state) {
                        $w->orWhere(fn ($c) => match ($state) {
                            'realizada' => $c->where(fn ($r) => $r->where('d5.is_completed', true)->orWhere('d5.is_archived', true)),
                            'liberada'  => $c->where('d5.is_completed', false)->where('d5.is_archived', false)->where('d5.visible_partner', true),
                            default     => $c->where('d5.is_completed', false)->where('d5.is_archived', false)->where('d5.visible_partner', false),
                        });
                    }
                });
        };

        return $query->where(fn ($q) => $q->whereIn("$table.id", $five(false))->orWhereIn("$table.note_id", $five(true)));
    }

    /**
     * Linha do tempo da D5 para a parceira (padrão `ops-tl`, como a linha do tempo da obra na Contratação): só as fiscalizações
     * associadas à D5 (`FiveNote::productions`, serviço Fiscalização), com a situação de cada uma (`D5ProductionTimeline`), a conclusão
     * e as observações do fiscal, mais os marcos da própria D5 (aberta, despachada, concluída pela empresa). Mais antigo primeiro.
     *
     * @return Collection<int, array{title: string, at: ?\Carbon\CarbonInterface, who: ?string, text: ?string, tone: string, icon: string, motion: string, badge: ?array}>
     */
    public static function timeline(FiveNote $five): Collection
    {
        $productions = $five->productions()
            ->whereHas('Service', fn ($s) => $s->where('folder', 'fiscalizacao'))
            ->with(['User:id,name', 'Service:uuid,service', 'Analise:id,production_id,conclusion,info'])
            ->get();
        // Uma linha por fiscalização, na regra da D5 (situação, pausa, resultado); poucas por D5.
        $fiscal = $productions->map(function (Production $p) {
            $row  = D5ProductionTimeline::rows(collect([$p]))[0];
            $done = $row['state'] === D5ProductionTimeline::DONE;

            return [
                'title'  => $p->d5 ? 'Fiscalização da D5' : 'Fiscalização do informe',
                'at'     => $done ? $row['doneAt'] : $row['assignedAt'],
                'who'    => $row['user'] ? 'Fiscal: ' . $row['user'] : null,
                'text'   => $done ? (filled($row['resultInfo']) ? trim((string) $row['resultInfo']) : null) : ($row['state'] === D5ProductionTimeline::PAUSED ? ($row['pause']['info'] ?? null) : null),
                'tone'   => $done ? self::conclusionTone($row['result']) : $row['tone'],
                'icon'   => $row['node'],
                'motion' => $row['motion'],
                'badge'  => $done
                    ? ['label' => self::conclusionLabel($row['result']), 'tone' => self::conclusionTone($row['result']), 'icon' => 'ri-checkbox-circle-line']
                    : ['label' => $row['label'], 'tone' => $row['tone'], 'icon' => $row['icon']],
            ];
        });

        $mark = fn (string $title, $at, string $tone, string $icon, ?string $text = null) => ['title' => $title, 'at' => $at, 'who' => null, 'text' => $text, 'tone' => $tone, 'icon' => $icon, 'motion' => '', 'badge' => null];

        $marks = collect([
            $mark('D5' . ($five->note_d5 ? ' nº ' . $five->note_d5 : '') . ' aberta', $five->created_at, 'amber', 'ri-error-warning-fill', $five->description ?: null),
            $five->dispatch_at ? $mark('D5 despachada para a sua empresa', $five->dispatch_at, 'blue', 'ri-send-plane-fill') : null,
            $five->completed_at ? $mark('D5 concluída pela sua empresa', $five->completed_at, 'teal', 'ri-check-double-line') : null,
        ])->filter();

        return $fiscal->concat($marks)->filter(fn ($i) => $i['at'])->sortBy(fn ($i) => \Carbon\Carbon::parse($i['at'])->timestamp)->values();
    }

    private static function conclusionLabel(?string $conclusion): string
    {
        return match ($conclusion) {
            null, '' => 'Concluída',
            'reject'                     => 'Informe rejeitado',
            'FISCALIZADO SEM PENDENCIAS' => 'Fiscalizado sem pendências',
            'FISCALIZADO COM PENDENCIAS' => 'Fiscalizado com pendências',
            'RESOLVIDO'                  => 'Resolvido',
            'NAO RESOLVIDO'              => 'Não resolvido',
            'OBRA NAO EXECUTADA'         => 'Obra não executada',
            default                      => mb_convert_case(mb_strtolower($conclusion), MB_CASE_TITLE),
        };
    }

    private static function conclusionTone(?string $conclusion): string
    {
        return match ($conclusion) {
            'FISCALIZADO SEM PENDENCIAS', 'RESOLVIDO' => 'green',
            'FISCALIZADO COM PENDENCIAS' => 'amber',
            'NAO RESOLVIDO', 'OBRA NAO EXECUTADA', 'reject' => 'red',
            default => 'muted',
        };
    }
}
