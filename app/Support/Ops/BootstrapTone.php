<?php

namespace App\Support\Ops;

/**
 * Converte a classe de cor do Bootstrap que os models ainda devolvem (`text-bg-success`, `bg-warning`...) no tom semântico
 * de `<x-ops.badge>` (green | blue | amber | red | teal | muted), mantendo o sentido da cor.
 */
final class BootstrapTone
{
    public static function tone(?string $class): string
    {
        $class = (string) $class;

        return match (true) {
            str_contains($class, 'success') => 'green',
            str_contains($class, 'warning') => 'amber',
            str_contains($class, 'danger')  => 'red',
            str_contains($class, 'primary') => 'blue',
            str_contains($class, 'info')    => 'teal',
            default                         => 'muted',
        };
    }
}
