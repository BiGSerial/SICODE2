<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

/**
 * Um dado de identidade que o usuário deixou de ter (e-mail, matrícula, empresa ou nome).
 * Ver docs/admin/USUARIOS.md § "Histórico de identidade".
 */
class UserIdentityHistory extends Model
{
    public const UPDATED_AT = null;

    /** Campo do model => nome gravado em `field`. */
    public const TRACKED = [
        'email'        => 'email',
        'Registration' => 'registration',
        'company_id'   => 'company',
        'name'         => 'name',
    ];

    protected $table = 'user_identity_history';

    protected $fillable = ['user_id', 'field', 'old_value', 'new_value', 'changed_by'];

    private static ?bool $available = null;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** A tabela existe? (memo por processo: a migration pode ainda não ter rodado no deploy). */
    public static function available(): bool
    {
        return self::$available ??= Schema::hasTable('user_identity_history');
    }

    /** Só para testes que criam/derrubam a tabela. */
    public static function forgetAvailability(): void
    {
        self::$available = null;
    }

    /** Grava o que mudou nos campos de identidade de um usuário que está sendo atualizado. */
    public static function recordChanges(User $user): void
    {
        if (!$user->exists || !self::available()) {
            return;
        }

        $rows = [];

        foreach (self::TRACKED as $attribute => $field) {
            if (!$user->isDirty($attribute)) {
                continue;
            }

            $old = trim((string) $user->getOriginal($attribute));
            $new = trim((string) $user->getAttribute($attribute));

            if ($old === '' || mb_strtolower($old) === mb_strtolower($new)) {
                continue;
            }

            $rows[] = [
                'user_id'    => $user->getKey(),
                'field'      => $field,
                'old_value'  => mb_substr($old, 0, 255),
                'new_value'  => $new === '' ? null : mb_substr($new, 0, 255),
                'changed_by' => auth()->id(),
                'created_at' => now(),
            ];
        }

        if ($rows) {
            static::query()->insert($rows);
        }
    }
}
