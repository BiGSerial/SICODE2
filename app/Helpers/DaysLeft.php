<?php

namespace App\Helpers;

use App\Models\Note;
use App\Services\Calendar\BusinessCalendar;
use Carbon\Carbon;

final class DaysLeft
{
    public ?Note $note = null;

    public function __construct(?Note $note = null) // Make $note nullable and optional
    {
        $this->note = $note;
    }

    public static function convertMensalizationToDate(?string $mesalization): ?string
    {
        if (empty($mesalization) || $mesalization === 'erro') {
            return null;
        }

        preg_match('/\d+\/\d+/', $mesalization, $matches);

        if (empty($matches)) {
            return null;
        }

        [$mes, $ano] = explode('/', $matches[0]);

        $mes = (int) $mes; // Convert to integer for validation

        if ($mes >= 1 && $mes <= 12) { // Validate month value
            return "{$ano}-{$mes}-28 0:00:00";
        } else {
            return "{$ano}-12-28 0:00:00"; // Default to December if month is invalid
        }
    }

    /**
     * Vencimento que a nota deve ter gravado em `notes.dt_vencimento` (Y-m-d), pela regra de cada tipo:
     *  - Nota (`type_note = 1`): a mensalização, sempre o dia 28 do mês dela (mês inválido = dezembro); sem mensalização, sem vencimento (null);
     *  - OV (`type_note = 2`): a data da origem (`dtVencimento`); origem vazia, hoje + `days_left` (preenche o vazio); sem nenhum dos dois, null.
     * Quem sincroniza só grava o resultado quando ele existe: origem vazia nunca apaga o vencimento que a nota já tem.
     */
    public static function resolveDueDate(int $typeNote, mixed $sourceDueDate, ?string $mesalization, mixed $daysLeft): ?string
    {
        if ($typeNote === 1) {
            $date = self::convertMensalizationToDate($mesalization);

            return $date ? Carbon::parse($date)->format('Y-m-d') : null;
        }

        $source = self::parseDueDate($sourceDueDate);

        if ($source !== null) {
            return $source;
        }

        return $daysLeft === null || $daysLeft === '' ? null : Carbon::today()->addDays((int) $daysLeft)->format('Y-m-d');
    }

    /**
     * Normaliza a data de vencimento vinda da origem (dtVencimento) para Y-m-d.
     * Vazio, não parseável ou ano anterior a 2000 (sentinelas do SQL Server) é inválido.
     */
    public static function parseDueDate($value): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        try {
            $date = Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }

        return $date->year >= 2000 ? $date->format('Y-m-d') : null;
    }

    /**
     * Dias entre hoje e o vencimento, só por data (hora ignorada): vencimento hoje = 0, amanhã = 1, ontem = -1.
     * O "Prazo real" é `30 - isto`: vence hoje 30, venceu ontem 31, vence amanhã 29.
     */
    public static function daysUntil(Carbon $due): int
    {
        return (int) Carbon::today()->diffInDays($due->copy()->startOfDay(), false);
    }

    /**
     * `notes.dt_vencimento` válido (2000 em diante), de qualquer tipo. Se a coluna não veio no select do model,
     * consulta o banco para não sobrescrever uma data da origem com a calculada.
     */
    private function columnDueDate(): ?Carbon
    {
        if (!$this->note) {
            return null;
        }

        $value = array_key_exists('dt_vencimento', $this->note->getAttributes())
            ? $this->note->dt_vencimento
            : ($this->note->exists
                ? Note::whereKey($this->note->getKey())->value('dt_vencimento')
                : null);

        $date = DaysLeft::parseDueDate($value);

        return $date ? Carbon::parse($date)->startOfDay() : null;
    }

    /** Só OVs (type_note = 2) usam dt_vencimento como fonte própria; a Nota deriva da mensalização. */
    private function storedDueDate(): ?Carbon
    {
        return $this->note && $this->note->type_note == 2 ? $this->columnDueDate() : null;
    }

    /**
     * Vencimento da OV: usa dt_vencimento quando válido; senão calcula a partir de
     * days_left e grava (a próxima atualização da origem sobrescreve/zera o campo).
     */
    private function resolveOvDueDate(): ?Carbon
    {
        $stored = $this->storedDueDate();

        if ($stored) {
            return $stored;
        }

        $date = Carbon::today()->addDays((int) ($this->note->days_left ?? 0));

        // Só OVs persistem a data calculada; outros tipos mantêm o cálculo em memória.
        if ($this->note->type_note == 2 && $this->note->days_left !== null && $this->note->exists) {
            // Update direto: não dispara eventos nem mexe em updated_at.
            Note::whereKey($this->note->getKey())->update(['dt_vencimento' => $date->format('Y-m-d')]);
            $this->note->setAttribute('dt_vencimento', $date->format('Y-m-d'));
            $this->note->syncOriginalAttribute('dt_vencimento');
        }

        return $date;
    }

    public function getDaysLeft(): int
    {
        if (!$this->note) {
            return 0; // Or handle the case where $note is null appropriately
        }

        if ($this->note->type_note == 1) {
            $column = $this->columnDueDate();

            if ($column) {
                return self::daysUntil($column);
            }

            $dataString = $this->convertMensalizationToDate($this->note->mesalization);

            if ($dataString === null) {
                return 0; // Or handle null date appropriately
            }

            try {
                $dataCarbon = Carbon::parse($dataString);
            } catch (\Exception $e) {
                // Handle parsing errors (e.g., invalid date format)
                return 0; // Or log the error and return a default value
            }

            return self::daysUntil($dataCarbon);
        } else {
            $due = $this->resolveOvDueDate();

            return $due ? self::daysUntil($due) : 0;
        }
    }

    /**
     * Vencimento da nota (só data) ou null quando não há de onde tirar: `dt_vencimento`; na Nota, a mensalização; senão hoje + `days_left` da origem.
     */
    public function dueDate(): ?Carbon
    {
        if (!$this->note) {
            return null;
        }

        $column = $this->columnDueDate();

        if ($column) {
            return $column;
        }

        if ($this->note->type_note == 1) {
            $dataString = $this->convertMensalizationToDate($this->note->mesalization);

            if ($dataString !== null) {
                return Carbon::parse($dataString)->startOfDay();
            }
        } elseif ($this->note->days_left !== null) {
            return $this->resolveOvDueDate();
        }

        // Nota sem vencimento nem mensalização: o `days_left` da origem é o que há (como as telas mostravam antes).
        return $this->note->days_left === null ? null : Carbon::today()->addDays((int) $this->note->days_left);
    }

    /**
     * Como `getDaysLeft()`, mas null quando a nota não tem de onde tirar o vencimento (sem `dt_vencimento`, mensalização nem `days_left`).
     *
     * Sem argumento: dias que faltam, decrescente (vence hoje 0, amanhã 1, ontem -1).
     * Com `$total`: o consumido desse prazo, progressivo, `$total - dias que faltam` (`remaining(30)`: vence hoje 30, ontem 31, amanhã 29).
     * `$businessDays = true` conta só dias úteis até o vencimento (sem sábado, domingo e feriado do estado), em vez de dias corridos.
     */
    public function remaining(?int $total = null, bool $businessDays = false): ?int
    {
        $due = $this->dueDate();

        if ($due === null) {
            return null;
        }

        $days = $businessDays ? app(BusinessCalendar::class)->between(Carbon::today(), $due) : self::daysUntil($due);

        return $total === null ? $days : $total - $days;
    }

    public function getLastDate(): string
    {
        if (!$this->note) {
            return '---'; // Or handle the case where $note is null appropriately
        }

        if ($this->note->type_note == 1) {
            $column = $this->columnDueDate();

            if ($column) {
                return $column->format('d/m/Y');
            }

            $dataString = $this->convertMensalizationToDate($this->note->mesalization);

            if ($dataString === null) {
                return '---'; // Or handle null date appropriately
            }

            try {
                return Carbon::parse($dataString)->format('d/m/Y');
            } catch (\Exception $e) {
                return '---'; // Handle parsing errors
            }
        } else {
            return ($this->resolveOvDueDate() ?? Carbon::today())->format('d/m/Y');
        }
    }
}
