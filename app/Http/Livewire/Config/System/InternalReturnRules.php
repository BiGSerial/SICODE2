<?php

namespace App\Http\Livewire\Config\System;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\Service;
use App\Services\InternalReturn\Models\{DestinationSetting, OriginSetting, RequestType, RouteRule};
use App\Services\InternalReturn\Support\{InternalReturnOrigins, InternalReturnSettings};
use App\Support\Errors\ErrorCode;
use Livewire\Component;
use Throwable;

/**
 * Administração → Configurações → Retorno interno (docs/ri/PLANO_RI.md §3.6). Lista de controle com edição em modal.
 * Destinos: recebe RI, prazo de execução, janela de "executor ativo" e tipos de solicitação.
 * Origens: pode abrir RI, prazo de validação ("sem prazo" = sem aceite tácito) e rotas para os destinos.
 * Toda gravação passa pelo InternalReturnSettings (valida, grava o autor; auditoria pelo AuditObserver).
 */
class InternalReturnRules extends Component
{
    use ShowsErrorAlert;

    public string $search = '';

    /** Serviço (uuid) com o modal do destino aberto. */
    public ?string $destination = null;

    public array $destinationForm = [];

    public array $typeForm = [];

    /** Chave da origem com o modal aberto. */
    public ?string $origin = null;

    public array $originForm = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);
    }

    // ---- Destino --------------------------------------------------------------------------------------------------

    public function openDestination(string $serviceId): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);

        $setting = app(InternalReturnSettings::class)->destination($serviceId);

        $this->destination     = $serviceId;
        $this->destinationForm = [
            'enabled'            => (bool) $setting->enabled,
            'deadline_days'      => (int) $setting->deadline_days,
            'business_days'      => (bool) $setting->business_days,
            'active_window_days' => (int) $setting->active_window_days,
        ];
        $this->resetType();
    }

    public function saveDestination(): void
    {
        abort_unless(auth()->user()?->can('admin') && $this->destination, 403);

        try {
            app(InternalReturnSettings::class)->saveDestination(
                $this->destination,
                (bool) ($this->destinationForm['enabled'] ?? false),
                (int) ($this->destinationForm['deadline_days'] ?? 0),
                (bool) ($this->destinationForm['business_days'] ?? true),
                (int) ($this->destinationForm['active_window_days'] ?? 0),
                auth()->user(),
            );
            $this->toast('Destino salvo', 'Vale para os próximos RIs; os que estão em curso mantêm o prazo do despacho.');
        } catch (Throwable $e) {
            $this->errorAlert($e, 'Não foi possível salvar o destino', ErrorCode::InternalReturnUnexpected, ['service_id' => $this->destination]);
        }
    }

    public function editType(int $id): void
    {
        $type = RequestType::query()->where('service_id', $this->destination)->findOrFail($id);

        $this->typeForm = [
            'id'               => $type->id,
            'name'             => $type->name,
            'requires_file'    => $type->requires_file,
            'requires_comment' => $type->requires_comment,
            'active'           => $type->active,
            'sort'             => $type->sort,
        ];
    }

    public function resetType(): void
    {
        $this->typeForm = ['id' => null, 'name' => '', 'requires_file' => false, 'requires_comment' => true, 'active' => true, 'sort' => 0];
    }

    public function saveType(): void
    {
        abort_unless(auth()->user()?->can('admin') && $this->destination, 403);

        try {
            app(InternalReturnSettings::class)->saveRequestType(
                $this->typeForm['id'] ? (int) $this->typeForm['id'] : null,
                $this->destination,
                (string) ($this->typeForm['name'] ?? ''),
                (bool) ($this->typeForm['requires_file'] ?? false),
                (bool) ($this->typeForm['requires_comment'] ?? true),
                (bool) ($this->typeForm['active'] ?? true),
                (int) ($this->typeForm['sort'] ?? 0),
                auth()->user(),
            );
            $this->resetType();
            $this->toast('Tipo de solicitação salvo');
        } catch (Throwable $e) {
            $this->errorAlert($e, 'Não foi possível salvar o tipo', ErrorCode::InternalReturnUnexpected, ['service_id' => $this->destination]);
        }
    }

    public function closeDestination(): void
    {
        $this->destination = null;
    }

    // ---- Origem ---------------------------------------------------------------------------------------------------

    public function openOrigin(string $key): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);
        abort_unless(app(InternalReturnOrigins::class)->has($key), 404);

        $setting = app(InternalReturnSettings::class)->origin($key);

        $this->origin     = $key;
        $this->originForm = [
            'enabled'                  => (bool) $setting->enabled,
            'no_deadline'              => $setting->validation_days === null,
            'validation_days'          => $setting->validation_days ?? 2,
            'validation_business_days' => (bool) $setting->validation_business_days,
            'routes'                   => RouteRule::query()->where('origin_key', $key)->pluck('service_id')->all(),
        ];
    }

    public function saveOrigin(): void
    {
        abort_unless(auth()->user()?->can('admin') && $this->origin, 403);

        try {
            $settings = app(InternalReturnSettings::class);
            $user     = auth()->user();

            $settings->saveOrigin(
                $this->origin,
                (bool) ($this->originForm['enabled'] ?? false),
                !empty($this->originForm['no_deadline']) ? null : (int) ($this->originForm['validation_days'] ?? 0),
                (bool) ($this->originForm['validation_business_days'] ?? true),
                $user,
            );

            $wanted  = array_values(array_unique(array_filter((array) ($this->originForm['routes'] ?? []))));
            $current = RouteRule::query()->where('origin_key', $this->origin)->pluck('service_id')->all();

            foreach (array_diff($wanted, $current) as $serviceId) {
                $settings->setRoute($this->origin, $serviceId, true, $user);
            }

            foreach (array_diff($current, $wanted) as $serviceId) {
                $settings->setRoute($this->origin, $serviceId, false, $user);
            }

            $this->toast('Origem salva');
        } catch (Throwable $e) {
            $this->errorAlert($e, 'Não foi possível salvar a origem', ErrorCode::InternalReturnUnexpected, ['origin_key' => $this->origin]);
        }
    }

    public function closeOrigin(): void
    {
        $this->origin = null;
    }

    private function toast(string $title, string $html = ''): void
    {
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => $title, 'html' => $html, 'timer' => 2500]);
    }

    public function render()
    {
        $search   = trim($this->search);
        $services = Service::query()
            ->when($search !== '', fn ($q) => $q->where('service', 'like', "%{$search}%"))
            ->orderBy('service')
            ->get(['id', 'uuid', 'service', 'folder']);

        $destinationSettings = DestinationSetting::query()->get()->keyBy('service_id');
        $typeCounts          = RequestType::query()->where('active', true)->selectRaw('service_id, COUNT(*) as total')->groupBy('service_id')->pluck('total', 'service_id');

        $destinations = $services->map(fn (Service $s) => [
            'uuid'    => $s->uuid,
            'name'    => $s->service,
            'setting' => $destinationSettings[$s->uuid] ?? null,
            'types'   => (int) ($typeCounts[$s->uuid] ?? 0),
        ]);

        $originSettings = OriginSetting::query()->get()->keyBy('origin_key');
        $routeCounts    = RouteRule::query()->selectRaw('origin_key, COUNT(*) as total')->groupBy('origin_key')->pluck('total', 'origin_key');

        $origins = collect(app(InternalReturnOrigins::class)->all())->map(fn ($origin, $key) => [
            'key'     => $key,
            'label'   => $origin->label(),
            'setting' => $originSettings[$key] ?? null,
            'routes'  => (int) ($routeCounts[$key] ?? 0),
        ])->values();

        $enabledDestinations = $destinations->filter(fn ($d) => !$d['setting'] || $d['setting']->enabled)->values();

        return view('livewire.config.system.internal-return-rules', [
            'destinations'        => $destinations,
            'origins'             => $origins,
            'enabledDestinations' => $enabledDestinations,
            'destinationName'     => $this->destination ? $services->firstWhere('uuid', $this->destination)?->service ?? Service::query()->where('uuid', $this->destination)->value('service') : null,
            'types'               => $this->destination ? app(InternalReturnSettings::class)->requestTypes($this->destination, false) : collect(),
            'originLabel'         => $this->origin ? app(InternalReturnOrigins::class)->get($this->origin)->label() : null,
        ]);
    }
}
