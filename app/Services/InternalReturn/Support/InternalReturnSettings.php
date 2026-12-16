<?php

namespace App\Services\InternalReturn\Support;

use App\Models\{Service, User};
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Exceptions\InternalReturnException;
use App\Services\InternalReturn\Models\{DestinationSetting, OriginSetting, RouteRule};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Configuração do RI (Administração → Configurações → Retorno interno, docs/ri/PLANO_RI.md §3.6).
 *
 * O código registra quais origens existem (InternalReturnOrigins); aqui fica quais estão ligadas, para onde podem
 * devolver, e os prazos. Leituras com memo por instância (scoped: uma por requisição ou job).
 * Toda gravação passa por aqui, valida e grava o autor; o AuditObserver registra antes/depois.
 *
 * Sem configuração gravada o padrão é PERMISSIVO, como antes do módulo: origem registrada vem ligada (validação em
 * 2 dias úteis; as de atividade, OPT_IN_PREFIX, vêm desligadas), destino sem linha recebe RI (2 dias úteis, janela de 21 dias) e origem sem nenhuma rota pode pedir a
 * qualquer destino ligado. Restringir é decisão explícita do administrador (as migrations já gravam o retrato de hoje).
 */
class InternalReturnSettings
{
    public const MAX_DEADLINE_DAYS   = 60;
    public const MAX_VALIDATION_DAYS = 60;
    public const MAX_ACTIVE_WINDOW   = 365;

    /** Origens que só existem depois de ligadas na configuração (as de atividade: toda atividade pode pedir RI, nenhuma pede sozinha). */
    public const OPT_IN_PREFIX = 'activity_';

    /** @var array<string, ?OriginSetting> */
    private array $origins = [];

    /** @var array<string, DestinationSetting> */
    private array $destinations = [];

    /** @var array<string, bool> */
    private array $routes = [];

    /** @var array<string, bool> */
    private array $receives = [];

    /** @var array<string, bool> */
    private array $accepts = [];

    public function __construct(private readonly InternalReturnOrigins $registry)
    {
    }

    // ---- Leitura -----------------------------------------------------------------------------------------------

    /** Configuração da origem; sem linha = desligada, sem prazo de validação. */
    public function origin(string $originKey): OriginSetting
    {
        return $this->origins[$originKey] ??= OriginSetting::query()->where('origin_key', $originKey)->first()
            ?? new OriginSetting(['origin_key' => $originKey, 'enabled' => !str_starts_with($originKey, self::OPT_IN_PREFIX), 'validation_days' => 2, 'validation_business_days' => true, 'control' => OriginSetting::CONTROL_BOTH]);
    }

    /** Quem acompanha o RI pedido pela origem (OriginSetting::CONTROL_*). */
    public function originControl(string $originKey): string
    {
        $control = (string) ($this->origin($originKey)->control ?: OriginSetting::CONTROL_BOTH);

        return array_key_exists($control, OriginSetting::CONTROLS) ? $control : OriginSetting::CONTROL_BOTH;
    }

    /**
     * Origens ligadas da atividade que o despacho dela acompanha (`dispatch`) ou que cada usuário acompanha no Serviço (`requester`).
     *
     * @return list<string>
     */
    public function originsControlledBy(?string $folder, string $who): array
    {
        $wanted = $who === OriginSetting::CONTROL_DISPATCH ? OriginSetting::CONTROL_DISPATCH : OriginSetting::CONTROL_REQUESTER;

        return array_values(array_filter(
            $this->originsOfService($folder),
            fn (string $key) => in_array($this->originControl($key), [$wanted, OriginSetting::CONTROL_BOTH], true) && $this->hasTargets($key)
        ));
    }

    /** A origem tem para onde devolver: alguma atividade que corrige RI, ligada e permitida pelas rotas. Sem isso, nenhum menu dela. */
    public function hasTargets(string $originKey): bool
    {
        $folders = array_keys((array) config('internal_returns.activity_lists', []));

        return Service::query()->whereIn('folder', $folders ?: ['-'])->pluck('uuid')
            ->contains(fn ($uuid) => $this->accepts((string) $uuid) && $this->canRoute($originKey, (string) $uuid));
    }

    public function originEnabled(string $originKey): bool
    {
        return $this->registry->has($originKey) && $this->origin($originKey)->enabled;
    }

    /** Configuração do destino; sem linha = recebe RI, com o padrão de 2 dias úteis e janela de 21 dias. */
    public function destination(string $serviceId): DestinationSetting
    {
        return $this->destinations[$serviceId] ??= DestinationSetting::query()->where('service_id', $serviceId)->first()
            ?? new DestinationSetting([
                'service_id'         => $serviceId,
                'enabled'            => true,
                'deadline_days'      => DestinationSetting::DEFAULT_DEADLINE_DAYS,
                'business_days'      => true,
                'active_window_days' => DestinationSetting::DEFAULT_ACTIVE_WINDOW,
            ]);
    }

    public function canRoute(string $originKey, string $serviceId): bool
    {
        return $this->routes["{$originKey}|{$serviceId}"] ??= !$this->hasRoutes($originKey)
            || RouteRule::query()->where('origin_key', $originKey)->where('service_id', $serviceId)->exists();
    }

    /** A origem tem rotas configuradas (sem nenhuma, pode pedir a qualquer destino ligado). */
    public function hasRoutes(string $originKey): bool
    {
        return $this->routes["{$originKey}|*"] ??= RouteRule::query()->where('origin_key', $originKey)->exists();
    }

    /**
     * A atividade aceita RI novo: tem a lista "Meus RIs" no padrão (config activity_lists) e o recebimento está ligado (sem
     * configuração gravada vale o `canReturn` do serviço, não o padrão permissivo de `destination()`).
     */
    public function accepts(string $serviceId): bool
    {
        return $this->accepts[$serviceId] ??= (function () use ($serviceId) {
            $service = Service::query()->where('uuid', $serviceId)->first(['uuid', 'folder', 'canReturn']);

            return $service && $this->activityList($service->folder) !== null
                && (bool) (DestinationSetting::query()->where('service_id', $serviceId)->value('enabled') ?? $service->canReturn);
        })();
    }

    /**
     * Os menus e telas de RI da atividade (Meus RIs e a fila do despacho) existem: ela aceita RI, ou deixou de aceitar mas ainda
     * tem RI em aberto, para nenhum ficar órfão.
     */
    public function receives(string $serviceId): bool
    {
        return $this->receives[$serviceId] ??= $this->accepts($serviceId) || (
            $this->activityList(Service::query()->where('uuid', $serviceId)->value('folder')) !== null
            && in_array($serviceId, array_map('strval', app(InternalReturnQuery::class)->openDestinationIds()), true)
        );
    }

    /** Componente Livewire da lista de RI da atividade (pasta), pela `config/internal_returns.php`; null = a atividade não resolve RI. */
    public function activityList(?string $folder): ?string
    {
        return $folder ? (config("internal_returns.activity_lists.{$folder}") ?: null) : null;
    }

    /** Origens que moram numa atividade de serviço (pasta), pela `config/internal_returns.php`. @return list<string> */
    public function originsOfService(?string $folder): array
    {
        return $folder ? $this->enabledOrigins((array) config("internal_returns.activity_origins.services.{$folder}", [])) : [];
    }

    /** Origens de uma área com menu próprio (engineering, responsible). @return list<string> */
    public function originsOfArea(string $area): array
    {
        return $this->enabledOrigins((array) config("internal_returns.activity_origins.areas.{$area}", []));
    }

    /** @param list<string> $keys @return list<string> */
    private function enabledOrigins(array $keys): array
    {
        return array_values(array_filter($keys, fn (string $key) => $this->originEnabled($key)));
    }

    /** Destinos que a origem pode usar agora: rota liberada e destino ligado. @return Collection<int, Service> */
    public function destinationsFor(string $originKey): Collection
    {
        if (!$this->originEnabled($originKey)) {
            return collect();
        }

        $disabled = DestinationSetting::query()->where('enabled', false)->pluck('service_id');

        return Service::query()
            ->when(
                $this->hasRoutes($originKey),
                fn ($q) => $q->whereIn('uuid', RouteRule::query()->where('origin_key', $originKey)->select('service_id')),
                // sem rotas: os destinos ligados de forma explícita ou os que hoje recebem RI (`canReturn`)
                fn ($q) => $q->where(fn ($w) => $w->where('canReturn', true)->orWhereIn('uuid', DestinationSetting::query()->where('enabled', true)->select('service_id')))
            )
            ->whereNotIn('uuid', $disabled)
            ->orderBy('service')->get();
    }

    // ---- Configurador: atividade → para quem devolve ------------------------------------------------------------

    /** Atividades que podem ser escolhidas para corrigir RI (têm a lista "Meus RIs" no padrão). @return Collection<int, Service> */
    public function resolvers(): Collection
    {
        $folders = array_keys((array) config('internal_returns.activity_lists', []));

        return Service::query()->whereIn('folder', $folders ?: ['-'])->orderBy('service')->get(['id', 'uuid', 'service', 'folder', 'canReturn']);
    }

    /** Para quem a origem devolve hoje (só quem aceita RI; sem rota gravada vale qualquer um que aceita). @return Collection<int, Service> */
    public function targetsOf(string $originKey): Collection
    {
        return $this->originEnabled($originKey)
            ? $this->resolvers()->filter(fn (Service $s) => $this->accepts($s->uuid) && $this->canRoute($originKey, $s->uuid))->values()
            : collect();
    }

    /**
     * A origem passa a devolver também para a atividade: liga a origem, grava a rota e liga o recebimento no destino (que ganha
     * "Meus RIs" no serviço e a fila no despacho). Prazos já configurados são mantidos.
     */
    public function addTarget(string $originKey, string $serviceId, User $actor): void
    {
        DB::transaction(function () use ($originKey, $serviceId, $actor) {
            if ($this->folderOf($originKey) !== null && Service::query()->where('uuid', $serviceId)->value('folder') === $this->folderOf($originKey)) {
                throw InternalReturnException::settings('A atividade não devolve RI para ela mesma.');
            }

            $this->pinRoutes($actor);
            $wasEnabled = $this->originEnabled($originKey);

            // Origem que volta ao RI começa do zero: só devolve para quem for escolhido agora.
            if (!$wasEnabled) {
                foreach (RouteRule::query()->where('origin_key', $originKey)->pluck('service_id') as $old) {
                    $this->setRoute($originKey, $old, false, $actor);
                }

                $this->toggleOrigin($originKey, true, $actor);
            }

            $this->setRoute($originKey, $serviceId, true, $actor);

            if (!$this->accepts($serviceId)) {
                $this->toggleDestination($serviceId, true, $actor);
            }
        });
    }

    /** Tira um destino da origem. O último não sai por aqui (sem rota a origem voltaria a "qualquer um"): tire a atividade do RI. */
    public function removeTarget(string $originKey, string $serviceId, User $actor): void
    {
        DB::transaction(function () use ($originKey, $serviceId, $actor) {
            $this->pinRoutes($actor);

            if ($this->targetsOf($originKey)->where('uuid', '!=', $serviceId)->isEmpty()) {
                throw InternalReturnException::settings('A atividade precisa devolver para pelo menos uma. Adicione outra antes ou tire a atividade do RI.');
            }

            $this->setRoute($originKey, $serviceId, false, $actor);
            $this->releaseUnused($actor);
        });
    }

    /** A atividade deixa de pedir RI. Os RIs em aberto seguem até o fim. */
    public function removeOrigin(string $originKey, User $actor): void
    {
        DB::transaction(function () use ($originKey, $actor) {
            $this->pinRoutes($actor);
            $this->toggleOrigin($originKey, false, $actor);
            $this->releaseUnused($actor);
        });
    }

    /** Controle no serviço: cada usuário acompanha os RIs que pediu ("RIs solicitados"). O despacho acompanha sempre. */
    public function setServiceControl(string $originKey, bool $on, User $actor): void
    {
        $setting = $this->origin($originKey);

        $this->saveOrigin($originKey, (bool) $setting->enabled, $setting->validation_days, (bool) $setting->validation_business_days, $actor, $on ? OriginSetting::CONTROL_BOTH : OriginSetting::CONTROL_DISPATCH);
    }

    public function serviceControls(string $originKey): bool
    {
        return $this->originControl($originKey) === OriginSetting::CONTROL_BOTH;
    }

    /**
     * Antes de mudar, grava o que vale hoje: origem ligada sem rota ("qualquer um") ganha as rotas atuais e perde as que apontam
     * para atividade desligada. Assim, ligar um destino para uma origem nunca o libera de carona para outra. Origem que fica sem
     * nenhum destino sai do RI.
     */
    private function pinRoutes(User $actor): void
    {
        $resolvers = $this->resolvers();

        foreach (array_keys($this->registry->all()) as $key) {
            if (!$this->originEnabled($key)) {
                continue;
            }

            $targets = $this->targetsOf($key)->pluck('uuid')->all();

            foreach ($resolvers as $service) {
                $this->setRoute($key, $service->uuid, in_array($service->uuid, $targets, true), $actor);
            }

            if (!$this->hasRoutes($key)) {
                $this->toggleOrigin($key, false, $actor);
            }
        }
    }

    /** Desliga o recebimento de quem não recebe mais de ninguém. */
    private function releaseUnused(User $actor): void
    {
        $used = collect(array_keys($this->registry->all()))->flatMap(fn (string $key) => $this->targetsOf($key)->pluck('uuid'))->unique();

        foreach ($this->resolvers()->whereNotIn('uuid', $used->all()) as $service) {
            if ($this->accepts($service->uuid)) {
                $this->toggleDestination($service->uuid, false, $actor);
            }
        }
    }

    private function toggleOrigin(string $originKey, bool $enabled, User $actor): void
    {
        $setting = $this->origin($originKey);
        $this->saveOrigin($originKey, $enabled, $setting->validation_days, (bool) $setting->validation_business_days, $actor);
    }

    private function toggleDestination(string $serviceId, bool $enabled, User $actor): void
    {
        $setting = $this->destination($serviceId);
        $this->saveDestination($serviceId, $enabled, (int) $setting->deadline_days, (bool) $setting->business_days, (int) $setting->active_window_days, $actor);
    }

    // ---- Gravação (tela de configuração) ------------------------------------------------------------------------

    public function saveOrigin(string $originKey, bool $enabled, ?int $validationDays, bool $businessDays, User $actor, ?string $control = null): OriginSetting
    {
        if ($control !== null && !array_key_exists($control, OriginSetting::CONTROLS)) {
            throw InternalReturnException::settings('O RI pedido é acompanhado pelo despacho e, se ligado, também pelo serviço.');
        }

        if (!$this->registry->has($originKey)) {
            throw InternalReturnException::unknownOrigin($originKey);
        }

        if ($validationDays !== null && ($validationDays < 1 || $validationDays > self::MAX_VALIDATION_DAYS)) {
            throw InternalReturnException::settings('O prazo de validação vai de 1 a ' . self::MAX_VALIDATION_DAYS . ' dias (ou "sem prazo").');
        }

        $setting = OriginSetting::query()->updateOrCreate(['origin_key' => $originKey], [
            'enabled'                  => $enabled,
            'validation_days'          => $validationDays,
            'validation_business_days' => $businessDays,
            'updated_by'               => $actor->id,
        ] + ($control !== null ? ['control' => $control] : []));

        unset($this->origins[$originKey]);

        return $setting;
    }

    public function saveDestination(string $serviceId, bool $enabled, int $deadlineDays, bool $businessDays, int $activeWindowDays, User $actor): DestinationSetting
    {
        $this->assertService($serviceId);

        // Toda atividade que resolve RI resolve do mesmo jeito: pela própria lista (Meus RIs) e formulário.
        if ($enabled && !$this->activityList(Service::query()->where('uuid', $serviceId)->value('folder'))) {
            throw InternalReturnException::settings('Esta atividade ainda não tem a lista "Meus RIs" no padrão (a própria lista da atividade, com Iniciar e o formulário que encerra o RI). Ligue o recebimento depois que ela tiver.');
        }

        if ($deadlineDays < 1 || $deadlineDays > self::MAX_DEADLINE_DAYS) {
            throw InternalReturnException::settings('O prazo de execução vai de 1 a ' . self::MAX_DEADLINE_DAYS . ' dias.');
        }

        if ($activeWindowDays < 1 || $activeWindowDays > self::MAX_ACTIVE_WINDOW) {
            throw InternalReturnException::settings('A janela de executor ativo vai de 1 a ' . self::MAX_ACTIVE_WINDOW . ' dias.');
        }

        $setting = DestinationSetting::query()->updateOrCreate(['service_id' => $serviceId], [
            'enabled'            => $enabled,
            'deadline_days'      => $deadlineDays,
            'business_days'      => $businessDays,
            'active_window_days' => $activeWindowDays,
            'updated_by'         => $actor->id,
        ]);

        unset($this->destinations[$serviceId], $this->receives[$serviceId], $this->accepts[$serviceId]);

        return $setting;
    }

    public function setRoute(string $originKey, string $serviceId, bool $allowed, User $actor): void
    {
        if (!$this->registry->has($originKey)) {
            throw InternalReturnException::unknownOrigin($originKey);
        }

        $this->assertService($serviceId);

        $route = RouteRule::query()->where('origin_key', $originKey)->where('service_id', $serviceId)->first();

        if ($allowed && !$route) {
            RouteRule::query()->create(['origin_key' => $originKey, 'service_id' => $serviceId, 'updated_by' => $actor->id]);
        } elseif (!$allowed && $route) {
            $route->delete();
        }

        $this->routes = []; // a rota muda o padrão da origem inteira (com ou sem rotas)
    }

    /** Pasta da atividade em que a origem mora (null = área com menu próprio): ela não devolve para si mesma. */
    public function folderOf(string $originKey): ?string
    {
        foreach ((array) config('internal_returns.activity_origins.services', []) as $folder => $keys) {
            if (in_array($originKey, (array) $keys, true)) {
                return (string) $folder;
            }
        }

        return null;
    }

    private function assertService(string $serviceId): void
    {
        if (!Service::query()->where('uuid', $serviceId)->exists()) {
            throw InternalReturnException::settings('Serviço inexistente.');
        }
    }
}
