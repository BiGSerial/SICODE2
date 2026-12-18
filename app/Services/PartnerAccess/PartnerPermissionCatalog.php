<?php

namespace App\Services\PartnerAccess;

use Illuminate\Support\Collection;

class PartnerPermissionCatalog
{
    public const GROUP_VIABILITY          = 'viability';
    public const GROUP_PORTAL             = 'portal';
    public const GROUP_CONCLUSION_REPORTS = 'conclusion_reports';
    public const GROUP_PARTIAL_REPORTS    = 'partial_reports';
    public const GROUP_COMPLAINTS         = 'complaints';
    public const GROUP_D5_NOTES           = 'd5_notes';
    public const GROUP_CLOSURE            = 'closure';
    public const GROUP_WORK_SCHEDULE      = 'work_schedule';
    public const GROUP_ADMIN              = 'admin';

    public static function groups(): array
    {
        return [
            self::GROUP_PORTAL => [
                'label' => 'Portal',
                'items' => [
                    'portal.dashboard'    => 'Principal',
                    'portal.search_notes' => 'Buscar notas',
                ],
            ],
            self::GROUP_VIABILITY => [
                'label' => 'Viabilidade',
                'items' => [
                    'viability.list'       => 'Listar pendentes',
                    'viability.history'    => 'Histórico',
                    'viability.rejected'   => 'Tratativas',
                    'viability.tacit'      => 'Tácitas',
                    'viability.respond'    => 'Responder',
                    'viability.return'     => 'Devolver',
                    'viability.export'     => 'Exportar',
                    'viability.view_files' => 'Visualizar arquivos',
                ],
            ],
            self::GROUP_CONCLUSION_REPORTS => [
                'label' => 'Informes Conclusão',
                'items' => [
                    'conclusion_reports.create'          => 'Informar conclusão',
                    'conclusion_reports.rejected'        => 'Informe conclusão rejeitados',
                    'conclusion_reports.reinform'        => 'Reinformar conclusão',
                    'conclusion_reports.ads_delivery'    => 'Entregar ADS',
                    'conclusion_reports.ads_requests'    => 'Solicitações ADS',
                    'conclusion_reports.list'            => 'Obras concluídas informadas',
                    'conclusion_reports.equipment'       => 'Equipamentos declarados',
                    'conclusion_reports.export'          => 'Exportar',
                    'conclusion_reports.respond'         => 'Responder',
                    'conclusion_reports.payment_letters' => 'Carta de pagamento',
                ],
            ],
            self::GROUP_PARTIAL_REPORTS => [
                'label' => 'Informes Parcial',
                'items' => [
                    'partial_reports.create'          => 'Informar parcialmente',
                    'partial_reports.list'            => 'Obras parciais informadas',
                    'partial_reports.show'            => 'Visualizar',
                    'partial_reports.export'          => 'Exportar',
                    'partial_reports.payment_letters' => 'Carta de pagamento',
                ],
            ],
            self::GROUP_COMPLAINTS => [
                'label' => 'Reclamações',
                'items' => [
                    'complaints.index'   => 'Aguardando resolução',
                    'complaints.show'    => 'Visualizar',
                    'complaints.history' => 'Meu histórico',
                    'complaints.respond' => 'Responder',
                ],
            ],
            self::GROUP_D5_NOTES => [
                'label' => 'Notas D5',
                'items' => [
                    'd5_notes.list'     => 'Aguardando resolução',
                    'd5_notes.returned' => 'Notas rejeitadas',
                    'd5_notes.history'  => 'Meu histórico',
                    'd5_notes.show'     => 'Visualizar',
                    'd5_notes.finish'   => 'Finalizar',
                    'd5_notes.export'   => 'Exportar',
                ],
            ],
            self::GROUP_CLOSURE => [
                'label' => 'Encerramento',
                'items' => [
                    'closure.issues.list'       => 'Listar pendências',
                    'closure.issues.respond'    => 'Responder pendências',
                    'closure.issues.history'    => 'Histórico de pendências',
                    'closure.issues.view_files' => 'Visualizar arquivos',
                    'closure.signals.manage'    => 'Liberar depósito bloqueado',
                ],
            ],
            // Programação de obras (docs/programacao/README.md): a parceira vê só as obras que o programador enviou e propõe as datas.
            self::GROUP_WORK_SCHEDULE => [
                'label' => 'Programação',
                'items' => [
                    'work_schedule.list'    => 'Obras para programar',
                    'work_schedule.propose' => 'Propor datas',
                    'work_schedule.report'  => 'Informar a execução',
                ],
            ],
            self::GROUP_ADMIN => [
                'label' => 'Administração',
                'items' => [
                    'admin_panel.access'           => 'Acessar administração',
                    'admin_users.view'             => 'Visualizar usuários',
                    'admin_users.create'           => 'Criar usuários',
                    'admin_users.update'           => 'Editar usuários',
                    'admin_users.disable'          => 'Desativar usuários',
                    'admin_users.assign_branches'  => 'Vincular filiais',
                    'admin_users.bulk_import'      => 'Importar usuários',
                    'admin_users.template_export'  => 'Exportar modelo',
                    'admin_user_exceptions.manage' => 'Gerenciar exceções',
                    'admin_audit.view'             => 'Visualizar auditoria',
                ],
            ],
        ];
    }

    public static function groupFor(string $permissionKey): ?string
    {
        if (array_key_exists($permissionKey, self::groups())) {
            return $permissionKey;
        }

        foreach (self::groups() as $groupKey => $group) {
            if (array_key_exists($permissionKey, $group['items'])) {
                return $groupKey;
            }
        }

        return null;
    }

    public static function itemKeysForGroup(string $groupKey): Collection
    {
        return collect(self::groups()[$groupKey]['items'] ?? [])->keys();
    }

    public static function allPermissionKeys(): Collection
    {
        return collect(self::groups())
            ->flatMap(fn (array $group, string $groupKey) => collect([$groupKey])->merge(array_keys($group['items'])))
            ->values();
    }

    /**
     * Ligadas mesmo na empresa que já tem permissões gravadas. A Programação nasce ligada: o interruptor dela é a regra
     * `work_schedule.enabled`, e sem a permissão a parceira não veria as obras que o programador enviou.
     */
    public static function defaultsToEnabled(string $permissionKey): bool
    {
        return in_array($permissionKey, [
            self::GROUP_PORTAL,
            'portal.search_notes',
            self::GROUP_WORK_SCHEDULE,
            'work_schedule.list',
            'work_schedule.propose',
            'work_schedule.report',
        ], true);
    }

    public static function filterGroupsByKeys(Collection $allowedKeys): array
    {
        return collect(self::groups())
            ->map(function (array $group, string $groupKey) use ($allowedKeys) {
                $items = collect($group['items'])
                    ->filter(fn (string $label, string $permissionKey) => $allowedKeys->contains($permissionKey))
                    ->all();

                if (!$allowedKeys->contains($groupKey) && $items === []) {
                    return null;
                }

                return [
                    'label' => $group['label'],
                    'items' => $items,
                ];
            })
            ->filter()
            ->all();
    }

    public static function routePermissionMap(): array
    {
        return [
            'partner.main.viability'            => 'portal.access',
            'partner.search.notes'              => 'portal.search_notes',
            'partner.search.notes.legacy'       => 'portal.search_notes',
            'partner.todo.viability'            => 'viability.list',
            'partner.hist.viability'            => 'viability.history',
            'partner.rejected.viability'        => 'viability.rejected',
            'partner.tacit.viability'           => 'viability.tacit',
            'partner.report.workreport'         => 'conclusion_reports.create',
            'partner.report.workedlist'         => 'conclusion_reports.list',
            'partner.report.rejectedWorked'     => 'conclusion_reports.rejected',
            'partner.report.reinformWorkreport' => 'conclusion_reports.reinform',
            'partner.report.sendAdsForm'        => 'conclusion_reports.ads_delivery',
            'partner.ads.requests'              => 'conclusion_reports.ads_requests',
            'partner.closure.issues'            => 'closure.issues.list',
            'partner.declared.equipment'        => 'conclusion_reports.equipment',
            'partner.report.partial'            => 'partial_reports.create',
            'partner.report.partiallist'        => 'partial_reports.list',
            'partner.payment_letters.final'     => 'conclusion_reports.payment_letters',
            'partner.payment_letters.partial'   => 'partial_reports.payment_letters',
            'partner.note_d5.list'              => 'd5_notes.list',
            'partner.note_d5.returned'          => 'd5_notes.returned',
            'partner.note_d5.historic'          => 'd5_notes.history',
            'partner.work_schedule.index'       => 'work_schedule.list',
            'partner.work_schedule.work'        => 'work_schedule.list',
            'protests.partner.main'             => 'complaints.index',
            'protests.partner.view'             => 'complaints.show',
            'protests.partner.view_only'        => 'complaints.show',
            'protests.partner.history'          => 'complaints.history',
        ];
    }
}
