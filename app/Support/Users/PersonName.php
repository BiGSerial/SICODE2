<?php

namespace App\Support\Users;

use Illuminate\Support\Str;

/**
 * Nome de pessoa pronto para comparar: sem acento, minúsculo, sem conectivos ("da", "de"…) e sem agnomes ("Junior", "Filho"…).
 * Usado pela busca por contexto de usuários (App\Services\Users\UserIdentityMatcher; docs/admin/USUARIOS.md).
 */
final class PersonName
{
    private const PARTICLES = ['da', 'das', 'de', 'des', 'di', 'do', 'dos', 'du', 'e', 'y', 'del', 'della', 'van', 'von'];

    private const SUFFIXES = ['junior', 'jr', 'filho', 'fo', 'neto', 'sobrinho', 'segundo', 'terceiro', 'ii', 'iii'];

    /** Texto só com letras a-z, dígitos e espaço simples. */
    public static function normalize(?string $text): string
    {
        $text = mb_strtolower(Str::ascii((string) $text));
        $text = preg_replace('/[^a-z0-9 ]+/', ' ', $text) ?? '';

        return trim(preg_replace('/\s+/', ' ', $text) ?? '');
    }

    /**
     * Pedaços significativos do nome, na ordem: "Genival Marques de Sousa Junior" → [genival, marques, sousa].
     * Uma letra sozinha (abreviação "M.") é mantida: vale como inicial.
     *
     * @return list<string>
     */
    public static function tokens(?string $name): array
    {
        $parts = explode(' ', self::normalize($name));

        return array_values(array_filter(
            $parts,
            fn (string $p) => $p !== '' && !in_array($p, self::PARTICLES, true) && !in_array($p, self::SUFFIXES, true)
        ));
    }

    /**
     * Chave fonética simples para português: Thiago = Tiago, Luiz = Luis, Phelipe = Felipe, Wellington = Uelinton…
     * Não é Soundex: só junta grafias que soam iguais, para não aproximar nomes diferentes.
     */
    public static function phonetic(string $token): string
    {
        $t = self::normalize($token);

        $t = strtr($t, ['y' => 'i', 'w' => 'v', 'k' => 'q']);
        $t = str_replace(['ph', 'th', 'sh', 'ch', 'lh', 'nh'], ['f', 't', 'x', 'x', 'li', 'ni'], $t);
        $t = preg_replace('/^h/', '', $t) ?? $t;
        $t = preg_replace('/qu([ei])/', 'q$1', $t) ?? $t;   // Henrique = Henrike
        $t = preg_replace('/c([ei])/', 's$1', $t) ?? $t;     // Cecília = Sesília
        $t = preg_replace('/c([aou]|$)/', 'q$1', $t) ?? $t;  // Carla = Karla
        $t = preg_replace('/z/', 's', $t) ?? $t;
        $t = preg_replace('/(.)\1+/', '$1', $t) ?? $t;   // letras dobradas
        $t = preg_replace('/m$/', 'n', $t) ?? $t;        // Willam / Willan

        return $t;
    }

    /**
     * Quão parecidos são dois pedaços de nome (0 a 1): igual 1 · mesma pronúncia 0,9 · erro de digitação 0,8 · inicial 0,5.
     */
    public static function tokenSimilarity(string $a, string $b): float
    {
        if ($a === '' || $b === '') {
            return 0.0;
        }

        if ($a === $b) {
            return 1.0;
        }

        if (strlen($a) === 1 || strlen($b) === 1) {
            return $a[0] === $b[0] ? 0.5 : 0.0;
        }

        if (self::phonetic($a) === self::phonetic($b)) {
            return 0.9;
        }

        $shorter = min(strlen($a), strlen($b));
        $limit   = $shorter >= 7 ? 2 : ($shorter >= 4 ? 1 : 0);

        if ($limit > 0 && (levenshtein($a, $b) <= $limit || self::isTransposition($a, $b))) {
            return 0.8;
        }

        return 0.0;
    }

    /** Duas letras vizinhas trocadas ("Gracsa" × "Gracas"): um erro de digitação só. */
    private static function isTransposition(string $a, string $b): bool
    {
        if (strlen($a) !== strlen($b)) {
            return false;
        }

        $diff = [];

        for ($i = 0, $n = strlen($a); $i < $n; $i++) {
            if ($a[$i] !== $b[$i]) {
                $diff[] = $i;
            }
        }

        return count($diff) === 2 && $diff[1] === $diff[0] + 1 && $a[$diff[0]] === $b[$diff[1]] && $a[$diff[1]] === $b[$diff[0]];
    }

    /** Parte antes do @, só letras e dígitos ("reginaldo.ls" → "reginaldols"). */
    public static function emailLocal(?string $email): string
    {
        $local = explode('@', mb_strtolower(trim((string) $email)))[0] ?? '';

        return preg_replace('/[^a-z0-9]/', '', Str::ascii($local)) ?? '';
    }

    /** Matrícula comparável: só letras e dígitos, maiúsculas, sem zeros à esquerda ("EC 05967" = "ec5967"). */
    public static function registration(?string $value): string
    {
        $value = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $value) ?? '');

        return ltrim(preg_replace('/^([A-Z]*)0+/', '$1', $value) ?? $value);
    }
}
