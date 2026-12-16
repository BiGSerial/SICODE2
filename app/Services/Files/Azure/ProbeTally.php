<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

use Throwable;

/**
 * Contadores do `sicode:storage-probe`. Um registro só é "verificado" quando o Azure respondeu sobre ele (existe ou não
 * existe); erro vai para a natureza dele (AzureFailure) e o registro conta como NÃO verificado, nunca como ausente.
 */
final class ProbeTally
{
    public const LABELS = [
        'selected'     => 'Registros selecionados',
        'verified'     => 'Verificados no Azure',
        'found'        => 'Encontrados no Azure',
        'missing'      => 'Ausentes no Azure',
        'local_only'   => '  dos ausentes: só no servidor',
        'nowhere'      => '  dos ausentes: em lugar nenhum',
        'unverified'   => 'Não verificados',
        'read'         => 'Conteúdo lido do Azure',
        'intact'       => 'Íntegros (SHA-256 confere)',
        'no_reference' => 'Sem referência para comparar',
        'divergent'    => 'Com divergência',
    ];

    /** Depois de tantas falhas sistêmicas seguidas, o resto fica como "não verificado" em vez de repetir o mesmo erro. */
    private const BREAK_AFTER = 3;

    private const EXAMPLES = 3;

    /** @var array<string, int> */
    private array $counts = [];

    /** @var array<string, int> */
    private array $errors = [];

    /** @var array<string, array{kind: string, message: string, count: int, examples: list<string>}> */
    private array $groups = [];

    private int $streak = 0;

    public function add(string $counter, int $by = 1): void
    {
        $this->counts[$counter] = $this->count($counter) + $by;
        $this->streak           = in_array($counter, ['verified', 'read'], true) ? 0 : $this->streak;
    }

    public function count(string $counter): int
    {
        return $this->counts[$counter] ?? 0;
    }

    public function error(Throwable $e, string $example): void
    {
        [$kind, $message] = AzureFailure::describe($e);
        $key              = $kind . '|' . $message;
        $this->groups[$key] ??= ['kind' => $kind, 'message' => $message, 'count' => 0, 'examples' => []];
        $this->groups[$key]['count']++;
        $this->errors[$kind] = $this->errorCount($kind) + 1;
        $this->streak        = in_array($kind, AzureFailure::SYSTEMIC, true) ? $this->streak + 1 : 0;

        if (count($this->groups[$key]['examples']) < self::EXAMPLES) {
            $this->groups[$key]['examples'][] = $example;
        }
    }

    public function errorCount(?string $kind = null): int
    {
        return $kind === null ? array_sum($this->errors) : ($this->errors[$kind] ?? 0);
    }

    /** @return array<string, array{kind: string, message: string, count: int, examples: list<string>}> */
    public function groups(): array
    {
        return $this->groups;
    }

    public function broken(): bool
    {
        return $this->streak >= self::BREAK_AFTER;
    }

    /** Nada foi verificado e a causa é a configuração: o comando sai com "configuração inválida". */
    public function blockedByConfiguration(): bool
    {
        return $this->count('selected') > 0 && $this->count('verified') === 0 && $this->errorCount(AzureFailure::CONFIGURATION) > 0;
    }
}
