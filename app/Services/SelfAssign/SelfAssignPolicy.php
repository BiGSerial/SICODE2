<?php

namespace App\Services\SelfAssign;

use App\Models\{Service, ServiceUser, SystemSetting, User};
use Illuminate\Support\Collection;

/**
 * Auto-atribuição ("Atribuir a mim") das atividades de Serviço.
 *
 * Por atividade (pasta do serviço) o admin pode bloquear a auto-atribuição em Administração → Configurações → Auto-atribuição: aí a
 * Nota/OV só chega ao usuário pelo despacho. Com o bloqueio ligado, a liberação individual (`service_users.self_assign`) devolve o
 * "Atribuir a mim" a quem o admin escolher. Sem bloqueio, todo usuário com permissão de serviço na atividade continua podendo.
 *
 * Para quem está bloqueado a lista da atividade some: o item "Lista de …" sai do menu (ServiceNav) e a rota `services.main` leva ao
 * Acompanhamento (ServicesController). A regra também vale no servidor (GuardsSelfAssign recusa a chamada) e, como reserva, na própria
 * lista (botões e seleção somem). Cada deployment (ES/SP) guarda a
 * sua configuração em system_settings, pela pasta do serviço (estável entre regiões).
 * O Encerramento tem auto-atribuição própria (Closure\ClosureSettings) e não entra aqui.
 */
class SelfAssignPolicy
{
    /** Atividades com "Atribuir a mim" na lista: pasta do serviço => rótulo. */
    public const ACTIVITIES = [
        'analises'      => 'Análise',
        'analises_pre'  => 'Pré-análise',
        'analises_inc'  => 'Análise (incorporação)',
        'cadastro'      => 'Cadastro',
        'fluxo_reverso' => 'Fluxo Reverso',
        'pagamento'     => 'Pagamento',
    ];

    /** @var array<string, bool> memo por requisição (a lista consulta a regra a cada render) */
    private array $memo = [];

    public static function settingKey(string $folder): string
    {
        return "services.self_assign.blocked.{$folder}";
    }

    public function covers(?Service $service): bool
    {
        return $service !== null && array_key_exists((string) $service->folder, self::ACTIVITIES);
    }

    public function isBlocked(?Service $service): bool
    {
        return $this->covers($service) && SystemSetting::getBool(self::settingKey((string) $service->folder));
    }

    public function setBlocked(string $folder, bool $blocked): void
    {
        abort_unless(array_key_exists($folder, self::ACTIVITIES), 404);

        SystemSetting::setValue(self::settingKey($folder), $blocked ? '1' : '0');
        $this->memo = [];
    }

    /** Pode usar "Atribuir a mim" nesta atividade? */
    public function allows(?User $user, ?Service $service): bool
    {
        if (!$user || !$service) {
            return false;
        }

        if (!$this->isBlocked($service) || $user->superadm) {
            return true;
        }

        return $this->memo["{$user->id}:{$service->uuid}"] ??= ServiceUser::query()
            ->where('user_id', $user->id)
            ->where('service_id', $service->uuid)
            ->where('self_assign', true)
            ->exists();
    }

    /** A lista da atividade fica oculta para o usuário (menu e rota levam ao Acompanhamento)? Sem usuário logado, não. */
    public function hidesList(?User $user, ?Service $service): bool
    {
        return $user !== null && $this->covers($service) && !$this->allows($user, $service);
    }

    public function setReleased(Service $service, string $userId, bool $released): void
    {
        abort_unless($this->covers($service), 404);

        // Só quem já tem permissão de serviço na atividade pode ser liberado (a liberação não dá acesso à atividade).
        ServiceUser::query()->where('service_id', $service->uuid)->where('user_id', $userId)->where('service', true)
            ->update(['self_assign' => $released]);
        $this->memo = [];
    }

    /** @return Collection<int, Service> atividades cobertas que existem neste deployment, na ordem de ACTIVITIES */
    public function services(): Collection
    {
        $folders = array_keys(self::ACTIVITIES);

        return Service::query()->whereIn('folder', $folders)->get()
            ->sortBy(fn (Service $s) => array_search($s->folder, $folders, true))->values();
    }
}
