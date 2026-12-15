<?php

namespace App\Services\ProjectValidation;

use App\Custom\Notestatus;
use App\Models\Note;
use App\Services\Process\ProcessClock;
use App\Support\Ops\{RowState, Tone};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Linha pronta das telas da Validação de projetos (a view só desenha). Carrega as relações só para as notas recebidas
 * (a página), com os arquivos e os ids de ADS tácita numa consulta por página, nunca por linha.
 */
final class ProjectValidationRowPresenter
{
    /**
     * @param iterable<Note> $notes
     * @return array{rows: Collection<int, array<string, mixed>>, tacitFileIds: array<int|string, int>}
     */
    public static function present(iterable $notes, string $kind, bool $withFiles = true): array
    {
        $notes = collect($notes);

        if ($notes->isEmpty()) {
            return ['rows' => collect(), 'tacitFileIds' => []];
        }

        $relations = ProjectValidationQuery::relations($kind);

        if ($withFiles) {
            $relations[] = 'Files.note:id,note';
            $relations[] = 'Files.service:uuid,service';
        }

        (new \Illuminate\Database\Eloquent\Collection($notes->all()))->load($relations);

        $tacitFileIds = $withFiles ? self::tacitFileIds($notes) : [];

        // Dias úteis do controle: um relógio (feriados lidos uma vez) para a página inteira, nunca um por célula.
        $clock = $kind === ProjectValidationQuery::CONTROL ? app(ProcessClock::class)->usingBusinessDays(true) : null;

        return [
            'rows'         => $notes->map(fn (Note $note) => self::row($note, $kind, $clock))->values(),
            'tacitFileIds' => $tacitFileIds,
        ];
    }

    /** @return array<string, mixed> */
    public static function row(Note $note, string $kind, ?ProcessClock $clock = null): array
    {
        $business = fn ($date) => $clock && $date ? $clock->daysBetween($date, now()) : null;

        $approval   = $note->Approval;
        $lastOrder  = $note->Orders->last();
        $contractor = $lastOrder?->Operations->first()?->cenTrab;
        $isOv       = (int) $note->type_note === 2;
        $reclaim    = $kind === ProjectValidationQuery::CONTROL ? $approval?->Reclaims->sortBy('id')->last() : null;
        $viability  = $kind === ProjectValidationQuery::HISTORY ? $note->Viabilities->last() : null;

        $row = [
            'id'          => $note->id,
            'note'        => (string) $note->note,
            'isOv'        => $isOv,
            'is45'        => (bool) $note->is45,
            'orders'      => $note->Orders->pluck('ordem')->filter()->values()->all(),
            'files'       => $note->relationLoaded('Files') ? $note->Files : null,
            'rubrica'     => $note->rubrica,
            'priority'    => $note->txpriority,
            'group'       => $note->group5,
            'city'        => $note->lexp,
            'contractor'  => $contractor,
            'status'      => $isOv ? (string) $note->nstats : $note->centerjob,
            'statusAt'    => $note->dt_status,
            'validator'   => $approval?->User?->name,
            'validatorId' => $approval?->user_id,
            'assumedAt'   => $approval?->created_at,
            'state'       => $approval ? RowState::ASSIGNED : RowState::FREE,
        ];

        if ($kind === ProjectValidationQuery::CONTROL) {
            $row['statusBusinessDays']  = $business($note->dt_status);
            $row['assumedBusinessDays'] = $business($approval?->created_at);
            $row['reclaim']             = $reclaim ? [
                'category'  => $reclaim->category,
                'at'        => $reclaim->created_at,
                'days'      => $business($reclaim->created_at),
                'completed' => (bool) $reclaim->completed,
                'status'    => $reclaim->Production
                    ? ['label' => Notestatus::status($reclaim->Production->status)->status, 'tone' => Tone::forProductionStatus($reclaim->Production->status)]
                    : ['label' => 'Não despachado', 'tone' => 'muted'],
            ] : null;
        }

        if ($kind === ProjectValidationQuery::HISTORY) {
            $row['tacit']      = (bool) $approval?->tacit;
            $row['approvedAt'] = $approval?->approved_at;
            $row['hiredAt']    = $viability && $viability->hired ? $viability->hired_at : null;
            $row['returnedAt'] = $viability?->returned_at;
        }

        return $row;
    }

    /** Arquivos de ADS tácita entre os arquivos da página (uma consulta), para o `<x-files.select-download-list>`. */
    private static function tacitFileIds(Collection $notes): array
    {
        $ids = $notes->flatMap(fn (Note $note) => $note->Files->pluck('id'))->all();

        if (!$ids) {
            return [];
        }

        return DB::table('adsforms_files as af')
            ->join('adsforms as a', 'a.id', '=', 'af.adsform_id')
            ->whereIn('af.file_id', $ids)
            ->where('a.tacit', true)
            ->whereNotNull('a.work_report_id')
            ->pluck('af.file_id')
            ->flip()
            ->all();
    }
}
