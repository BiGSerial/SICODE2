<?php

namespace App\Services\Design;

use App\Models\{Note, Production, Service};
use App\Support\Ops\SapUnchanged;
use Carbon\Carbon;

class BlockEvaluator
{
    public const FREE         = 0;
    public const HOLD_BLUE    = 1;
    public const HOLD_YELLOW  = 2;
    public const HOLD_GREEN   = 3;
    public const HOLD_RED     = 4;
    public const HOLD_INCONST = 5;

    private function dateEq(mixed $a, mixed $b): bool
    {
        if ($a === null && $b === null) {
            return true;
        }

        if ($a === null || $b === null) {
            return false;
        }

        try {
            $ca = $a instanceof Carbon ? $a : Carbon::parse($a);
            $cb = $b instanceof Carbon ? $b : Carbon::parse($b);

            return $ca->equalTo($cb);
        } catch (\Throwable $e) {
            // fallback por string (último caso)
            return (string)$a === (string)$b;
        }
    }

    /**
     * Se ambos forem “numéricos”, compara como int.
     * Caso contrário, normaliza para string trimada e compara.
     */
    private function statusEq(mixed $a, mixed $b): bool
    {
        if ($a === null && $b === null) {
            return true;
        }

        if ($a === null || $b === null) {
            return false;
        }

        $aIsNum = is_numeric($a);
        $bIsNum = is_numeric($b);

        if ($aIsNum && $bIsNum) {
            return (int)$a === (int)$b;
        }

        return trim((string)$a) === trim((string)$b);
    }

    public function evaluate(Note $note, Service $service): array
    {
        $prod      = $this->latestProductionForService($note, $service->uuid);
        $prodCount = $this->countProductionsForService($note, $service->uuid);

        // 1) n sem p => FREE
        if (!$prod) {
            return $this->res(self::FREE, true, 'no_production');
        }

        // 2) Comparações conforme regra
        $dtEqual     = $this->dateEq($prod->dt_note ?? null, $note->dt_status ?? null);
        $dtDifferent = !$dtEqual;

        [$noteStatus, $prodStatus] = $this->resolveStatuses($note, $prod);
        $statusEqual               = $this->statusEq($prodStatus, $noteStatus);
        $statusDifferent           = !$statusEqual;

        $completed = (bool)($prod->completed ?? false);
        $confirmed = (bool)($prod->confirmed ?? false);

        // 3) DIFERENTES + completed + confirmed => FREE
        if (($dtDifferent || $statusDifferent) && $completed && $confirmed) {
            return $this->res(self::FREE, true, 'different_and_completed_confirmed', $prod, $prodCount);
        }

        // 3a) Desenho na Análise de Projeto (SAP parado de propósito, à espera do analista): concluída, não está com o usuário nem
        //     é esquecimento de SAP. Reprovada (31) ou liberada para finalizar (32): voltou para o usuário.
        if ($dtEqual && $statusEqual && $completed) {
            $status = (int) ($prod->status ?? 0);

            if ($status === Production::STATUS_IN_PROJECT_REVIEW) {
                return $this->res(self::HOLD_GREEN, false, 'in_project_review', $prod, $prodCount);
            }

            if (in_array($status, [Production::STATUS_REJECTED_PROJECT_REVIEW, Production::STATUS_RELEASED_TO_FINISH], true)) {
                return $this->res(self::HOLD_BLUE, false, 'project_review_returned', $prod, $prodCount);
            }
        }

        // 3b) RI, D5 e status SAP 98, 99 e (temporário) 29: o SAP não vai mudar por causa da atividade, então a finalizada não fica presa a quem fez.
        if ($dtEqual && $statusEqual && $completed && SapUnchanged::exempt($prod, $note)) {
            return $confirmed
                ? $this->res(self::FREE, true, 'completed_sap_exempt', $prod, $prodCount)
                : $this->res(self::HOLD_GREEN, false, 'same_completed_not_confirmed', $prod, $prodCount);
        }

        // 4) IGUAIS + completed + confirmed => RED
        if ($dtEqual && $statusEqual && $completed && $confirmed) {
            return $this->res(self::HOLD_RED, true, 'same_and_completed_confirmed', $prod, $prodCount);
        }

        // 5) IGUAIS + completed + !confirmed => GREEN (produção finalizada)
        if ($dtEqual && $statusEqual && $completed && !$confirmed) {
            return $this->res(self::HOLD_GREEN, false, 'same_completed_not_confirmed', $prod, $prodCount);
        }

        // 6) Sem usuário atribuído => YELLOW
        if (empty($prod->user_id)) {
            return $this->res(self::HOLD_YELLOW, false, 'production_without_assignment', $prod, $prodCount);
        }

        // 7) status==2 e !completed => BLUE
        if ((int)($prod->status ?? 0) === 2 && !$completed) {
            return $this->res(self::HOLD_BLUE, false, 'production_status_2_not_completed', $prod, $prodCount);
        }

        if ($dtDifferent && $completed && !$confirmed) {
            return $this->res(self::HOLD_INCONST, false, 'production_completed_waiting_confirmation', $prod, $prodCount);
        }

        // 8) Aberto genérico => BLUE
        return $this->res(self::HOLD_INCONST, false, 'prod_inconst_open_generic', $prod, $prodCount);
    }

    private function latestProductionForService(Note $note, string $serviceUuid): ?Production
    {
        if ($note->relationLoaded('Productions')) {
            return $note->Productions
                ->where('service_id', $serviceUuid)
                ->reject(fn ($p) => (bool) $p->d5)
                ->sortByDesc(fn ($p) => $p->updated_at ?? $p->created_at)
                ->first();
        }

        // Produção de RI (`d5`) é veículo do Retorno Interno, não a atividade da Nota: não bloqueia nem libera o
        // trabalho normal (docs/ri/PLANO_RI.md §3.4 e §3.8).
        return Production::where('note_id', $note->id)
            ->where('service_id', $serviceUuid)
            ->where(fn ($q) => $q->where('d5', false)->orWhereNull('d5'))
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->first();
    }

    private function countProductionsForService(Note $note, string $serviceUuid): int
    {
        if ($note->relationLoaded('Productions')) {
            return $note->Productions
                ->where('service_id', $serviceUuid)
                ->reject(fn ($p) => (bool) $p->d5)
                ->count();
        }

        return Production::where('note_id', $note->id)
            ->where('service_id', $serviceUuid)
            ->where(fn ($q) => $q->where('d5', false)->orWhereNull('d5'))
            ->count();
    }

    /**
     * Comparação por type_note:
     *  - type_note == 1: n.centerjob  vs p.centroTrab no ES; no SP, n.nstats vs p.status_note
     *  - type_note == 2: n.nstats     vs p.status_note
     *  - fallback:       n.nstats     vs p.status_note
     */
    private function resolveStatuses(Note $note, Production $prod): array
    {
        $type = (int)($note->type_note ?? 0);

        if ($type === 1 && SapUnchanged::noteComparesCenter()) {
            $noteStatus = $note->centerjob ?? null;
            $prodStatus = $prod->centroTrab ?? null;
        } elseif ($type === 2) {
            $noteStatus = $note->nstats ?? null;
            $prodStatus = $prod->status_note ?? null;
        } else {
            $noteStatus = $note->nstats ?? null;
            $prodStatus = $prod->status_note ?? null;
        }

        return [$noteStatus, $prodStatus];
    }

    /**
     * Igualdade tolerante:
     * - null == null => true
     * - null != valor => false
     * - compara por === quando ambos não nulos (evita coerção indesejada)
     */
    private function eq(mixed $a, mixed $b): bool
    {
        if ($a === null && $b === null) {
            return true;
        }

        if ($a === null || $b === null) {
            return false;
        }

        return $a === $b;
    }

    private function res(int $block, bool $command, string $reason, ?Production $prod = null, int $count = 0): array
    {
        return [
            'block'      => $block,
            'command'    => $command,
            'color'      => $this->colorFor($block),
            'reason'     => $reason,
            'production' => $prod,
            'count'      => $count,
        ];
    }

    private function colorFor(int $block): string
    {
        return match ($block) {
            self::FREE         => '',
            self::HOLD_BLUE    => 'table-primary',
            self::HOLD_YELLOW  => 'table-warning',
            self::HOLD_GREEN   => 'table-success',
            self::HOLD_RED     => 'table-danger',
            self::HOLD_INCONST => 'table-secondary',
            default            => '',
        };
    }
}
