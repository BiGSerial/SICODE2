<?php

namespace App\Services\PendingAlert;

/** Uma pendência do aviso diário, pronta para a tela. */
final class PendingItem
{
    /**
     * @param int $daysLeft dias até vencer, na unidade da regra de cada assunto: negativo = vencida, 0 = vence hoje, 1 = amanhã
     */
    public function __construct(
        public readonly string $kind,     // activity | ri | ri_validate | protest
        public readonly string $subject,  // atividade, "RI Desenho", "Reclamação"
        public readonly string $note,
        public readonly string $todo,
        public readonly int $daysLeft,
        public readonly string $unit,
        public readonly string $url,
    ) {
    }

    public function isLate(): bool
    {
        return $this->daysLeft < 0;
    }

    public function when(): string
    {
        $days     = abs($this->daysLeft);
        $business = $this->unit === 'dias úteis';

        return match (true) {
            $this->daysLeft === 0 => 'Vence hoje',
            $this->daysLeft === 1 => $business ? 'Vence no próximo dia útil' : 'Vence amanhã',
            $this->daysLeft > 1   => "Vence em {$days} " . ($business ? 'dias úteis' : 'dias'),
            $days === 1           => 'Venceu há 1 ' . ($business ? 'dia útil' : 'dia'),
            default               => "Venceu há {$days} " . ($business ? 'dias úteis' : 'dias'),
        };
    }
}
