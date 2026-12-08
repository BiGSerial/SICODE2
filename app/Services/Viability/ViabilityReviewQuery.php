<?php

namespace App\Services\Viability;

use App\Models\{TacitComment, User, Viability};
use Illuminate\Database\Eloquent\Builder;

/**
 * Consulta única das telas "Avaliação de justificativas" e "Retorno interno" da viabilidade (Responsável e Engenharia):
 * a tela, a contagem e o Excel leem daqui, para nunca divergirem. O escopo de visibilidade vem sempre do usuário
 * (`visibleUserIdsForWork`, superadm vê tudo), nunca de parâmetro; filtro que o perfil não tem é ignorado.
 *
 * Busca: um termo = parte da Nota/OV ou da ordem (LIKE, como a tela legada); vários termos (busca em massa) = número exato.
 */
final class ViabilityReviewQuery
{
    /**
     * @param array<int, string>                $terms   termos de busca já separados
     * @param array<string, array<int, string>> $filters filtros normalizados pelo componente (`WithListFilters`)
     */
    public function __construct(
        private readonly User $user,
        private readonly ViabilityReviewProfile $profile,
        private readonly array $terms = [],
        private readonly array $filters = [],
    ) {
    }

    /** Separa o texto da busca (linha, vírgula, ponto e vírgula ou espaço) em termos únicos, sem vazios. */
    public static function parseTerms(?string $text): array
    {
        return array_values(array_unique(array_filter(
            array_map('trim', preg_split('/[\s,;]+/u', (string) $text) ?: []),
            fn ($term) => $term !== '',
        )));
    }

    /** Justificativas de ADS tácita aguardando avaliação (nem deferidas nem indeferidas), da mais recente para a mais antiga. */
    public function justifications(): Builder
    {
        $query = $this->pendingJustifications(Viability::query());

        $this->applyScope($query);
        $this->applySearch($query);
        $this->applyFilters($query);

        return $query
            ->orderByDesc(
                TacitComment::query()->select('justified_at')
                    ->whereColumn('tacit_comments.viability_id', 'viabilities.id')
                    ->where('granted', false)
                    ->where('dismissed', false)
                    ->orderByDesc('justified_at')
                    ->limit(1)
            )
            ->orderByDesc('viabilities.id');
    }

    /** Uma viabilidade com justificativa pendente, dentro do escopo do usuário (sem busca nem filtros): base das ações. */
    public function pendingJustification(int $viabilityId): ?Viability
    {
        $query = $this->pendingJustifications(Viability::query()->whereKey($viabilityId));

        return $this->applyScope($query)->first();
    }

    /** Viabilidades rejeitadas cujo retorno interno (Reclaim) já foi concluído, aguardando a decisão. */
    public function internReturns(): Builder
    {
        $query = Viability::query()
            ->where('viabilities.rejected', true)
            ->whereHas('Reclaims', fn ($q) => $q->where('reclaims.completed', true));

        // Recorte de cada perfil, preservado da tela legada (ver ViabilityReviewProfile).
        if ($this->profile->isEngineer()) {
            $query->where('viabilities.completed', false);
        } else {
            $query->where('viabilities.status', ViabilityReviewProfile::STATUS_RI_CONCLUDED);
        }

        $this->applyScope($query);
        $this->applySearch($query, true);
        $this->applyFilters($query);

        return $query->orderBy('viabilities.updated_at')->orderBy('viabilities.id');
    }

    /** Relações da linha (carregadas uma vez para a página, nunca por linha). */
    public static function justificationRelations(ViabilityReviewProfile $profile): array
    {
        $files = $profile->justificationFiles() === 'viability'
            ? ['Files.service', 'Files.note:id,note']
            : ['Note.Files.service', 'Note.Files.note:id,note'];

        return array_merge([
            'Note:id,note,rubrica,lexp,client,material,group2',
            'Note.Orders:id,note_id,ordem,statusSist',
            'Justification.User:id,name',
            'Company:id,name',
        ], $files);
    }

    public static function internReturnRelations(): array
    {
        return [
            'Note:id,note,rubrica,lexp',
            'Note.Orders:id,note_id,ordem,statusSist',
            'Note.Files.service',
            'Note.Files.note:id,note',
            'Orders:id,note_id,ordem',
            'Form:id,viability_id,reason',
            'Engineer:id,name,email',
            'Company:id,name',
        ];
    }

    private function pendingJustifications(Builder $query): Builder
    {
        return $query
            ->where('viabilities.tacit', true)
            ->whereHas('Justification', fn ($q) => $q->where('granted', false)->where('dismissed', false));
    }

    private function applyScope(Builder $query): Builder
    {
        if (!$this->user->superadm) {
            $query->whereIn('viabilities.engineer_id', $this->user->visibleUserIdsForWork());
        }

        return $query;
    }

    private function applySearch(Builder $query, bool $viabilityOrders = false): void
    {
        if (!$this->terms) {
            return;
        }

        if (count($this->terms) === 1) {
            $like = '%' . $this->terms[0] . '%';

            $query->where(function ($q) use ($like, $viabilityOrders) {
                $q->whereHas('Note', fn ($n) => $n->where('notes.note', 'like', $like))
                    ->orWhereHas('Note.Orders', fn ($o) => $o->where('orders.ordem', 'like', $like))
                    ->when($viabilityOrders, fn ($x) => $x->orWhereHas('Orders', fn ($o) => $o->where('orders.ordem', 'like', $like)));
            });

            return;
        }

        $terms = $this->terms;

        $query->where(function ($q) use ($terms, $viabilityOrders) {
            $q->whereHas('Note', fn ($n) => $n->whereIn('notes.note', $terms))
                ->orWhereHas('Note.Orders', fn ($o) => $o->whereIn('orders.ordem', $terms))
                ->when($viabilityOrders, fn ($x) => $x->orWhereHas('Orders', fn ($o) => $o->whereIn('orders.ordem', $terms)));
        });
    }

    /** Empreiteira e Responsável na viabilidade (só onde o perfil tem); Rubrica, Município e Região na Nota. */
    private function applyFilters(Builder $query): void
    {
        $values = fn (string $key) => array_values(array_map('strval', (array) ($this->filters[$key] ?? [])));

        if ($this->profile->allows('filter_company') && ($company = $values('company'))) {
            $query->whereIn('viabilities.company_id', $company);
        }

        if ($this->profile->allows('filter_responsible') && ($responsible = $values('responsible'))) {
            $query->whereIn('viabilities.engineer_id', $responsible);
        }

        $rubrica = $values('rubrica');
        $city    = $values('city');
        $region  = $city ? [] : $values('region');

        if ($rubrica || $city || $region) {
            $query->whereHas('Note', function ($note) use ($rubrica, $city, $region) {
                $note->when($rubrica, fn ($q) => $q->whereIn('notes.rubrica', $rubrica))
                    ->when($city, fn ($q) => $q->whereIn('notes.lexp', $city))
                    ->when($region, fn ($q) => $q->whereHas('City', fn ($c) => $c->whereIn('regiao', $region)));
            });
        }
    }
}
