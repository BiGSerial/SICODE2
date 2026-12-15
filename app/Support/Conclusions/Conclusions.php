<?php

namespace App\Support\Conclusions;

use App\Models\ActivityConclusion;
use Throwable;

/**
 * Opções de conclusão de cada atividade, vindas do cadastro (Administração → Categorias e motivos → Conclusões). Nenhuma view ou
 * componente lista conclusão à mão: usa `<x-conclusion-options list="…">` ou esta classe. Uma consulta por requisição.
 */
class Conclusions
{
    /** @var array<string, array<string, string>>|null lista => [valor => texto], só as ativas */
    private ?array $active = null;

    /** @return array<string, string> valor gravado => texto mostrado */
    public static function options(string $list): array
    {
        $lists = app(self::class)->load();

        // Lista que o banco não conhece (atividade nova no código, migration ainda não rodada): vale a de fábrica.
        return $lists[$list] ?? ConclusionDefaults::all()[$list]['options'] ?? [];
    }

    public static function isValid(string $list, ?string $value): bool
    {
        return filled($value) && array_key_exists($value, self::options($list));
    }

    /** Formato antigo do SelectOptions, para quem ainda lê objetos. @return list<object{reason: string, info: string, value: string}> */
    public static function objects(string $list): array
    {
        $objects = [];

        foreach (self::options($list) as $value => $label) {
            $objects[] = (object) ['reason' => $label, 'info' => $label, 'value' => (string) $value];
        }

        return $objects;
    }

    public function forget(): void
    {
        $this->active = null;
    }

    /** @return array<string, array<string, string>> */
    private function load(): array
    {
        if ($this->active !== null) {
            return $this->active;
        }

        try {
            $rows = ActivityConclusion::query()->with('ConclusionList:id,slug')->orderBy('display_order')->orderBy('id')->get();
        } catch (Throwable $e) {
            report($e);

            return $this->active = [];
        }

        $lists = [];

        foreach ($rows as $row) {
            $lists[$row->ConclusionList->slug] ??= [];

            if ($row->active) {
                $lists[$row->ConclusionList->slug][$row->value] = $row->name;
            }
        }

        return $this->active = $lists;
    }
}
