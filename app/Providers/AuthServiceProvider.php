<?php

namespace App\Providers;

use App\Models\{CancellationCategory, CancellationRequest, QualityProcess, User};
use App\Policies\{CancellationCategoryPolicy, CancellationRequestPolicy, QualityProcessPolicy};
use App\Services\Closure\{ClosureArea, ClosureServiceAccess};
use App\Services\Quality\QualityRoles;
use App\Services\WorkSchedules\WorkScheduleRoles;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        CancellationRequest::class  => CancellationRequestPolicy::class,
        CancellationCategory::class => CancellationCategoryPolicy::class,
        QualityProcess::class       => QualityProcessPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $roles = [
            'superadm'     => 'Você precisa ser Super Administrador para acessar',
            'admin'        => 'Você precisa ser Administrador para acessar',
            'management'   => 'Você precisa ser Gerente para acessar',
            'engineer'     => 'Você precisa ser Engenheiro para acessar',
            'operator'     => 'Você precisa ser Operador para acessar',
            'user'         => 'Você precisa ser Usuário para acessar',
            'responsible'  => 'Você precisa ser Usuário Responsável para acessar',
            'btzero'       => 'Você precisa ser Usuario Btzero para acessar',
            'can_dispatch' => 'Você precisa ser Usuário com permissão de despacho para acessar',
            'analyst'      => 'Você precisa ser Analista de Projeto para acessar',
        ];

        foreach ($roles as $role => $message) {
            Gate::define($role, function (User $user) use ($role, $message) {
                return ($user->$role || $user->superadm)
                    ? Response::allow()
                    : Response::deny($message);
            });
        }

        Gate::define('viewLogViewer', function (?User $user) {
            return $user && $user->superadm
                ? Response::allow()
                : Response::deny('Você precisa ser Administrador ou Super Administrador para acessar o Log Viewer');
        });

        Gate::define('projectReviewReports', function (User $user) {
            return ($user->superadm || $user->admin || $user->management || $user->contract)
                ? Response::allow()
                : Response::deny('Você não possui permissão para acessar os relatórios de Análise de Projeto.');
        });

        Gate::define('quality.access', fn (User $user) => app(QualityRoles::class)->canAccess($user));
        Gate::define('quality.menu', fn (User $user) => app(QualityRoles::class)->showsInMenu($user));
        Gate::define('quality.n1', fn (User $user) => app(QualityRoles::class)->isN1($user));
        Gate::define('quality.n2', fn (User $user) => app(QualityRoles::class)->isN2($user));
        Gate::define('quality.pool', fn (User $user) => app(QualityRoles::class)->canDispatch($user));
        Gate::define('quality.manage', fn (User $user) => app(QualityRoles::class)->canManage($user));

        // Programação de obras (docs/programacao/README.md). Com a regra work_schedule.enabled desligada, os dois negam a todos.
        Gate::define('work_schedule.view', fn (User $user) => app(WorkScheduleRoles::class)->canView($user));
        Gate::define('work_schedule.manage', fn (User $user) => app(WorkScheduleRoles::class)->canManage($user));

        // Módulo Jurídico — mapeamento coerente com flags existentes em users:
        // legal_controller, legal_field, legal_manager (+ admin/superadm).
        $isController = fn (User $u) => $u->legal_controller || $u->superadm || $u->admin;
        $isField      = fn (User $u) => $u->legal_field || $u->superadm || $u->admin;
        $isManager    = fn (User $u) => $u->legal_manager || $u->superadm || $u->admin;

        // Controladoria
        Gate::define('legal.demands.triage', $isController);
        Gate::define('legal.demands.assign', $isController);
        Gate::define('legal.demands.review', $isController);
        Gate::define('legal.demands.close_internal', $isController);
        Gate::define('legal.demands.close_external', $isController);
        Gate::define('legal.demands.reopen', $isController);

        // Executante
        Gate::define('legal.demands.answer', $isField);

        // Leitura e arquivos (controller/field)
        Gate::define('legal.demands.view', fn (User $u) => $isController($u) || $isField($u) || $isManager($u));
        Gate::define('legal.demands.manage_files', fn (User $u) => $isController($u) || $isField($u));
        Gate::define('legal.demands.view_controller_files', fn (User $u) => $isController($u) || $isManager($u));
        Gate::define('legal.adverse_parties.manage', $isController);
        Gate::define('legal.adverse_parties.view_sensitive', $isController);

        // Gestão / relatórios
        Gate::define('legal.manager', $isManager);
        Gate::define('legal.reports', $isManager);

        // Módulo Controle Operacional de Encerramento — mesmo padrão do Jurídico,
        // flags: closure_operator, closure_manager (+ admin/superadm).
        $isClosureOperator = fn (User $u) => $u->closure_operator || $u->superadm || $u->admin;
        $isClosureManager  = fn (User $u) => $u->closure_manager || $u->superadm || $u->admin;

        // Além das flags, o vínculo em service_users com o Service Encerramento concede acesso
        // (ver ClosureServiceAccess): dispatch => closure.dispatch/manage/view; service => closure.work/view.
        $linkedDispatch = fn (User $u) => ClosureServiceAccess::has($u, ClosureServiceAccess::DISPATCH);
        $linkedService  = fn (User $u) => ClosureServiceAccess::has($u, ClosureServiceAccess::SERVICE);

        // `closure.manager` (Visão geral / Meta / Passivo) é só da flag de gestor (+ admin/superadm).
        Gate::define('closure.manage', fn (User $u) => $isClosureManager($u) || $linkedDispatch($u));
        Gate::define('closure.dispatch', fn (User $u) => $isClosureManager($u) || $linkedDispatch($u));
        Gate::define('closure.work', fn (User $u) => $isClosureOperator($u) || $isClosureManager($u) || $linkedService($u));
        Gate::define('closure.manager', $isClosureManager);
        Gate::define('closure.view', fn (User $u) => $isClosureOperator($u) || $isClosureManager($u) || $linkedDispatch($u) || $linkedService($u));

        // Encerramento "Em acompanhamento" no despacho de Medição e Fiscalização: ver ClosureServiceAccess::hasInbox(). `.dispatch` = antecipar por RI.
        foreach (ClosureArea::inboxAreas() as $inboxArea) {
            $key = 'closure.inbox.' . strtolower($inboxArea);

            Gate::define($key, fn (User $u) => $isClosureManager($u) || ClosureServiceAccess::hasInbox($u, $inboxArea));
            Gate::define($key . '.dispatch', fn (User $u) => $u->admin || $u->superadm || ClosureServiceAccess::hasInbox($u, $inboxArea));
        }
    }
}
