<?php

namespace App\Services\Closure;

/**
 * Barra "Próximo passo" dos formulários de encerramento (componente `<x-closure.next-step>`).
 *
 * Etapa: `label`, `message`, `icon`, `required` (bloqueia o Encerrar) e `state`: `done` | `current` | `todo` | `warning`.
 * Mesmo contrato da barra da Fiscalização (Jobform), em uma classe reaproveitável e testável sem Livewire.
 */
final class CloseSteps
{
    /** Etapa obrigatória: pendente (`todo`) ou pronta (`done`). */
    public static function required(string $label, bool $done, string $pendingMessage, string $icon): array
    {
        return [
            'label'    => $label,
            'message'  => $done ? "{$label} preenchido." : $pendingMessage,
            'icon'     => $icon,
            'required' => true,
            'state'    => $done ? 'done' : 'todo',
        ];
    }

    /** Lembrete: nunca bloqueia; `warning` enquanto não estiver em ordem. */
    public static function reminder(string $label, bool $ok, string $okMessage, string $warnMessage, string $icon): array
    {
        return ['label' => $label, 'message' => $ok ? $okMessage : $warnMessage, 'icon' => $icon, 'required' => false, 'state' => $ok ? 'done' : 'warning'];
    }

    /** Acrescenta a etapa final "Encerrar" quando todas as obrigatórias estão prontas e marca a primeira pendente como atual. */
    public static function finish(array $steps): array
    {
        if (self::canFinish($steps)) {
            $steps[] = ['label' => 'Encerrar', 'message' => 'Etapas obrigatórias concluídas. Encerramento liberado.', 'icon' => 'ri-checkbox-circle-line', 'required' => true, 'state' => 'done'];
        }

        foreach ($steps as &$step) {
            if (($step['required'] ?? false) && $step['state'] === 'todo') {
                $step['state'] = 'current';

                break;
            }
        }

        return $steps;
    }

    public static function canFinish(array $steps): bool
    {
        return collect($steps)->where('required', true)->every(fn (array $step) => $step['state'] === 'done');
    }

    /** @return array{icon: string, iconClass: string, label: string, message: string, ready: bool} etapa em destaque na barra. */
    public static function summary(array $steps): array
    {
        $collection = collect($steps);
        $ready      = self::canFinish($steps);
        // Pronto: destaca o "Encerrar" (os lembretes continuam nos selos); pendente: a etapa atual.
        $current = $ready
            ? $collection->firstWhere('label', 'Encerrar')
            : ($collection->firstWhere('state', 'current') ?? $collection->firstWhere('state', 'warning'));
        $current ??= $collection->last();

        return [
            'icon'      => $current['icon'] ?? 'ri-information-line',
            'iconClass' => $ready ? 'is-ready' : 'is-warning',
            'label'     => $current['label'] ?? 'Pronto para encerrar',
            'message'   => $current['message'] ?? 'Todas as etapas obrigatórias foram preenchidas.',
            'ready'     => $ready,
        ];
    }

    public static function filled(mixed $value): bool
    {
        return !is_null($value) && trim((string) $value) !== '';
    }
}
