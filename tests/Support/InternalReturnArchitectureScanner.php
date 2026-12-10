<?php

namespace Tests\Support;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Varre app/ atrás de código que mexe em RI fora do módulo (docs/ri/PLANO_RI.md §8).
 *
 * Comentários são removidos antes (token_get_all), então código comentado não conta.
 * Resultado: [regra => [arquivo relativo => ocorrências]].
 */
final class InternalReturnArchitectureScanner
{
    public const MODULE_DIR = 'app/Services/InternalReturn/';

    /** Regras para código FORA do módulo (ratchet: só podem diminuir). */
    public const OUTSIDE_RULES = [
        // Criar RI: só InternalReturns::request().
        // Nome de método no PHP não diferencia maiúsculas (`Reclaim::Create` também cria).
        'create' => '/\bReclaim::(?i:create|forceCreate|firstOrCreate|updateOrCreate|insert)\b'
            . '|\bnew\s+Reclaim\b'
            . '|->\s*[Rr]eclaims\s*\(\s*\)\s*->\s*(?i:create|createMany|firstOrCreate|updateOrCreate|save|saveMany)\b'
            . '|table\(\s*[\'"]reclaims[\'"]\s*\)\s*->\s*(?:insert|update|delete)/',
        // Produção marcada d5 (hoje é como o RI vira produção). O veículo do RI passa a ser do módulo.
        'd5_production' => '/[\'"]d5[\'"]\s*=>\s*(?:true|1)\b|->\s*d5\s*=\s*(?:true|1)\b/',
        // Qualquer contato com o RI (model, relação, propriedade, tabela). Leitura vai pelo InternalReturnQuery.
        'touch' => '/\bReclaim\b|->\s*[Rr]eclaims?\b|[\'"`]reclaims[.\'"`]/',
        // Caminho de despacho do RI: só o módulo chama.
        'dispatch_ri' => '/\bdispatchInternalReturn\s*\(/',
    ];

    /** Arquivos fora do módulo que pertencem a ele (dono da tabela ou ponto de integração). */
    public const OUTSIDE_ALLOWED = [
        'touch'       => ['app/Models/Reclaim.php'],
        'dispatch_ri' => ['app/Services/Dispatch/DispatchWorkflowService.php'],
        // DispatchWorkflowService::dispatchInternalReturn cria o veículo do RI a pedido do módulo.
        'd5_production' => ['app/Services/Dispatch/DispatchWorkflowService.php'],
    ];

    /** Regras para código DENTRO do módulo (sempre zero): o módulo não conhece UI nem as origens. */
    public const INSIDE_RULES = [
        'module_ui'     => '/\bApp\\\\Http\\\\|\bLivewire\\\\/',
        'module_origin' => '/\bApp\\\\Models\\\\(?:Viability|ViabilityApproval|External|HiringWaiting|Closure\w*)\b|\bApp\\\\Services\\\\(?:Closure|Viability|Engineers|HiringStatus)\\\\/',
    ];

    public function __construct(private readonly string $basePath)
    {
    }

    /** @return array<string, array<string, int>> */
    public function outside(): array
    {
        return $this->scan(self::OUTSIDE_RULES, fn (string $rel) => !str_starts_with($rel, self::MODULE_DIR), self::OUTSIDE_ALLOWED);
    }

    /** @return array<string, array<string, int>> */
    public function inside(): array
    {
        return $this->scan(self::INSIDE_RULES, fn (string $rel) => str_starts_with($rel, self::MODULE_DIR));
    }

    /** @return array<string, array<string, int>> */
    private function scan(array $rules, callable $include, array $allowed = []): array
    {
        $found = array_fill_keys(array_keys($rules), []);

        foreach ($this->files() as $rel => $path) {
            if (!$include($rel)) {
                continue;
            }

            $code = self::stripComments((string) file_get_contents($path));

            foreach ($rules as $rule => $regex) {
                if (in_array($rel, $allowed[$rule] ?? [], true)) {
                    continue;
                }

                $count = preg_match_all($regex, $code);

                if ($count > 0) {
                    $found[$rule][$rel] = $count;
                }
            }
        }

        foreach ($found as &$files) {
            ksort($files);
        }

        return $found;
    }

    /** @return array<string, string> caminho relativo => absoluto */
    private function files(): array
    {
        $root  = rtrim($this->basePath, '/') . '/app';
        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files['app/' . str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1))] = $file->getPathname();
            }
        }

        ksort($files);

        return $files;
    }

    public static function stripComments(string $code): string
    {
        $out = '';

        foreach (token_get_all($code) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    $out .= str_repeat("\n", substr_count($token[1], "\n"));

                    continue;
                }

                $out .= $token[1];
            } else {
                $out .= $token;
            }
        }

        return $out;
    }
}
