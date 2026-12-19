<?php

namespace App\Services\Maintenance;

use App\Models\{ScheduledMaintenance, User};
use App\Support\Errors\ErrorCode;
use Carbon\Carbon;
use Illuminate\Support\Facades\{Artisan, Cache, DB, Log};
use Illuminate\Support\Str;

/**
 * Manutenção programada (docs/admin/MANUTENCAO_PROGRAMADA.md). Cada região (banco) agenda a sua; só o superadm.
 *
 * - O aviso aparece em todas as telas 2 h antes (`ANNOUNCE_MINUTES`), com contagem regressiva; dá para fechar até faltarem 30 min
 *   (`LOCK_MINUTES`), depois fica fixo.
 * - Na hora, o agendador (`sicode:maintenance-tick`, a cada minuto) põe o sistema em manutenção (`artisan down`) com o link de
 *   entrada do superadm (`secret`). Mais de `LATE_MINUTES` de atraso (agendador parado): não derruba, marca "não executada".
 * - A volta é manual: o superadm libera na tela (`release`). Se alguém rodar `artisan up` no servidor, o agendador registra.
 */
class MaintenanceService
{
    public const ANNOUNCE_MINUTES = 120;

    public const LOCK_MINUTES = 30;

    /** Antecedência mínima ao agendar: a contagem fixa precisa de tempo para avisar. */
    public const MIN_LEAD_MINUTES = 30;

    public const LATE_MINUTES = 10;

    public const MIN_DURATION = 15;

    public const MAX_DURATION = 480;

    public const DEFAULT_MESSAGE = 'Manutenção programada do SICODE. Salve o seu trabalho antes do horário: o sistema ficará indisponível até a liberação.';

    private const CACHE_KEY = 'scheduled-maintenance:banner';

    private const UPCOMING_KEY = 'scheduled-maintenance:upcoming';

    public function schedule(Carbon $startsAt, int $expectedMinutes, string $message, User $user): ScheduledMaintenance
    {
        $message = trim($message);

        if ($startsAt->lt(now()->addMinutes(self::MIN_LEAD_MINUTES))) {
            throw MaintenanceException::of(ErrorCode::MaintenanceTooSoon, 'Agende com pelo menos ' . self::MIN_LEAD_MINUTES . ' minutos de antecedência, para a contagem regressiva avisar todo mundo.');
        }

        if (mb_strlen($message) < 10 || mb_strlen($message) > 500 || $expectedMinutes < self::MIN_DURATION || $expectedMinutes > self::MAX_DURATION) {
            throw MaintenanceException::of(ErrorCode::MaintenanceInvalid, 'A mensagem deve ter de 10 a 500 caracteres e a duração prevista, de ' . self::MIN_DURATION . ' a ' . self::MAX_DURATION . ' minutos.');
        }

        return DB::transaction(function () use ($startsAt, $expectedMinutes, $message, $user) {
            if (ScheduledMaintenance::query()->whereIn('status', [ScheduledMaintenance::SCHEDULED, ScheduledMaintenance::ACTIVE])->lockForUpdate()->exists()) {
                throw MaintenanceException::of(ErrorCode::MaintenanceOverlap, 'Já existe uma manutenção agendada ou em andamento. Cancele a agendada (ou libere a em andamento) antes de agendar outra.');
            }

            $maintenance = ScheduledMaintenance::create([
                'starts_at'        => $startsAt->copy()->startOfMinute(),
                'expected_minutes' => $expectedMinutes,
                'message'          => $message,
                'status'           => ScheduledMaintenance::SCHEDULED,
                'secret'           => 'manutencao-' . Str::lower(Str::random(32)),
                'created_by'       => $user->id,
            ]);

            $this->forget();

            return $maintenance;
        });
    }

    public function cancel(ScheduledMaintenance $maintenance, User $user): void
    {
        if ($maintenance->status !== ScheduledMaintenance::SCHEDULED) {
            throw MaintenanceException::of(ErrorCode::MaintenanceNotState, 'Só a manutenção agendada (que ainda não começou) pode ser cancelada.');
        }

        $maintenance->forceFill(['status' => ScheduledMaintenance::CANCELED, 'canceled_by' => $user->id, 'canceled_at' => now()])->save();
        $this->forget();
    }

    /** Volta manual: tira o sistema da manutenção e registra quem liberou. */
    public function release(ScheduledMaintenance $maintenance, User $user): void
    {
        if ($maintenance->status !== ScheduledMaintenance::ACTIVE) {
            throw MaintenanceException::of(ErrorCode::MaintenanceNotState, 'Esta manutenção não está em andamento.');
        }

        if (app()->isDownForMaintenance()) {
            Artisan::call('up');
        }

        $maintenance->forceFill(['status' => ScheduledMaintenance::RELEASED, 'released_by' => $user->id, 'released_at' => now()])->save();
        $this->forget();

        Log::info('Manutenção programada liberada.', ['maintenance_id' => $maintenance->id, 'user_id' => $user->id]);
    }

    /**
     * Agendador, a cada minuto: põe em manutenção a que chegou a hora e registra a volta feita fora da tela (`artisan up`).
     *
     * @return string o que fez (para o log do agendador)
     */
    public function tick(): string
    {
        $active = ScheduledMaintenance::query()->where('status', ScheduledMaintenance::ACTIVE)->first();

        if ($active && !app()->isDownForMaintenance()) {
            $active->forceFill(['status' => ScheduledMaintenance::RELEASED, 'released_at' => now()])->save();
            $this->forget();

            return "Manutenção {$active->id} liberada fora da tela (artisan up no servidor).";
        }

        $due = ScheduledMaintenance::query()->where('status', ScheduledMaintenance::SCHEDULED)->where('starts_at', '<=', now())->orderBy('starts_at')->first();

        if (!$due) {
            return 'Nada a fazer.';
        }

        if ($due->starts_at->lt(now()->subMinutes(self::LATE_MINUTES))) {
            $due->forceFill(['status' => ScheduledMaintenance::MISSED])->save();
            $this->forget();
            Log::warning('Manutenção programada não executada: o agendador passou da hora.', ['maintenance_id' => $due->id, 'starts_at' => $due->starts_at]);

            return "Manutenção {$due->id} NÃO executada: mais de " . self::LATE_MINUTES . ' min de atraso.';
        }

        $due->forceFill(['status' => ScheduledMaintenance::ACTIVE, 'activated_at' => now()])->save();
        $this->forget();

        // A página de manutenção é montada agora (lê a manutenção ativa); `refresh` recarrega a página de quem esperar nela.
        Artisan::call('down', ['--secret' => $due->secret, '--render' => 'errors.maintenance', '--retry' => 60, '--refresh' => 120]);

        Log::warning('Sistema em manutenção programada.', ['maintenance_id' => $due->id]);

        return "Manutenção {$due->id} iniciada.";
    }

    /**
     * O que o aviso mostra agora (a manutenção que começa em até 2 h, ou a em andamento), ou null. Cache curto: toda página e o poll
     * do aviso leem daqui.
     *
     * @return array{id: int, starts_at: string, seconds: int, lock_seconds: int, message: string, expected_end: string, active: bool}|null
     */
    public function banner(): ?array
    {
        $data = Cache::remember(self::CACHE_KEY, 30, function () {
            $m = ScheduledMaintenance::query()
                ->where(fn ($q) => $q->where('status', ScheduledMaintenance::ACTIVE)
                    ->orWhere(fn ($s) => $s->where('status', ScheduledMaintenance::SCHEDULED)->where('starts_at', '<=', now()->addMinutes(self::ANNOUNCE_MINUTES))))
                ->orderBy('starts_at')
                ->first();

            return $m ? ['id' => $m->id, 'starts_at' => $m->starts_at->toIso8601String(), 'message' => \App\Support\Notices\NoticeVars::fill($m->message), 'expected_end' => $m->expectedEnd()->format('d/m/Y H:i'), 'active' => $m->status === ScheduledMaintenance::ACTIVE] : false;
        });

        if (!$data) {
            return null;
        }

        // Segundos contados agora (o cache guarda o horário, não a contagem).
        return $data + ['seconds' => max(0, (int) now()->diffInSeconds(Carbon::parse($data['starts_at']), false)), 'lock_seconds' => self::LOCK_MINUTES * 60];
    }

    /**
     * Janela de aviso: a manutenção agendada (que ainda não começou), se a pessoa ainda não fechou a janela neste período
     * (manhã até 11h59, tarde a partir das 12h). Uma vez de manhã e uma à tarde, desde o agendamento até o início.
     */
    public function noticeFor(User $user): ?ScheduledMaintenance
    {
        $id = Cache::remember(self::UPCOMING_KEY, 30, fn () => ScheduledMaintenance::query()
            ->where('status', ScheduledMaintenance::SCHEDULED)->where('starts_at', '>', now())->orderBy('starts_at')->value('id') ?? false);

        if (!$id) {
            return null;
        }

        $seen = DB::table('scheduled_maintenance_notices')->where(['scheduled_maintenance_id' => $id, 'user_id' => $user->id, 'period' => self::period()])->exists();

        return $seen ? null : ScheduledMaintenance::find($id);
    }

    /** Fechou a janela: não volta neste período. */
    public function markNoticeSeen(User $user, int $maintenanceId): void
    {
        if (!ScheduledMaintenance::query()->whereKey($maintenanceId)->exists()) {
            return;
        }

        DB::table('scheduled_maintenance_notices')->insertOrIgnore([
            'scheduled_maintenance_id' => $maintenanceId,
            'user_id'                  => $user->id,
            'period'                   => self::period(),
            'seen_at'                  => now(),
        ]);
    }

    /** Período da janela de aviso: o dia e a metade (manhã até 11h59, tarde a partir das 12h). */
    public static function period(?Carbon $at = null): string
    {
        $at ??= now();

        return $at->format('Y-m-d') . ($at->hour < 12 ? '-manha' : '-tarde');
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::UPCOMING_KEY);
    }
}
