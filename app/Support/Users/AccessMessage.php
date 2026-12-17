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
 *   Senha: Kp7m-Qx4t
 *   Servidor: http://edpbr1204/es/
 *   ==========================
 *   Troque a senha no primeiro acesso.
 *
 * A senha é a temporária gerada para a pessoa (TemporaryPassword) e só aparece enquanto ela não trocou.
 */
final class AccessMessage
{
    public static function serverUrl(): string
    {
        return rtrim((string) config('app.url'), '/') . '/';
    }

    public static function for(User $user): string
    {
        return self::text(
            (string) $user->name,
            (string) ($user->Company?->name ?? ''),
            (string) $user->email,
            TemporaryPassword::current($user),
            (bool) $user->first_pass,
        );
    }

    /**
     * Lista para a janela "Senhas geradas" depois de uma redefinição em massa.
     *
     * @param iterable<User> $users
     * @return list<array{id: string, name: string, email: string, company: string, password: ?string, access: string}>
     */
    public static function issued(iterable $users): array
    {
        $out = [];

        foreach ($users as $user) {
            $out[] = [
                'id'       => (string) $user->id,
                'name'     => (string) $user->name,
                'email'    => (string) $user->email,
                'company'  => (string) ($user->Company?->name ?? ''),
                'password' => TemporaryPassword::current($user),
                'access'   => self::for($user),
            ];
        }

        return $out;
    }

    /**
     * @param string|null $password  senha temporária que ainda vale (null = não há uma para mostrar)
     * @param bool        $mustChange a pessoa ainda precisa trocar a senha (`first_pass`)
     */
    public static function text(string $name, string $company, string $email, ?string $password, bool $mustChange): string
    {
        $passwordLine = match (true) {
            $password !== null => $password,
            $mustChange        => 'a temporária enviada antes (se não tiver, peça ao administrador para redefinir)',
            default            => 'a mesma que você já usa',
        };

        return implode("\n", [
            '==== ACESSO AO SICODE ====',
            'Usuário: ' . (trim($name) ?: '—'),
            'Empresa: ' . (trim($company) ?: '—'),
            'E-mail: ' . trim($email),
            'Senha: ' . $passwordLine,
            'Servidor: ' . self::serverUrl(),
            '==========================',
            $mustChange ? 'Troque a senha no primeiro acesso.' : 'Esqueceu a senha? Peça ao administrador para redefinir.',
        ]);
    }
}
