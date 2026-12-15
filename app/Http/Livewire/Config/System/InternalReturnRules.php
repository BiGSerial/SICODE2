<?php

namespace App\Http\Livewire\Config\System;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\Service;
use App\Services\InternalReturn\Support\{InternalReturnOrigins, InternalReturnSettings};
use App\Support\Errors\ErrorCode;
use Livewire\Component;
use Throwable;

/**
 * Administração → Configurações → Retorno interno (docs/ri/PLANO_RI.md §3.6). Uma lista só, gravada no clique: a atividade que
 * pede RI, para quem ela devolve (um ou mais serviços) e se o serviço também acompanha. Escolher um destino já liga o RI nele.
 * Os prazos são opcionais (menu da linha); o motivo do RI é a categoria do catálogo, não se configura aqui. Toda gravação passa pelo InternalReturnSettings.
 */
class InternalReturnRules extends Component
{
    use ShowsErrorAlert;

    /** Origem escolhida em "Adicionar atividade", à espera do primeiro destino (só grava quando houver um). */
    public ?string $adding = null;

    /** Serviço (uuid) com o modal do destino aberto. */
    public ?string $destination = null;

    public array $destinationForm = [];

    /** Chave da origem com o modal aberto. */
    public ?string $origin = null;

    public array $originForm = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);
    }

    // ---- Lista ----------------------------------------------------------------------------------------------------

    public function addOrigin(string $key): void
    {
        $this->adding = app(InternalReturnOrigins::class)->has($key) ? $key : null;
    }

    public function addTarget(string $key, string $serviceId): void
    {
        if ($serviceId === '') {
            return;
        }

        $this->change($key, fn (InternalReturnSettings $s) => $s->addTarget($key, $serviceId, auth()->user()));

        if ($this->adding === $key && app(InternalReturnSettings::class)->originEnabled($key)) {
            $this->adding = null;
        }
    }

    public function removeTarget(string $key, string $serviceId): void
    {
        $this->change($key, fn (InternalReturnSettings $s) => $s->removeTarget($key, $serviceId, auth()->user()));
    }

    public function removeOrigin(string $key): void
    {
        if ($this->adding === $key) {
            $this->adding = null;

            return;
        }

        $this->change($key, fn (InternalReturnSettings $s) => $s->removeOrigin($key, auth()->user()));
    }

    public function toggleService(string $key): void
    {
        $this->change($key, fn (InternalReturnSettings $s) => $s->setServiceControl($key, !$s->serviceControls($key), auth()->user()));
    }

    private function change(string $key, callable $save): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);

        try {
            $save(app(InternalReturnSettings::class));
        } catch (Throwable $e) {
            $this->errorAlert($e, 'Não foi possível salvar', ErrorCode::InternalReturnUnexpected, ['origin_key' => $key]);
        }
    }

    // ---- Destino --------------------------------------------------------------------------------------------------

    public function openDestination(string $serviceId): void
    {
        abort_unless(auth()->user()?->can('admin'), 403);

        $setting = app(InternalReturnSettings::class)->destination($serviceId);

        $this->destination     = $serviceId;
        $this->destinationForm = [
            'deadline_days'      => (int) $setting->deadline_days,
            'business_days'      => (bool) $setting->business_days,
            'active_window_days' => (int) $setting->active_window_days,
        ];
    }

    public function saveDestination(): void
    {
        abort_unless(auth()->user()?->can('admin') && $this->destination, 403);

        try {
            $settings = app(InternalReturnSettings::class);
            $settings->saveDestination(
                $this->destination,
                $settings->accepts($this->destination), // ligar e desligar é pela lista
                (int) ($this->destinationForm['deadline_days'] ?? 0),
                (bool) ($this->destinationForm['business_days'] ?? true),
                (int) ($this->destinationForm['active_window_days'] ?? 0),
                auth()->user(),
            );
            $this->toast('Prazos salvos', 'Vale para os próximos RIs; os que estão em curso mantêm o prazo do despacho.');
        } catch (Throwable $e) {
            $this->errorAlert($e, 'Não foi possível salvar os prazos', ErrorCode::InternalReturnUnexpected, ['service_id' => $this->destination]);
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
            'no_deadline'              => $setting->validation_days === null,
            'validation_days'          => $setting->validation_days ?? 2,
            'validation_business_days' => (bool) $setting->validation_business_days,
        ];
    }

    public function saveOrigin(): void
    {
        abort_unless(auth()->user()?->can('admin') && $this->origin, 403);

        try {
            $settings = app(InternalReturnSettings::class);
            $settings->saveOrigin(
                $this->origin,
                $settings->originEnabled($this->origin), // ligar e desligar é pela lista
                !empty($this->originForm['no_deadline']) ? null : (int) ($this->originForm['validation_days'] ?? 0),
                (bool) ($this->originForm['validation_business_days'] ?? true),
                auth()->user(),
            );

            $this->toast('Prazo de validação salvo');
        } catch (Throwable $e) {
            $this->errorAlert($e, 'Não foi possível salvar o prazo', ErrorCode::InternalReturnUnexpected, ['origin_key' => $this->origin]);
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
        $settings  = app(InternalReturnSettings::class);
        $registry  = collect(app(InternalReturnOrigins::class)->all());
        $resolvers = $settings->resolvers();
        $inService = collect((array) config('internal_returns.activity_origins.services', []))->flatten()->all();

        [$on, $off] = $registry->partition(fn ($origin, $key) => $key === $this->adding || $settings->targetsOf($key)->isNotEmpty());

        $rows = $on->map(function ($origin, $key) use ($settings, $resolvers, $inService) {
            $targets = $settings->targetsOf($key);

            return [
                'key'       => $key,
                'label'     => $origin->label(),
                'targets'   => $targets,
                'options'   => $resolvers->whereNotIn('uuid', $targets->pluck('uuid')->all())->filter(fn ($s) => $s->folder !== $settings->folderOf($key))->values(),
                'service'   => $settings->serviceControls($key),
                'inService' => in_array($key, $inService, true), // Engenharia e Responsável têm menu próprio, sem despacho nem serviço
            ];
        });

        return view('livewire.config.system.internal-return-rules', [
            'rows'            => $rows->sortBy(fn ($row) => $row['targets']->isEmpty() ? 0 : 1)->values(),
            'available'       => $off->map(fn ($origin) => $origin->label())->sort(),
            'destinationName' => $this->destination ? Service::query()->where('uuid', $this->destination)->value('service') : null,
            'originLabel'     => $this->origin ? app(InternalReturnOrigins::class)->get($this->origin)->label() : null,
        ]);
    }
}
