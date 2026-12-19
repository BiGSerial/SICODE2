<?php

namespace App\Services\Maintenance;

use App\Models\{SystemNotice, User};
use App\Support\Errors\ErrorCode;
use App\Support\Notices\NoticeVars;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Cache, DB};

/**
 * Avisos do sistema (docs/admin/MANUTENCAO_PROGRAMADA.md): o superadm escreve título, mensagem, link opcional (ex.: o novo endereço),
 * público e período; cada pessoa vê a janela uma vez de manhã e uma à tarde enquanto o aviso estiver no ar. Mesmo período da janela da
 * manutenção (`MaintenanceService::period()`).
 */
class SystemNoticeService
{
    public const MAX_DAYS = 90;

    private const CACHE_KEY = 'system-notices:open';

    public function create(array $data, User $by): SystemNotice
    {
        $title    = trim((string) ($data['title'] ?? ''));
        $message  = trim((string) ($data['message'] ?? ''));
        $url      = trim((string) ($data['link_url'] ?? '')) ?: null;
        $label    = trim((string) ($data['link_label'] ?? '')) ?: null;
        $profiles = array_values(array_unique(array_filter((array) ($data['profiles'] ?? []))));
        $starts   = $data['starts_at'] instanceof Carbon ? $data['starts_at'] : Carbon::parse($data['starts_at']);
        $ends     = $data['ends_at'] instanceof Carbon ? $data['ends_at'] : Carbon::parse($data['ends_at']);

        $fail = fn (string $msg) => throw MaintenanceException::of(ErrorCode::NoticeInvalid, $msg);

        mb_strlen($title) < 5 || mb_strlen($title) > 120 ? $fail('O título precisa ter de 5 a 120 caracteres.') : null;
        mb_strlen($message) < 10 || mb_strlen($message) > 1000 ? $fail('A mensagem precisa ter de 10 a 1.000 caracteres.') : null;
        $shownUrl = NoticeVars::fill($url);
        $url !== null && (!filter_var($shownUrl, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $shownUrl)) ? $fail('O link precisa ser um endereço completo, começando com http:// ou https:// (ou com {APP_URL}).') : null;
        $label !== null && mb_strlen($label) > 60 ? $fail('O texto do botão do link pode ter até 60 caracteres.') : null;
        array_diff($profiles, array_keys(SystemNotice::PROFILES)) ? $fail('Perfil desconhecido no público do aviso.') : null;
        $ends->lte($starts) ? $fail('O fim precisa ser depois do início.') : null;
        $ends->lte(now()) ? $fail('O fim precisa estar no futuro.') : null;
        (int) $starts->diffInDays($ends, true) > self::MAX_DAYS ? $fail('Um aviso fica no ar por até ' . self::MAX_DAYS . ' dias.') : null;

        $notice = SystemNotice::create([
            'title'      => $title,
            'message'    => $message,
            'link_url'   => $url,
            'link_label' => $url ? ($label ?? 'Abrir o link') : null,
            'profiles'   => $profiles ?: null,
            'starts_at'  => $starts,
            'ends_at'    => $ends,
            'created_by' => $by->id,
        ]);
        $this->forget();

        return $notice;
    }

    public function cancel(SystemNotice $notice, User $by): void
    {
        if (!$notice->isOpen()) {
            throw MaintenanceException::of(ErrorCode::NoticeNotState, 'Este aviso já foi encerrado ou cancelado.');
        }

        $notice->update(['canceled_by' => $by->id, 'canceled_at' => now()]);
        $this->forget();
    }

    /** Avisos no ar para a pessoa (pelos perfis escolhidos) que ela ainda não fechou neste período, do mais antigo para o mais novo. */
    public function pendingFor(User $user): Collection
    {
        $open = Cache::remember(self::CACHE_KEY, 30, fn () => SystemNotice::query()
            ->whereNull('canceled_at')->where('starts_at', '<=', now())->where('ends_at', '>', now())
            ->orderBy('starts_at')->get(['id', 'profiles'])->map(fn ($n) => [$n->id, $n->profiles])->all());

        $ids = collect($open)->filter(fn ($n) => SystemNotice::reaches($n[1], $user))->pluck(0);

        if ($ids->isEmpty()) {
            return collect();
        }

        $seen = DB::table('system_notice_views')->where('user_id', $user->id)->where('period', MaintenanceService::period())
            ->whereIn('system_notice_id', $ids)->pluck('system_notice_id');

        $pending = $ids->diff($seen);

        return $pending->isEmpty() ? collect() : SystemNotice::query()->whereKey($pending)->orderBy('starts_at')->get();
    }

    /** Fechou a janela: não volta neste período. */
    public function markSeen(User $user, int $noticeId): void
    {
        if (!SystemNotice::query()->whereKey($noticeId)->exists()) {
            return;
        }

        DB::table('system_notice_views')->insertOrIgnore([
            'system_notice_id' => $noticeId,
            'user_id'          => $user->id,
            'period'           => MaintenanceService::period(),
            'seen_at'          => now(),
        ]);
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
