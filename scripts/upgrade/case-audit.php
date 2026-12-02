<?php

/**
 * Auditoria de caixa (maiúsculas/minúsculas) para o servidor Linux, onde o sistema de arquivos diferencia caixa e o
 * Windows/macOS não. Complementa o `composer dump-autoload --strict-psr --strict-ambiguous`, que só confere a
 * DECLARAÇÃO de cada classe; aqui também as REFERÊNCIAS:
 *   1. caminhos versionados que só diferem pela caixa (viram um só no Windows);
 *   2. classe/namespace x caminho do arquivo (PSR-4) em app/, database/ e tests/;
 *   3. referências App\…, Database\…, Tests\… (use, grupos {…}, ::class, strings) com caixa diferente da declarada;
 *   4. nomes de componentes Livewire que não resolvem para o arquivo exato;
 *   5. nomes de view (view(), @include, @extends, …) com caixa diferente do arquivo.
 *
 * Uso: php scripts/upgrade/case-audit.php            (sai com 1 se houver achado)
 * Teste: tests/Unit/Upgrade/CaseAuditTest.php (trava a reintrodução).
 */

namespace Sicode\Upgrade;

final class CaseAudit
{
    private const PSR4 = ['App\\' => 'app/', 'Database\\Factories\\' => 'database/factories/', 'Database\\Seeders\\' => 'database/seeders/', 'Tests\\' => 'tests/'];

    /** @var array<string, string> FQCN declarado => arquivo */
    private array $declared = [];

    /** @var array<string, string> lower(FQCN) => FQCN declarado */
    private array $declaredLower = [];

    /** @var array<string, true> lower(namespace) => namespace exato */
    private array $namespaces = [];

    /** @var list<string> */
    private array $files;

    /** @var array<string, string>|null lower(caminho) => caminho */
    private ?array $lowerIndex = null;

    public function __construct(private readonly string $root)
    {
        $out  = [];
        $code = 1;
        @exec('git -C ' . escapeshellarg($root) . ' ls-files -z 2>/dev/null', $out, $code);
        $files = $code === 0 ? array_values(array_filter(explode("\0", implode("\n", $out)))) : [];

        // sem git (ex.: container onde o worktree aponta para fora do volume): varre as pastas do código
        $this->files = $files ?: $this->scan(['app', 'bootstrap', 'config', 'database', 'resources', 'routes', 'tests']);
    }

    /** @return list<string> */
    private function scan(array $dirs): array
    {
        $files = [];

        foreach ($dirs as $dir) {
            if (!is_dir($this->root . '/' . $dir)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));

            foreach ($it as $file) {
                $path = substr($file->getPathname(), strlen($this->root) + 1);

                if (!preg_match('#(^|/)(node_modules|vendor)/|^bootstrap/cache/|^storage/#', $path)) {
                    $files[] = $path;
                }
            }
        }
        sort($files);

        return $files;
    }

    /** @return array<string, list<string>> */
    public function run(): array
    {
        $this->collectDeclarations();

        return array_filter([
            '1. caminhos que só diferem pela caixa'     => $this->caseCollisions(),
            '2. classe/namespace x caminho (PSR-4)'     => $this->psr4(),
            '3. referências de classe com caixa errada' => $this->classReferences(),
            '4. componentes Livewire sem arquivo exato' => $this->livewireReferences(),
            '5. views com caixa diferente do arquivo'   => $this->viewReferences(),
        ]);
    }

    private function collectDeclarations(): void
    {
        foreach ($this->phpFiles(['app/', 'database/', 'tests/']) as $file) {
            $tokens    = token_get_all((string) file_get_contents($this->root . '/' . $file));
            $namespace = '';
            $count     = count($tokens);

            for ($i = 0; $i < $count; $i++) {
                $t = $tokens[$i];

                if (!is_array($t)) {
                    continue;
                }

                if ($t[0] === T_NAMESPACE) {
                    $namespace = '';

                    for ($j = $i + 1; $j < $count && $tokens[$j] !== ';' && $tokens[$j] !== '{'; $j++) {
                        if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_NAME_QUALIFIED, T_STRING], true)) {
                            $namespace .= $tokens[$j][1];
                        }
                    }
                }

                if (in_array($t[0], [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true)) {
                    // ignora `::class` e `new class`
                    $k = $i - 1;
                    while ($k >= 0 && is_array($tokens[$k]) && $tokens[$k][0] === T_WHITESPACE) {
                        $k--;
                    }

                    if (isset($tokens[$k]) && (is_array($tokens[$k]) ? in_array($tokens[$k][0], [T_DOUBLE_COLON, T_NEW], true) : false)) {
                        continue;
                    }

                    for ($j = $i + 1; $j < $count; $j++) {
                        if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
                            $fqcn                                   = ltrim($namespace . '\\' . $tokens[$j][1], '\\');
                            $this->declared[$fqcn]                  = $file;
                            $this->declaredLower[strtolower($fqcn)] = $fqcn;

                            break;
                        }

                        if ($tokens[$j] === '{' || $tokens[$j] === '(') {
                            break;
                        }
                    }
                }
            }
        }

        foreach (array_keys($this->declared) as $fqcn) {
            $parts = explode('\\', $fqcn);
            while (array_pop($parts) !== null && $parts) {
                $this->namespaces[strtolower(implode('\\', $parts))] = implode('\\', $parts);
            }
        }
    }

    /** @return list<string> */
    private function caseCollisions(): array
    {
        $seen = [];

        foreach ($this->files as $file) {
            $parts = explode('/', $file);

            for ($n = 1; $n <= count($parts); $n++) {
                $path                           = implode('/', array_slice($parts, 0, $n));
                $seen[strtolower($path)][$path] = true;
            }
        }
        $out = [];

        foreach ($seen as $variants) {
            if (count($variants) > 1) {
                $out[] = implode('  ≠  ', array_keys($variants));
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function psr4(): array
    {
        $out = [];

        foreach ($this->declared as $fqcn => $file) {
            foreach (self::PSR4 as $prefix => $dir) {
                if (str_starts_with($file, $dir) && str_starts_with($fqcn, $prefix)) {
                    $expected = $dir . str_replace('\\', '/', substr($fqcn, strlen($prefix))) . '.php';

                    if ($expected !== $file) {
                        $out[] = "{$fqcn} em {$file} (esperado {$expected})";
                    }

                    continue 2;
                }

                if (str_starts_with($file, $dir) && strtolower(substr($fqcn, 0, strlen($prefix))) === strtolower($prefix)) {
                    $out[] = "{$fqcn} em {$file} (prefixo de namespace com caixa errada)";

                    continue 2;
                }
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function classReferences(): array
    {
        $out = [];

        foreach ($this->sourceFiles() as $file) {
            $code = (string) file_get_contents($this->root . '/' . $file);

            foreach ($this->referencedNames($code) as [$name, $line]) {
                $name = trim($name, '\\');

                if (!preg_match('/^(App|Database|Tests)\\\\/i', $name)) {
                    continue;
                }

                if (isset($this->declared[$name]) || in_array($name, $this->namespaces, true)) {
                    continue;
                }
                $lower = strtolower($name);

                if (isset($this->declaredLower[$lower])) {
                    $out[] = "{$file}:{$line}  {$name}  →  {$this->declaredLower[$lower]}";
                } elseif (isset($this->namespaces[$lower])) {
                    $out[] = "{$file}:{$line}  namespace {$name}  →  {$this->namespaces[$lower]}";
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** @return iterable<array{0: string, 1: int}> */
    private function referencedNames(string $code): iterable
    {
        // grupos: use App\Models\{A, B as C};
        if (preg_match_all('/\b((?:App|Database|Tests)\\\\[A-Za-z0-9_\\\\]*)\\\\\{([^}]+)\}/i', $code, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[1] as $i => [$base, $offset]) {
                foreach (explode(',', $m[2][$i][0]) as $item) {
                    $item = trim((string) preg_replace('/\s+as\s+\w+$/i', '', trim($item)));

                    if ($item !== '') {
                        yield [$base . '\\' . $item, substr_count($code, "\n", 0, $offset) + 1];
                    }
                }
            }
        }

        // nomes qualificados soltos (código, ::class, strings com \ ou \\)
        if (preg_match_all('/(?<![A-Za-z0-9_])\\\\{0,2}((?:App|Database|Tests)(?:\\\\{1,2}[A-Za-z_][A-Za-z0-9_]*)+)(?!\\\\{1,2}\{)/i', $code, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[1] as [$name, $offset]) {
                yield [str_replace('\\\\', '\\', $name), substr_count($code, "\n", 0, $offset) + 1];
            }
        }
    }

    /** @return list<string> */
    private function livewireReferences(): array
    {
        $base     = 'app/Http/Livewire/';
        $out      = [];
        $patterns = [
            '/@livewire\(\s*[\'"]([a-z0-9._\-]+)[\'"]/i',
            '/<livewire:([a-z0-9._\-]+)/i',
            '/Livewire::test\(\s*[\'"]([a-z0-9._\-]+)[\'"]/i',
            '/(?:dispatchTo|emitTo|\$dispatchTo|\$emitTo)\(\s*[\'"]([a-z0-9._\-]+)[\'"]/i',
        ];

        foreach ($this->sourceFiles(true) as $file) {
            $code = (string) file_get_contents($this->root . '/' . $file);

            foreach ($patterns as $pattern) {
                if (!preg_match_all($pattern, $code, $m, PREG_OFFSET_CAPTURE)) {
                    continue;
                }

                foreach ($m[1] as [$name, $offset]) {
                    if (str_contains($name, '{') || str_contains($name, '$')) {
                        continue;
                    }
                    $class = implode('/', array_map(fn ($s) => str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $s))), explode('.', $name)));
                    $path  = $base . $class . '.php';

                    if (in_array($path, $this->files, true) || in_array($base . $class . '/Index.php', $this->files, true)) {
                        continue;
                    }
                    $match = $this->caseInsensitive($path);

                    if ($match !== null) {
                        $out[] = "{$file}:" . (substr_count($code, "\n", 0, $offset) + 1) . "  '{$name}' → {$path} não existe; existe {$match}";
                    }
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** @return list<string> */
    private function viewReferences(): array
    {
        $out     = [];
        $pattern = '/(?:\bview\(|@include(?:If|When|First)?\(|@extends\(|@component\(|View::make\(|->view\()\s*[\'"]([A-Za-z0-9._\-\/]+)[\'"]/';

        foreach ($this->sourceFiles(true) as $file) {
            $code = (string) file_get_contents($this->root . '/' . $file);

            if (!preg_match_all($pattern, $code, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            foreach ($m[1] as [$name, $offset]) {
                if (str_contains($name, '::')) {
                    continue;
                }
                $path = 'resources/views/' . str_replace('.', '/', $name) . '.blade.php';

                if (in_array($path, $this->files, true) || in_array(substr($path, 0, -10) . '.php', $this->files, true)) {
                    continue;
                }

                if (($match = $this->caseInsensitive($path)) !== null) {
                    $out[] = "{$file}:" . (substr_count($code, "\n", 0, $offset) + 1) . "  view '{$name}' → existe {$match}";
                }
            }
        }

        return array_values(array_unique($out));
    }

    private function caseInsensitive(string $path): ?string
    {
        if ($this->lowerIndex === null) {
            $this->lowerIndex = [];

            foreach ($this->files as $file) {
                $this->lowerIndex[strtolower($file)] = $file;
            }
        }

        return $this->lowerIndex[strtolower($path)] ?? null;
    }

    /** @return list<string> */
    private function phpFiles(array $dirs): array
    {
        return array_values(array_filter($this->files, fn ($f) => str_ends_with($f, '.php') && !str_ends_with($f, '.blade.php') && array_filter($dirs, fn ($d) => str_starts_with($f, $d))));
    }

    /** @return list<string> */
    private function sourceFiles(bool $withBlade = false): array
    {
        return array_values(array_filter($this->files, fn ($f) => (str_ends_with($f, '.php') || ($withBlade && str_ends_with($f, '.blade.php')))
            && preg_match('#^(app|bootstrap|config|database|resources|routes|tests)/#', $f) && !str_starts_with($f, 'scripts/')));
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $result = (new CaseAudit(dirname(__DIR__, 2)))->run();

    foreach ($result as $title => $items) {
        echo "\n{$title} (" . count($items) . ")\n";

        foreach ($items as $item) {
            echo "  {$item}\n";
        }
    }
    echo $result ? "\n" : "Nenhuma inconsistência de caixa.\n";

    exit($result ? 1 : 0);
}
