<?php

namespace App\Models;

use App\Support\Notices\NoticeVars;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aviso do sistema (docs/admin/MANUTENCAO_PROGRAMADA.md): título, mensagem, link opcional, público e período. Aparece numa janela ao
 * abrir a tela, uma vez de manhã e uma à tarde, de `starts_at` a `ends_at`. Gravado só pelo `SystemNoticeService`.
 */
class SystemNotice extends Model
{
    /** Perfis que podem ser escolhidos como público (coluna do usuário => rótulo). Nenhum marcado = todos. */
    public const PROFILES = [
        'internal'     => 'Usuários internos (todos)',
        'onlyparner'   => 'Parceiras',
        'superadm'     => 'Superadm',
        'admin'        => 'Administradores',
        'management'   => 'Gestão',
        'engineer'     => 'Engenheiros',
        'responsible'  => 'Responsáveis',
        'can_dispatch' => 'Despachantes',
    ];

    protected $fillable = ['title', 'message', 'link_url', 'link_label', 'profiles', 'starts_at', 'ends_at', 'created_by', 'canceled_by', 'canceled_at'];

    protected $casts = [
        'profiles'    => 'array',
        'starts_at'   => 'datetime',
        'ends_at'     => 'datetime',
        'canceled_at' => 'datetime',
    ];

    public function CreatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function CanceledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'canceled_by')->withTrashed();
    }

    /** Situação => [rótulo, tom]: programado, no ar, encerrado, cancelado. */
    public function situation(): array
    {
        return match (true) {
            $this->canceled_at !== null  => ['Cancelado', 'muted'],
            $this->ends_at->isPast()     => ['Encerrado', 'muted'],
            $this->starts_at->isFuture() => ['Programado', 'blue'],
            default                      => ['No ar', 'green'],
        };
    }

    /** A pessoa está no público: nenhum perfil marcado (todos) ou tem algum dos marcados. "Internos" = quem não é parceira. */
    public static function reaches(?array $profiles, User $user): bool
    {
        if (empty($profiles)) {
            return true;
        }

        foreach ($profiles as $profile) {
            if ($profile === 'internal' ? !$user->onlyparner : (bool) $user->{$profile}) {
                return true;
            }
        }

        return false;
    }

    /** Público em texto: "Todos" ou os rótulos dos perfis marcados. */
    public function audienceLabel(): string
    {
        return empty($this->profiles) ? 'Todos' : collect($this->profiles)->map(fn ($p) => self::PROFILES[$p] ?? $p)->implode(', ');
    }

    /** Título, mensagem e link com as variáveis permitidas ({APP_URL}, {APP_NAME}) já trocadas: é o que a pessoa vê. */
    public function shown(string $field): ?string
    {
        return NoticeVars::fill($this->{$field});
    }

    public function isOpen(): bool
    {
        return $this->canceled_at === null && $this->ends_at->isFuture();
    }
}
