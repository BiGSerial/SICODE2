<?php

namespace App\Support\Notices;

/**
 * Variáveis permitidas no texto dos avisos e da manutenção (docs/admin/MANUTENCAO_PROGRAMADA.md): só as funcionais, lidas do config
 * (que vem do .env de cada região). Nenhuma outra é substituída: senha, chave e conexão nunca entram em texto mostrado a usuário.
 */
final class NoticeVars
{
    /** Marcador => descrição mostrada na tela. */
    public const VARS = [
        '{APP_URL}'  => 'Endereço do servidor (APP_URL)',
        '{APP_NAME}' => 'Nome da aplicação (APP_NAME)',
    ];

    public static function values(): array
    {
        return [
            '{APP_URL}'  => rtrim((string) config('app.url'), '/'),
            '{APP_NAME}' => (string) config('app.name'),
        ];
    }

    public static function fill(?string $text): ?string
    {
        return $text === null ? null : strtr($text, self::values());
    }
}
