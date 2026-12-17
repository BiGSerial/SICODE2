<?php

namespace App\Support\Users;

use App\Models\User;

/**
 * Senha temporária de quem entra pelo login do próprio sistema (usuário novo, reativado ou senha redefinida).
 *
 * - Gerada na hora, diferente para cada pessoa (nada de senha fixa no código).
 * - Fica guardada criptografada (`users.temporary_password`, cast `encrypted`) só até a pessoa trocar: o "Copiar acesso"
 *   repete o texto enquanto ela vale. Trocar a senha apaga a cópia (User::booted).
 * - `first_pass` obriga a troca no primeiro acesso.
 *
 * Com login pelo Entra ID (docs/identidade/PLANO_IDENTIDADE_CENTRAL.md), a senha é da conta Microsoft e cuidada pela
 * administração da EDP: o sistema não gera senha para essas pessoas.
 */
final class TemporaryPassword
{
    /** Sem caracteres que se confundem ao ler ou ditar (0/O, 1/l/I). */
    private const UPPER = 'ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const LOWER = 'abcdefghijkmnpqrstuvwxyz';

    private const DIGITS = '23456789';

    /** Ex.: "Kp7m-Qx4t": 8 caracteres e um hífen, com maiúscula, minúscula e número. */
    public static function generate(): string
    {
        $all   = self::UPPER . self::LOWER . self::DIGITS;
        $chars = [self::pick(self::UPPER), self::pick(self::LOWER), self::pick(self::DIGITS)];

        while (count($chars) < 8) {
            $chars[] = self::pick($all);
        }

        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j                       = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', array_slice($chars, 0, 4)) . '-' . implode('', array_slice($chars, 4));
    }

    /**
     * Atributos para criar o cadastro já com a senha temporária (`User::query()->forceCreate([...] + attributes())`),
     * para quem insere numa vez só.
     *
     * @return array{password: string, first_pass: true, temporary_password: string}
     */
    public static function attributes(): array
    {
        $plain = self::generate();

        return ['password' => $plain, 'first_pass' => true, 'temporary_password' => $plain];
    }

    /** Coloca uma senha nova no cadastro, sem salvar. Devolve a senha em texto para o carimbo de acesso. */
    public static function assign(User $user): string
    {
        $attributes = self::attributes();
        $user->forceFill($attributes);

        return $attributes['password'];
    }

    /** Redefine e salva. */
    public static function reset(User $user): string
    {
        $plain = self::assign($user);
        $user->save();

        return $plain;
    }

    /** A senha temporária que ainda vale, ou null (já trocou, ou é anterior a este recurso). */
    public static function current(User $user): ?string
    {
        if (!$user->first_pass) {
            return null;
        }

        try {
            $value = $user->temporary_password;
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            return null; // criptografada com outra APP_KEY: vale redefinir
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function pick(string $set): string
    {
        return $set[random_int(0, strlen($set) - 1)];
    }
}
