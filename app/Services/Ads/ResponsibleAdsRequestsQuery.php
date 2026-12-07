<?php

namespace App\Services\Ads;

use App\Enum\AdsRequestStatus;
use App\Models\{AdsRequest, Company, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Consultas das "Solicitações de ADS" internas (Responsável e Engenharia, componente `Responsible\AdsRequests`):
 * a tela e o Excel do histórico leem daqui, então nunca divergem.
 *
 * Visibilidade (a mesma da tela antiga): as listas mostram as solicitações de todas as empresas; o filtro Empresa só reduz.
 * As empresas que o usuário pode usar para PEDIR são as de `companyOptions()`.
 */
class ResponsibleAdsRequestsQuery
{
    /** @return array<int, string> */
    public static function terminalStatuses(): array
    {
        return [AdsRequestStatus::DONE->value, AdsRequestStatus::CANCELED->value, AdsRequestStatus::FAILED->value];
    }

    /** Tom do selo de cada situação (`<x-ops.badge>`). */
    public const TONES = [
        'QUEUED'      => 'muted',
        'IN_PROGRESS' => 'blue',
        'RETRY'       => 'amber',
        'FAILED'      => 'red',
        'CANCELED'    => 'muted',
        'DONE'        => 'green',
    ];

    /** Em andamento: tudo o que não terminou, do mais novo para o mais antigo. */
    public function active(string $search = ''): Builder
    {
        $query = AdsRequest::query()
            ->with(['note', 'company', 'requestedBy'])
            ->whereNotIn('status', self::terminalStatuses());

        $this->applySearch($query, $search);

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * Histórico: concluídas, com falha ou canceladas.
     *
     * @param array{search?: string, start?: ?string, end?: ?string, companies?: array<int, string>} $f
     */
    public function history(array $f): Builder
    {
        $query = AdsRequest::query()
            ->with(['note', 'company', 'requestedBy'])
            ->whereIn('status', self::terminalStatuses());

        $this->applySearch($query, (string) ($f['search'] ?? ''));

        if ($companies = array_values(array_filter((array) ($f['companies'] ?? [])))) {
            $query->whereIn('company_id', $companies);
        }

        if (!empty($f['start'])) {
            $query->whereDate('created_at', '>=', $f['start']);
        }

        if (!empty($f['end'])) {
            $query->whereDate('created_at', '<=', $f['end']);
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Contagem das duas abas numa consulta agrupada só (sem busca nem filtros). */
    public function tabCounts(): array
    {
        $terminal = self::terminalStatuses();
        $in       = implode(',', array_fill(0, count($terminal), '?'));

        $row = AdsRequest::query()
            ->selectRaw("COALESCE(SUM(status NOT IN ({$in})), 0) as active_total", $terminal)
            ->selectRaw("COALESCE(SUM(status IN ({$in})), 0) as history_total", $terminal)
            ->first();

        return ['active' => (int) $row->active_total, 'history' => (int) $row->history_total];
    }

    /** Empresas em nome das quais o usuário pode pedir ADS (superadm e gerente: todas; os demais: as suas). */
    public function companyOptions(?User $user): Collection
    {
        if (!$user) {
            return collect();
        }

        if ($user->superadm || $user->management) {
            return Company::query()->orderBy('name')->get(['id', 'name']);
        }

        $companies = collect();

        if ($user->Companies && $user->Companies->isNotEmpty()) {
            $companies = $companies->merge($user->Companies);
        }

        if ($user->Company) {
            $companies->push($user->Company);
        }

        return $companies->unique('id')->sortBy('name')->values();
    }

    /** @return array<int, string> notas da busca (uma = parte do número; várias = números inteiros) */
    public static function terms(?string $value): array
    {
        return collect(preg_split('/[\s,;]+/', trim((string) $value)) ?: [])
            ->map(fn ($term) => trim((string) $term))
            ->filter(fn ($term) => $term !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function applySearch(Builder $query, string $search): void
    {
        $terms = self::terms($search);

        if (!$terms) {
            return;
        }

        $query->whereHas('note', function ($q) use ($terms) {
            if (count($terms) === 1) {
                $q->where('note', 'like', '%' . $terms[0] . '%');

                return;
            }

            $q->whereIn('note', $terms);
        });
    }
}
