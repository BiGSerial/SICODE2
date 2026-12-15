<?php

namespace App\Services\Quality;

use App\Custom\RuleBuilder;
use App\Models\{Note, QualityPoolRule, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * O Pool é sempre uma QUERY de NOTAS (nada é persistido até a Gestão despachar).
 *
 * Regras FIXAS: Nota de tipo 1, não cancelada por completo, sem processo de Qualidade.
 * Regras CONFIGURÁVEIS (`quality_pool_rules`): mesmo modelo dos Serviços (coluna + condição + valor, com exclusão e 2ª condição).
 * Sem nenhuma regra configurada o Pool fica VAZIO de propósito (evita despachar todas as Notas por engano).
 */
class QualityEligibilityService
{
    public const FIXED_RULES = [
        'A Nota é do tipo 1.',
        'A Nota não foi cancelada integralmente.',
        'A Nota ainda não possui (nem possuiu) processo de Qualidade.',
        'A Nota não tem atividade aberta nas atividades escolhidas para a Qualidade.',
    ];

    public function rules()
    {
        return QualityPoolRule::query()->orderBy('id')->get();
    }

    /** @param Collection<int, QualityPoolRule>|null $rules regras a aplicar no lugar das salvas (prévia antes de salvar) */
    public function query(array $filters = [], ?Collection $rules = null): Builder
    {
        $rules ??= $this->rules();

        $query = Note::query()->excludeCanceledFullDone()->where('type_note', 1)->whereDoesntHave('QualityProcesses');

        if ($rules->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        RuleBuilder::applyRules($query, $rules);

        // Nota que já tem atividade aberta em alguma das atividades da Qualidade não entra no Pool.
        if ($serviceIds = app(QualityActivities::class)->serviceIds()) {
            $query->whereDoesntHave('Productions', fn ($production) => $production->whereIn('service_id', $serviceIds)->where('completed', false));
        }

        return $query
            ->when(!empty($filters['notes']), fn (Builder $q) => $q->where(fn ($w) => $w->whereIn('note', $filters['notes'])->orWhereIn('numPedido', $filters['notes'])))
            ->when($filters['note'] ?? null, fn (Builder $q, $term) => $q->where(fn ($w) => $w->where('note', 'like', "%{$term}%")->orWhere('numPedido', 'like', "%{$term}%")))
            ->orderBy('days_left')->orderBy('dt_status');
    }

    /** Quantas Notas o Pool teria com estas regras (sem argumento: com as salvas). */
    public function count(?Collection $rules = null): int
    {
        return $this->query([], $rules)->count();
    }

    /**
     * Cria ou altera um critério. Listas ("Está em", "Não está em") são gravadas como JSON; a 2ª condição só fica se estiver
     * completa e segue o tipo da regra (inclusão ou exclusão), para a frase da tela dizer exatamente o que o filtro faz.
     */
    public function saveRule(array $data, User $by, ?QualityPoolRule $rule = null): QualityPoolRule
    {
        $attributes = self::normalizeRule($data);

        if ($rule) {
            $rule->update($attributes);

            return $rule;
        }

        return QualityPoolRule::create($attributes + ['created_by' => $by->id]);
    }

    /** Atributos do critério a partir do formulário (também usado para montar a prévia sem gravar). */
    public static function normalizeRule(array $data): array
    {
        $exclusion = (bool) ($data['exclusion'] ?? false);
        $complete  = !empty($data['column_search2']) && !empty($data['condition2']) && trim((string) ($data['value2'] ?? '')) !== '';

        return [
            'column_search'  => $data['column_search'],
            'condition'      => $data['condition'],
            'value'          => self::normalizeValue($data['value'] ?? '', $data['condition']),
            'exclusion'      => $exclusion,
            'column_search2' => $complete ? $data['column_search2'] : null,
            'condition2'     => $complete ? $data['condition2'] : null,
            'value2'         => $complete ? self::normalizeValue($data['value2'], $data['condition2']) : null,
            'exclusion2'     => $complete && $exclusion,
        ];
    }

    /** @return array<int, string> valores de uma condição de lista, já separados */
    public static function listValues(?string $value): array
    {
        $decoded = json_decode((string) $value, true);
        $items   = is_array($decoded) ? $decoded : explode(',', (string) $value);

        return array_values(array_filter(array_map(fn ($v) => trim((string) $v), $items), 'strlen'));
    }

    private static function normalizeValue(?string $value, ?string $condition): string
    {
        return in_array($condition, ['Em', 'NaoEstaEm'], true) ? json_encode(self::listValues($value)) : trim((string) $value);
    }

    public function paginate(array $filters = [], int $perPage = 25)
    {
        return $this->query($filters)->paginate($perPage);
    }

    public function eligible(Note $note): bool
    {
        return $this->query()->whereKey($note->id)->exists();
    }
}
