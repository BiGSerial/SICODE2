<?php

namespace App\Support\Menu;

use App\Support\Menu\Concerns\NavBuilders;

/** Menu lateral da PROGRAMAÇÃO, no padrão de docs/PADRAO_MENU_LATERAL.md. A configuração só aparece para a Gestão. */
final class WorkScheduleNav extends SidebarNav
{
    use NavBuilders;

    public const DEFAULT_MODULE = 'programacao';

    public static function modules(array $context = []): array
    {
        return self::module('programacao', 'Programação', 'ri-calendar-event-line', 'Da contratação ao informe', [
            self::group('pendencias', 'Pendências', 'ri-inbox-line', [
                self::item('sem-programacao', 'Sem programação', 'work_schedule.pending', 'ri-calendar-todo-line', ['work_schedule.index', 'work_schedule.work', 'work_schedule.find']),
                self::item('enviadas', 'Enviadas à parceira', 'work_schedule.sent', 'ri-send-plane-line'),
            ]),
            self::group('configuracao', 'Configuração', 'ri-settings-3-line', [
                self::item('responsaveis', 'Responsáveis por regional', 'work_schedule.members', 'ri-team-line'),
            ], ['can' => 'work_schedule.manage']),
        ]);
    }
}
