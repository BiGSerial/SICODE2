<?php

namespace App\Services\InternalReturn\Support;

use App\Models\{Service, User};
use App\Services\InternalReturn\Exceptions\InternalReturnException;
use App\Services\InternalReturn\Models\{DestinationSetting, OriginSetting, RequestType, RouteRule};
use Illuminate\Support\Collection;

/**
 * Configuração do RI (Administração → Configurações → Retorno interno, docs/ri/PLANO_RI.md §3.6).
 *
 * O código registra quais origens existem (InternalReturnOrigins); aqui fica quais estão ligadas, para onde podem
 * devolver, prazos e tipos de solicitação. Leituras com memo por instância (scoped: uma por requisição ou job).
 * Toda gravação passa por aqui, valida e grava o autor; o AuditObserver registra antes/depois.
 *
 * Sem configuração gravada o padrão é PERMISSIVO, como antes do módulo: origem registrada vem ligada (validação em
 * 2 dias úteis), destino sem linha recebe RI (2 dias úteis, janela de 21 dias) e origem sem nenhuma rota pode pedir a
 * qualquer destino ligado. Restringir é decisão explícita do administrador (as migrations já gravam o retrato de hoje).
 */
class InternalReturnSettings
{
    public const MAX_DEADLINE_DAYS   = 60;
    public const MAX_VALIDATION_DAYS = 60;
    public const MAX_ACTIVE_WINDOW   = 365;

    /** @var array<string, ?OriginSetting> */
    private array $origins = [];

    /** @var array<string, DestinationSetting> */
    private array $destinations = [];

    /** @var array<string, bool> */
    private array $routes = [];

    public function __construct(private readonly InternalReturnOrigins $registry)
    {
    }

    // ---- Leitura -----------------------------------------------------------------------------------------------

    /** Configuração da origem; sem linha = desligada, sem prazo de validação. */
    public function origin(string $originKey): OriginSetting
    {
        return $this->origins[$originKey] ??= OriginSetting::query()->where('origin_key', $originKey)->first()
            ?? new OriginSetting(['origin_key' => $originKey, 'enabled' => true, 'validation_days' => 2, 'validation_business_days' => true]);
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

    /** Destinos que a origem pode usar agora: rota liberada e destino ligado. @return Collection<int, Service> */
    public function destinationsFor(string $originKey): Collection
    {
        if (!$this->originEnabled($originKey)) {
            return collect();
        }

        $disabled = DestinationSetting::query()->where('enabled', false)->pluck('service_id');

        return Service::query()
            ->when($this->hasRoutes($originKey),
                fn ($q) => $q->whereIn('uuid', RouteRule::query()->where('origin_key', $originKey)->select('service_id')),
                // sem rotas: os destinos ligados de forma explícita ou os que hoje recebem RI (`canReturn`)
                fn ($q) => $q->where(fn ($w) => $w->where('canReturn', true)->orWhereIn('uuid', DestinationSetting::query()->where('enabled', true)->select('service_id'))))
            ->whereNotIn('uuid', $disabled)
            ->orderBy('service')->get();
    }

    /** @return Collection<int, RequestType> */
    public function requestTypes(string $serviceId, bool $activeOnly = true): Collection
    {
        return RequestType::query()
            ->where('service_id', $serviceId)
            ->when($activeOnly, fn ($q) => $q->where('active', true))
            ->orderBy('sort')->orderBy('name')
            ->get();
    }

    public function requestType(int $id): ?RequestType
    {
        return RequestType::query()->find($id);
    }

    // ---- Gravação (tela de configuração) ------------------------------------------------------------------------

    public function saveOrigin(string $originKey, bool $enabled, ?int $validationDays, bool $businessDays, User $actor): OriginSetting
    {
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
        ]);

        unset($this->origins[$originKey]);

        return $setting;
    }

    public function saveDestination(string $serviceId, bool $enabled, int $deadlineDays, bool $businessDays, int $activeWindowDays, User $actor): DestinationSetting
    {
        $this->assertService($serviceId);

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

        unset($this->destinations[$serviceId]);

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

    /** Cria (id nulo) ou altera um tipo. Tipo nunca é apagado: desative (RIs antigos apontam para ele). */
    public function saveRequestType(?int $id, string $serviceId, string $name, bool $requiresFile, bool $requiresComment, bool $active, int $sort, User $actor): RequestType
    {
        $this->assertService($serviceId);

        $name = trim($name);

        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            throw InternalReturnException::settings('O nome do tipo de solicitação precisa ter de 3 a 120 caracteres.');
        }

        $duplicate = RequestType::query()->where('service_id', $serviceId)->where('name', $name)
            ->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();

        if ($duplicate) {
            throw InternalReturnException::settings("Já existe o tipo \"{$name}\" neste serviço.");
        }

        $type = $id ? RequestType::query()->where('service_id', $serviceId)->findOrFail($id) : new RequestType(['service_id' => $serviceId]);

        $type->fill([
            'name'             => $name,
            'requires_file'    => $requiresFile,
            'requires_comment' => $requiresComment,
            'active'           => $active,
            'sort'             => max(0, $sort),
            'updated_by'       => $actor->id,
        ])->save();

        return $type;
    }

    private function assertService(string $serviceId): void
    {
        if (!Service::query()->where('uuid', $serviceId)->exists()) {
            throw InternalReturnException::settings('Serviço inexistente.');
        }
    }
}
