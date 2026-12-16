<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Search\{ScreenCatalog, ScreenIndex};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{File, Route};

/** Regera docs/BUSCA_LEVANTAMENTO.md: todas as telas, funcionalidades e tutoriais que a busca conhece, e o que ficou de fora com o motivo. */
class ScreensInventory extends Command
{
    protected $signature = 'screens:inventory';

    protected $description = 'Regera o levantamento de telas e funcionalidades da busca (docs/BUSCA_LEVANTAMENTO.md)';

    public function handle(ScreenIndex $index): int
    {
        // Um administrador que só existe na memória: enxerga tudo e não depende de ninguém do banco.
        $flags = array_fill_keys(['superadm', 'admin', 'management', 'operator', 'user', 'engineer', 'responsible', 'can_dispatch', 'analyst'], true);
        $user  = (new User())->forceFill($flags + ['id' => '00000000-0000-0000-0000-000000000000', 'name' => 'Levantamento', 'onlyparner' => false]);
        auth()->setUser($user);

        $entries = collect($index->for($user));
        $cell    = fn (string $text) => str_replace('|', '\|', $text);
        $screens = $entries->where('kind', 'tela');
        $listed  = $screens->pluck('id')->map(fn (string $id) => explode('@', $id)[0])->unique();
        $lines   = ['# Levantamento de telas e funcionalidades', '', '> Gerado por `php artisan screens:inventory`. Não edite à mão: mude o menu (`*Nav`) ou `App\Support\Search\ScreenCatalog` e rode de novo.', ''];

        $actions   = $entries->where('kind', 'acao')->groupBy('name');
        $tutorials = $entries->where('kind', 'tutorial');
        $lines[]   = "**{$listed->count()}** telas · **{$actions->count()}** funcionalidades · **{$tutorials->count()}** tutoriais de tela";

        $areas = $screens->groupBy(fn (array $e) => $e['role'] === 'dispatch' ? 'Despacho das atividades' : ($e['role'] === 'service' ? 'Serviço das atividades' : last(explode(' · ', $e['path']))));

        foreach ($areas->sortKeys() as $area => $items) {
            $perActivity = $items->first()['role'] !== null;
            array_push($lines, '', "## {$area}", '', $perActivity ? '| Tela | O que faz | Atividades |' : '| Tela | Onde | O que faz |', '|---|---|---|');

            foreach ($items->groupBy(fn (array $e) => explode('@', $e['id'])[0]) as $same) {
                $first   = $same->first();
                $name    = $same->pluck('name')->unique()->count() > 1 && $perActivity ? trim(str_replace($first['activity'] ?? '', '…', $first['name'])) : $first['name'];
                $lines[] = '| ' . $cell($name) . ' | ' . ($perActivity ? $cell($first['phrase']) . ' | ' . $same->pluck('activity')->unique()->sort()->implode(', ') : $cell($first['path']) . ' | ' . $cell($first['phrase'])) . ' |';
            }
        }

        array_push($lines, '', '## Funcionalidades', '', '| O que se faz | Onde | Como chamam |', '|---|---|---|');

        foreach ($actions->sortKeys() as $name => $same) {
            $lines[] = '| ' . $cell($name) . ' | ' . $cell($same->pluck('path')->map(fn (string $p) => preg_replace('/^Em /', '', $p))->unique()->implode('; ')) . ' | ' . $cell(implode(', ', $same->first()['aliases'])) . ' |';
        }

        array_push($lines, '', '## Tutoriais', '', '| Tutorial | Tema | O que ensina |', '|---|---|---|');

        foreach ($tutorials as $t) {
            $lines[] = "| {$cell($t['name'])} | " . str_replace('Tutorial · ', '', $t['path']) . " | {$cell($t['phrase'])} |";
        }

        array_push($lines, '', '## Só aparecem conforme o papel ou a configuração', '', '| Rota | O que faz |', '|---|---|');

        foreach (collect(ScreenCatalog::SCREENS)->reject(fn ($v, string $k) => $listed->contains($k)) as $route => [$phrase]) {
            $lines[] = "| `{$route}` | {$cell($phrase)} |";
        }

        array_push($lines, '', '## Fora da busca', '', '| Rota | Motivo |', '|---|---|');
        $known = collect(ScreenCatalog::SCREENS)->keys()->map(fn (string $k) => explode(':', $k)[0])->merge(array_keys(ScreenCatalog::EXTRA));

        foreach (collect(Route::getRoutes()->getRoutesByName())->filter(fn ($r) => in_array('GET', $r->methods(), true))->keys()->sort() as $route) {
            if (!$known->contains($route) && $reason = ScreenCatalog::outReason($route)) {
                $lines[] = "| `{$route}` | {$reason} |";
            }
        }

        File::put(base_path('docs/BUSCA_LEVANTAMENTO.md'), implode("\n", $lines) . "\n");
        $this->info('docs/BUSCA_LEVANTAMENTO.md atualizado.');

        return self::SUCCESS;
    }
}
