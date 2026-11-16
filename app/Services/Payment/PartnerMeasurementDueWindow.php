<?php

namespace App\Services\Payment;

use App\Services\Ops\DueWindow;

/**
 * Vencimento da Lista para medição da PARCEIRA (Despacho parceiro): o vencimento da própria nota, o mesmo do selo que ela vê
 * (`PaymentListRowPresenter`, perfil partner, via `DaysLeft`): `notes.dt_vencimento`; sem ele, na Nota o dia 28 do mês da
 * mensalização e na OV hoje + `days_left`. Dias corridos; "vencendo" nos últimos 15 dias (`Deadline::remaining`). Regra em `DueWindow`.
 */
final class PartnerMeasurementDueWindow extends DueWindow
{
    /** Faixa âmbar do selo da parceira (o padrão de `Deadline::remaining`). */
    public const WARN_UNTIL = 15;

    public function rules(): array
    {
        // A base já é o vencimento: zero dias depois dela, corridos.
        return ['nota' => ['days' => 0, 'business' => false]];
    }

    public function warnUntil(): int
    {
        return self::WARN_UNTIL;
    }

    public function baseSql(): string
    {
        // Mensalização "MM/AAAA" -> dia 28 do mês (mês inválido = dezembro), como `DaysLeft::convertMensalizationToDate`.
        $mes = "REGEXP_SUBSTR(notes.mesalization, '[0-9]+/[0-9]+')";
        // "Hoje" do PHP (e não CURDATE() do banco), para a OV bater com o selo mesmo com fuso ou relógio diferentes.
        $today = \Carbon\Carbon::today()->toDateString();

        return "(CASE
            WHEN notes.dt_vencimento IS NOT NULL AND YEAR(notes.dt_vencimento) >= 2000 THEN DATE(notes.dt_vencimento)
            WHEN notes.type_note = 1 AND $mes IS NOT NULL THEN STR_TO_DATE(CONCAT(
                SUBSTRING_INDEX($mes, '/', -1), '-',
                CASE WHEN CAST(SUBSTRING_INDEX($mes, '/', 1) AS UNSIGNED) BETWEEN 1 AND 12 THEN CAST(SUBSTRING_INDEX($mes, '/', 1) AS UNSIGNED) ELSE 12 END,
                '-28'), '%Y-%c-%d')
            WHEN notes.type_note = 2 AND notes.days_left IS NOT NULL THEN DATE_ADD('$today', INTERVAL notes.days_left DAY)
        END)";
    }
}
