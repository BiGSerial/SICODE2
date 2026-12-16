<?php

namespace App\Services\Hiring;

use App\Custom\Viabilitiesstatus;
use App\Models\{City, User, Viability};
use App\Support\Ops\Tone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Linha pronta da tela "Obras contratadas" (`Construction\Hiring\Histhiring`): só dados e tons semânticos; a view só desenha.
 * Espera as relações de `HiringHistoryQuery::pageRelations()` já carregadas para a página.
 */
final class HiringHistoryRowPresenter
{
    /**
     * @param iterable<Viability> $viabilities
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function rows(iterable $viabilities, ?User $user = null): Collection
    {
        $items   = collect($viabilities);
        $regions = self::regions($items);
        $actions = app(HiringHistoryActions::class);

        return $items->map(function (Viability $v) use ($regions, $user, $actions) {
            $note   = $v->Note;
            $orders = $note?->Orders ?? collect();

            return [
                'id'     => (int) $v->id,
                'note'   => (string) ($note?->note ?? ''),
                'isOv'   => (string) ($note?->type_note ?? '') === '2',
                'files'  => $note?->Files ?? collect(),
                'orders' => $orders->map(fn ($o) => [
                    'number'  => (string) $o->ordem,
                    'pending' => !self::op0010Confirmed($o),
                ])->values()->all(),
                'sentAt'      => $v->sended_at,
                'hiredAt'     => $v->hired_at,
                'returnedAt'  => $v->returned_at,
                'completedAt' => $v->completed_at,
                'company'     => (string) ($v->Company?->name ?? ''),
                'engineer'    => (string) ($v->Engineer?->name ?? ''),
                'rubrica'     => (string) ($note?->rubrica ?? ''),
                'region'      => (string) ($regions[(string) ($note?->nexp ?? '')] ?? ''),
                'city'        => (string) ($note?->lexp ?? ''),
                'status'      => self::status($v),
                'result'      => self::result($v),
                'rehired'     => (bool) $v->rehired,
                'canDelete'   => $user ? $actions->canDelete($user, $v) : false,
            ];
        });
    }

    /** Selo da situação da viabilidade (`Viabilitiesstatus`), em tom semântico. */
    public static function status(Viability $v): array
    {
        $status = Viabilitiesstatus::status($v->status);

        return ['label' => (string) $status->status, 'tone' => Tone::fromBootstrap($status->color ?? null)];
    }

    /** Resultado da viabilidade (antes a barra colorida à esquerda da linha): aprovada, rejeitada ou tácita. */
    public static function result(Viability $v): ?array
    {
        return match (true) {
            (bool) $v->tacit                     => ['label' => 'Tácita', 'tone' => 'amber', 'hint' => 'Viabilidade vencida tacitamente'],
            $v->approved && !$v->rejected        => ['label' => 'Aprovada', 'tone' => 'green', 'hint' => 'Viabilidade aprovada pela parceira'],
            !$v->approved && (bool) $v->rejected => ['label' => 'Rejeitada', 'tone' => 'red', 'hint' => 'Viabilidade rejeitada pela parceira'],
            default                              => null,
        };
    }

    /** A ordem tem a operação 0010 confirmada (CONF) no SAP? */
    private static function op0010Confirmed($order): bool
    {
        return $order->Operations->contains(fn ($op) => (string) $op->operacao === '0010'
            && str_starts_with(strtoupper(ltrim((string) $op->status)), 'CONF'));
    }

    /** Região de cada município da página (uma consulta). */
    private static function regions(Collection $items): array
    {
        $codes = $items->map(fn ($v) => $v->Note?->nexp)->filter()->unique()->values()->all();

        if ($codes === []) {
            return [];
        }

        return City::query()->whereIn('rdMunicipio', $codes)->pluck('regiao', 'rdMunicipio')->map(fn ($r) => (string) $r)->all();
    }

    /** Ids dos arquivos de ADS tácita da página (para o `x-files.select-download-list` não consultar por linha). */
    public static function tacitFileIds(Collection $rows): array
    {
        $ids = $rows->flatMap(fn ($row) => $row['files']->pluck('id'))->unique()->values()->all();

        if ($ids === []) {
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
