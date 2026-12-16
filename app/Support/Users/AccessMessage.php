<?php

namespace App\Support\Users;

use App\Models\User;

/**
 * Texto "Copiar acesso" para mandar ao usuário (Teams, e-mail). O servidor vem do APP_URL do ambiente (cada região tem o seu).
 *
 *   ==== ACESSO AO SICODE ====
 *   Usuário: Fulano de Tal
 *   Empresa: Company Name
 *   E-mail: xpto@empresa.com.br
 *   Senha: 123456
 *   Servidor: http://edpbr1204/es/
 *   ==========================
 *   Troque a senha no primeiro acesso.
 */
final class AccessMessage
{
    /** Senha temporária padrão: a pessoa é obrigada a trocar no primeiro acesso (`first_pass`). */
    public const TEMP_PASSWORD = '123456';

    public static function serverUrl(): string
    {
        return rtrim((string) config('app.url'), '/') . '/';
    }

    /**
     * @param bool|null $temporaryPassword true = senha temporária (novo ou senha redefinida); null = lê `first_pass` do usuário.
     */
    public static function for(User $user, ?bool $temporaryPassword = null): string
    {
        return self::text(
            (string) $user->name,
            (string) ($user->Company?->name ?? ''),
            (string) $user->email,
            $temporaryPassword ?? (bool) $user->first_pass,
        );
    }

    public static function text(string $name, string $company, string $email, bool $temporaryPassword): string
    {
        $lines = [
            '==== ACESSO AO SICODE ====',
            'Usuário: ' . (trim($name) ?: '—'),
            'Empresa: ' . (trim($company) ?: '—'),
            'E-mail: ' . trim($email),
            'Senha: ' . ($temporaryPassword ? self::TEMP_PASSWORD : 'a mesma que você já usa'),
            'Servidor: ' . self::serverUrl(),
            '==========================',
        ];

        $lines[] = $temporaryPassword
            ? 'Troque a senha no primeiro acesso.'
            : 'Esqueceu a senha? Peça ao administrador para redefinir.';

        return implode("\n", $lines);
    }
}
