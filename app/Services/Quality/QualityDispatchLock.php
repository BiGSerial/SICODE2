<?php

namespace App\Services\Quality;

use App\Models\{Note, QualityProcess, Service};
use App\Services\Dispatch\DispatchException;
use App\Support\Errors\ErrorCode;

/**
 * Nota com processo de Qualidade aberto sai do despacho comum na atividade da Qualidade
 * (Levantamento/Desenho, conforme Qualidade > Critérios e atividades): quem despacha é o N1.
 * Inclui a Nota que a Gestão enviou ao N1 e ainda não tem atividade (AWAITING_N1_DISPATCH),
 * que o avaliador de bloqueio enxergava como livre.
 *
 * Uma instância por requisição (scoped): `preload()` faz uma consulta para a página inteira.
 */
class QualityDispatchLock
{
    /** @var array<int, QualityProcess|false> */
    private array $memo = [];

    private ?array $serviceIds = null;

    public function __construct(private readonly QualityActivities $activities)
    {
    }

    public function appliesTo(Service|string|null $service): bool
    {
        $uuid = $service instanceof Service ? $service->uuid : $service;

        return $uuid && in_array($uuid, $this->serviceIds ??= $this->activities->serviceIds(), true);
    }

    /** @param array<int, int> $noteIds */
    public function preload(array $noteIds, Service|string|null $service): void
    {
        if (!$this->appliesTo($service)) {
            return;
        }

        $missing = array_values(array_diff(array_map('intval', $noteIds), array_keys($this->memo)));

        if (!$missing) {
            return;
        }

        $found = QualityProcess::query()->active()->whereIn('note_id', $missing)->get()->keyBy('note_id');

        foreach ($missing as $id) {
            $this->memo[$id] = $found->get($id) ?? false;
        }
    }

    /** Processo aberto que trava o despacho desta Nota neste serviço (null = livre). */
    public function processFor(Note|int $note, Service|string|null $service): ?QualityProcess
    {
        if (!$this->appliesTo($service)) {
            return null;
        }

        $noteId = $note instanceof Note ? (int) $note->id : (int) $note;
        $this->preload([$noteId], $service);

        return $this->memo[$noteId] ?: null;
    }

    /** Barra o despacho comum com o código DXX-101. */
    public function assertDispatchable(Note|int $note, ?Service $service): void
    {
        if ($process = $this->processFor($note, $service)) {
            throw DispatchException::of(ErrorCode::NoteInQuality, $this->message($process, $service));
        }
    }

    public function message(QualityProcess $process, ?Service $service = null): string
    {
        $activity = $service?->service ?? 'esta atividade';

        return "Nota em processo de Qualidade ({$this->stateLabel($process)}): somente o N1 da Qualidade pode despachar {$activity}.";
    }

    /** Ex.: "1º ciclo · Aguardando despacho do N1". */
    public function stateLabel(QualityProcess $process): string
    {
        return trim(($process->phase?->short() ?? '') . ' · ' . ($process->state?->label() ?? 'em andamento'), ' ·');
    }
}
