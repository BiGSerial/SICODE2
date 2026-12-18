<?php

namespace App\Support\Search;

use App\Models\{Service, User};
use App\Services\PartnerAccess\PartnerAccessGate;
use App\Services\Quality\QualityRoles;
use App\Services\WorkSchedules\WorkScheduleActivity;
use App\Support\Menu\{AdminNav, BtzeroNav, CancellationNav, DispatchNav, EngineerNav, HiringNav, LegalNav, PartnerNav, ProjectReviewNav, ProtestNav, QualityNav, ReportsNav, ResponsibleNav, ServiceNav, TopbarNav};
use App\Support\Tours\TourRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * As telas, funcionalidades e tutoriais que o usuário logado pode abrir, para a busca Ctrl+K (docs/BUSCA_DE_TELAS.md). Lê os menus do
 * sistema (`*Nav`), então tela nova no menu já entra; o ScreenCatalog só acrescenta a frase e os apelidos. O acesso é o do menu mais o
 * middleware da própria rota: a busca nunca oferece uma porta que daria 403.
 */
final class ScreenIndex
{
    /** @var array<string, array<string, mixed>> */
    private array $entries = [];

    /** @var array<string, bool> */
    private array $gates = [];

    public function __construct(private readonly TourRegistry $tours, private readonly QualityRoles $quality)
    {
    }

    /** @return list<array<string, mixed>> */
    public function for(User $user): array
    {
        $this->entries = [];
        $this->gates   = [];

        if (!$user->onlyparner) {
            $this->areas($user);
            $this->activities($user);
        }

        $this->partner($user);
        $this->extras($user);

        return [...array_values($this->entries), ...$this->actions(), ...$this->tutorials()];
    }

    // ---------- Menus ----------

    private function activities(User $user): void
    {
        foreach ($this->links($user) as ['service' => $service, 'dispatch' => $dispatch, 'work' => $work]) {
            $folder = (string) $service->folder;

            if ($work) {
                $nav = $folder === 'contratacao' ? HiringNav::class : ServiceNav::class;
                $this->nav($user, $nav, [$service->service, 'Serviço'], ['service' => $service, 'variant' => in_array($folder, ServiceNav::VARIANTS, true) ? $folder : 'generic'], $service, 'service');

                if ($folder === 'contratacao') {
                    $this->nav($user, ServiceNav::class, [$service->service, 'Serviço'], ['service' => $service, 'variant' => $folder], $service, 'service');
                }
            }

            if ($dispatch) {
                $this->nav($user, DispatchNav::class, [$service->service, 'Despacho'], ['service' => $service, 'variant' => in_array($folder, DispatchNav::VARIANTS, true) ? $folder : 'generic'], $service, 'dispatch');
            }
        }
    }

    /**
     * Mesma regra do menu do topo e do middleware das atividades: vínculo em `service_users` (ou superadm, que abre todas) e, no
     * Encerramento, também os gates do módulo.
     *
     * @return Collection<int, array{service: Service, dispatch: bool, work: bool}>
     */
    private function links(User $user): Collection
    {
        $links       = $user->ToServices()->get()->keyBy('service_id');
        $canDispatch = $user->can('operator');
        $canWork     = $user->can('user');

        // A atividade Programação só dá acesso ao módulo (WorkScheduleActivity): não tem fila nem despacho; as telas dela vêm do catálogo.
        return Service::query()->where(fn ($q) => $q->where('folder', '!=', WorkScheduleActivity::FOLDER)->orWhereNull('folder'))->orderBy('service')->get()->map(function (Service $service) use ($user, $links, $canDispatch, $canWork) {
            $link    = $links->get($service->uuid);
            $closure = $service->folder === 'encerramento';

            return [
                'service'  => $service,
                'dispatch' => ($canDispatch && ($user->superadm || $link?->dispatch)) || ($closure && $user->can('closure.dispatch')),
                'work'     => ($canWork && ($user->superadm || $link?->service)) || ($closure && $user->can('closure.work')),
            ];
        })->filter(fn (array $row) => $row['dispatch'] || $row['work'])->values();
    }

    /** As demais áreas: o gate é o mesmo da entrada no menu do topo, porque o menu lateral sozinho não protege a área. */
    private function areas(User $user): void
    {
        if ($user->can('quality.menu')) {
            $manager = $this->quality->canManage($user);
            $this->nav($user, QualityNav::class, ['Qualidade'], $manager ? ['mode' => 'manager'] : ['mode' => 'member', 'n1' => $this->quality->isN1($user), 'n2' => $this->quality->isN2($user)]);
        }

        $areas = [
            ['analyst', ProjectReviewNav::class, ['Análise de projetos'], []],
            ['can_dispatch', ProtestNav::class, ['Reclamações', 'Despacho'], ['variant' => 'dispatch']],
            [null, ProtestNav::class, ['Reclamações'], ['variant' => 'services']],
            [null, CancellationNav::class, ['Cancelamento de notas'], []],
            ['engineer', EngineerNav::class, ['Engenharia'], []],
            ['superadm', BtzeroNav::class, ['Engenharia', 'SMC'], []],
            ['responsible', ResponsibleNav::class, ['Responsável'], []],
            [null, LegalNav::class, ['Jurídico'], []],
            ['admin', AdminNav::class, ['Administração'], []],
        ];

        foreach ($areas as [$gate, $nav, $path, $context]) {
            if ($gate === null || $user->can($gate)) {
                $this->nav($user, $nav, $path, $context);
            }
        }

        // Consultas, relatórios e ocorrências: o topo é quem sabe o que é visível. Os relatórios trazem também as telas do menu lateral deles.
        foreach (TopbarNav::menus($user) as $menu) {
            if (in_array($menu['key'], ['ocorrencias', 'consultas', 'relatorios'], true)) {
                $this->topbar($user, $menu['nodes'] ?? [], [$this->sentence($menu['title'])]);
            }
        }

        if ($user->can('management') || $user->can('projectReviewReports')) {
            foreach (ReportsNav::VARIANTS as $variant) {
                $this->nav($user, ReportsNav::class, ['Relatórios'], ['variant' => $variant]);
            }
        }
    }

    private function partner(User $user): void
    {
        if (PartnerAccessGate::allows($user, 'portal.access')) {
            $this->nav($user, PartnerNav::class, ['Portal da parceira'], [], null, null, !$user->onlyparner);
        }
    }

    private function extras(User $user): void
    {
        foreach (ScreenCatalog::EXTRA as $route => [$name, $path, $icon, , , $gate]) {
            if ($user->onlyparner ? $gate === '*' : ($gate === null || $gate === '*' || $user->can($gate))) {
                $this->add($user, $route, $route === 'profile' ? ['id' => $user->id] : [], $name, explode(' · ', $path), $icon, away: $gate === '*' && !$user->onlyparner);
            }
        }
    }

    /**
     * @param class-string<\App\Support\Menu\SidebarNav> $nav
     * @param list<string>                               $path
     * @param array<string, mixed>                       $context
     */
    private function nav(User $user, string $nav, array $path, array $context = [], ?Service $service = null, ?string $role = null, bool $away = false): void
    {
        foreach ($nav::resolve($context) as $module) {
            foreach ($module['groups'] as $group) {
                // O grupo só entra no caminho quando diz algo novo ("Viabilidade"), não quando repete a área ou é genérico.
                $where = in_array($group['label'], ['Acompanhamento', 'Encerramento', ...$path], true) ? $path : [$group['label'], ...$path];

                foreach ($group['items'] as $item) {
                    $this->add($user, $item['route'], $item['params'], $item['label'], $where, $item['icon'], $service, $role, $away);
                }
            }
        }
    }

    /**
     * @param array<int, array<string, mixed>> $nodes
     * @param list<string>                     $path
     */
    private function topbar(User $user, array $nodes, array $path): void
    {
        $section = null;

        foreach ($nodes as $node) {
            if (($node['visible'] ?? true) === false || !$this->allowed($user, $node['can'] ?? null)) {
                continue;
            }

            if (($node['kind'] ?? null) === 'header') {
                $section = $node['label'];
            } elseif (isset($node['nodes'])) {
                $this->topbar($user, $node['nodes'], [$this->sentence($node['label']), ...$path]);
            } elseif (isset($node['route'])) {
                $this->add($user, $node['route'], $node['routeParams'] ?? [], $this->sentence($node['label']), $section ? [$section, ...$path] : $path, $node['icon']);
            }
        }
    }

    // ---------- Entradas ----------

    /**
     * @param array<string, mixed> $params
     * @param list<string>         $path
     */
    private function add(User $user, string $route, array $params, string $name, array $path, string $icon, ?Service $service = null, ?string $role = null, bool $away = false): void
    {
        if (!Route::has($route) || !$this->routeAllows($user, $route)) {
            return;
        }

        $view = ScreenCatalog::PER_ACTIVITY_VIEW[$route] ?? null;

        if ($view && $service && !view()->exists(sprintf($view, $service->folder))) {
            return;
        }

        $url = route($route, $params);

        // A mesma tela em dois menus é um resultado só; o outro nome vira apelido.
        if (isset($this->entries[$url])) {
            $this->entries[$url]['aliases'][] = $name;

            return;
        }

        $param            = collect($params)->except('service')->filter(fn ($v) => is_string($v))->first();
        $extra            = ScreenCatalog::EXTRA[$route] ?? null;
        [$phrase, $alias] = $extra ? [$extra[3], $extra[4]] : ScreenCatalog::describe($route, $param) ?? ['', ''];
        $aliases          = array_values(array_filter(array_map('trim', explode(',', $alias))));

        if ($service && in_array($route, ScreenCatalog::ACTIVITY_DOORS, true) && !$param) {
            array_push($aliases, $service->service, ...array_map('trim', explode(',', ScreenCatalog::ACTIVITIES[$service->folder] ?? $service->service)));
        }

        $this->entries[$url] = [
            'id'       => $route . ($param && !$extra ? ':' . $param : '') . ($service ? '@' . $service->folder : ''),
            'kind'     => 'tela',
            'name'     => $name,
            'path'     => implode(' · ', $path),
            'phrase'   => $phrase,
            'aliases'  => $aliases,
            'icon'     => $icon,
            'url'      => $url,
            'service'  => $service?->uuid,
            'folder'   => $service?->folder,
            'activity' => $service?->service,
            'role'     => $role,
            'route'    => $route,
            // Nunca na frente das telas de trabalho: o portal da parceira visto por quem é da EDP e a Administração.
            'weight' => $away ? -20 : (end($path) === 'Administração' ? -60 : 0),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function actions(): array
    {
        $list = [];

        foreach (ScreenCatalog::ACTIONS as $key => [$name, $phrase, $alias, $routes, $folders]) {
            foreach ($this->entries as $entry) {
                if (!in_array($entry['route'], $routes, true) || ($folders !== null && !in_array($entry['folder'], $folders, true)) || str_contains($entry['id'], ':')) {
                    continue;
                }

                $list[] = [
                    'id'      => 'acao.' . $key . '@' . $entry['id'],
                    'kind'    => 'acao',
                    'name'    => $name,
                    'path'    => 'Em ' . $entry['name'] . ($entry['path'] !== '' ? ' · ' . $entry['path'] : ''),
                    'phrase'  => $phrase,
                    'aliases' => array_map('trim', explode(',', $alias)),
                    'icon'    => 'ri-flashlight-line',
                ] + $entry;
            }
        }

        return $list;
    }

    /** Tutorial de tela que a pessoa abre. O de modal fica de fora: só faz sentido com o modal aberto. @return list<array<string, mixed>> */
    private function tutorials(): array
    {
        $list = [];

        foreach ($this->tours->all() as $tour) {
            $everywhere = in_array('*', $tour->routes, true);
            $screen     = collect($this->entries)->first(fn (array $e) => in_array($e['route'], $tour->routes, true));

            if ($tour->modal !== null || (!$everywhere && !$screen)) {
                continue;
            }

            $list[] = [
                'id'      => 'tutorial.' . $tour->key,
                'kind'    => 'tutorial',
                'name'    => $tour->title,
                'path'    => 'Tutorial · ' . $tour->topic,
                'phrase'  => $tour->summary,
                'aliases' => ['tutorial', 'ajuda', 'aprender', str_replace('-', ' ', $tour->key)],
                'icon'    => 'ri-play-circle-line',
                'url'     => $everywhere ? null : $screen['url'] . (str_contains($screen['url'], '?') ? '&' : '?') . 'tutorial=' . $tour->key,
                'tour'    => $tour->key,
                'service' => null,
                'folder'  => null,
                'role'    => null,
                'route'   => null,
                'weight'  => -5,
            ];
        }

        return $list;
    }

    // ---------- Acesso ----------

    private function routeAllows(User $user, string $route): bool
    {
        foreach (Route::getRoutes()->getByName($route)?->gatherMiddleware() ?? [] as $middleware) {
            if (!is_string($middleware)) {
                continue;
            }

            [$name, $args] = array_pad(explode(':', $middleware, 2), 2, '');

            if ($name === 'can' && !$this->allowed($user, explode(',', $args)[0])) {
                return false;
            }

            if ($name === 'partner.permission' && !($this->gates['partner:' . $args] ??= PartnerAccessGate::allows($user, $args))) {
                return false;
            }
        }

        return true;
    }

    private function allowed(User $user, ?string $gate): bool
    {
        return $gate === null || ($this->gates[$gate] ??= $user->can($gate));
    }

    /** "CONSULTA D5" → "Consulta D5": o topo é em maiúsculas; o resultado da busca, não. */
    private function sentence(string $label): string
    {
        if ($label !== mb_strtoupper($label)) {
            return $label;
        }

        $text = mb_strtoupper(mb_substr($label, 0, 1)) . mb_strtolower(mb_substr($label, 1));

        return preg_replace_callback('/\b(d5|ads|ovs?|ri|smc|sicode|cip)\b/iu', fn ($m) => mb_strtolower($m[0]) === 'ovs' ? 'OVs' : mb_strtoupper($m[0]), $text);
    }
}
