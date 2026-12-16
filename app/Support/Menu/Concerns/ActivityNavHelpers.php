<?php

namespace App\Support\Menu\Concerns;

use App\Models\Service;
use App\Services\Closure\ClosureArea;

/**
 * Apoio dos menus de atividade (despacho e serviço): a atividade aberta vem no contexto (`service`) e o desenho do menu varia por
 * `variant` (a pasta da atividade). Mantém um módulo só, com o nome da atividade.
 */
trait ActivityNavHelpers
{
    /**
     * @param array<string, mixed> $context
     *
     * @return array{0: ?object, 1: string}
     */
    protected static function activity(array $context): array
    {
        return [$context['service'] ?? null, (string) ($context['variant'] ?? 'generic')];
    }

    /**
     * Módulo único da atividade.
     *
     * @param array<int, array<string, mixed>> $groups
     *
     * @return array<string, array<string, mixed>>
     */
    protected static function activityModule(?object $service, string $hint, array $groups, string $icon = 'ri-stack-line'): array
    {
        return [
            'atividade' => [
                'label'  => $service?->service ?: 'Atividade',
                'icon'   => $icon,
                'hint'   => $hint,
                'groups' => $groups,
            ],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $items
     *
     * @return array<string, mixed>
     */
    protected static function group(string $key, string $label, string $icon, array $items): array
    {
        return ['key' => $key, 'label' => $label, 'icon' => $icon, 'items' => $items];
    }

    /**
     * Encerramento no despacho de Medição (pagamento) e Fiscalização: Ordens em acompanhamento, que o despachante pode antecipar por RI.
     * No Serviço não há: o que o Encerramento pede chega em "Meus RIs".
     *
     * @return array<string, mixed>|null
     */
    protected static function closureInboxGroup(object $service): ?array
    {
        $area = ClosureArea::forFolder((string) ($service->folder ?? ''));

        if (!$area) {
            return null;
        }

        return self::group('encerramento', 'Encerramento', 'ri-door-lock-line', [
            self::item('enc-acomp', 'Em acompanhamento', 'dispatch.closure_inbox', 'ri-eye-line', [], [['components.count.closure-inbox-count', ['area' => $area]]], ['service' => $service->uuid], ['can' => 'closure.inbox.' . strtolower($area)]),
        ]);
    }
}
