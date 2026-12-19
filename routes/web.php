<?php

use App\Http\Controllers\{AdminController, AdsController, BtzeroController, CancellationController, ConstructionController, CustomAuthController, DispatchController, EngineerController, FilesController, ImpersonationController, MonitorController, PartnerController, PdfController, ProjectReviewController, ProtestController, ReportsController, ResponsibleController, ServicesController, SystemController, TesteController};
use App\Http\Controllers\Config\{ConfigController, WallController};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Artisan, Auth, Route};

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {

    if (Auth::check()) {

        if (Auth()->User()->onlyparner) {
            return redirect()->route('partner.main.viability');
        } else {
            return redirect('home');
        }
    }

    return view('auth.login');
})->middleware(\App\Http\Middleware\NoStoreCache::class);

Auth::routes();

// Token CSRF novo para o formulário de login que ficou aberto além da sessão (public/assets/js/login-csrf.js): evita "Página expirada".
Route::get('/csrf-token', fn () => response()->json(['token' => csrf_token()]))
    ->middleware(\App\Http\Middleware\NoStoreCache::class)
    ->name('csrf_token');

Route::get('/exports/{user}/{file}', \App\Http\Controllers\ExportDownloadController::class)
    ->where('user', '[A-Za-z0-9-]+')
    ->where('file', '[A-Za-z0-9_.-]+')
    ->middleware(['auth', 'signed'])
    ->name('exports.download');

// Route::prefix('/login')->controller(CustomAuthController::class)->name('login.')->group(function () {
//     Route::post('/', 'login')->name('login');
//     Route::get('/logout', 'logout')->name('logout');
//     Route::get('/change_pass', 'showChangePass')->name('show.change');

// });

Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->middleware('auth')->name('home');

// Retorno Interno (módulo único, docs/ri/PLANO_RI.md §3.9).
// Tutoriais de novidades: o que o usuário já viu (docs/TOURS.md).
Route::post('/tutoriais/{tour}', [App\Http\Controllers\TourController::class, 'store'])->middleware(['auth', 'throttle:30,1'])->name('tours.store');

// Aviso de manutenção programada: docs/admin/MANUTENCAO_PROGRAMADA.md.
Route::get('/avisos/manutencao', [App\Http\Controllers\MaintenanceBannerController::class, 'show'])->middleware(['auth', 'throttle:30,1'])->name('maintenance_banner');
Route::post('/avisos/manutencao/visto', [App\Http\Controllers\MaintenanceBannerController::class, 'seen'])->middleware(['auth', 'throttle:30,1'])->name('maintenance_banner.seen');

// Aviso diário de pendências: docs/AVISO_DE_PENDENCIAS.md.
Route::prefix('/avisos/pendencias')->middleware(['auth', 'throttle:60,1'])->name('pending_alert.')->controller(App\Http\Controllers\PendingAlertController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/', 'store')->name('store');
});

// Busca de telas (Ctrl+K): docs/BUSCA_DE_TELAS.md.
Route::prefix('/busca-de-telas')->middleware(['auth', 'throttle:60,1'])->name('screens.')->controller(App\Http\Controllers\ScreenSearchController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'log')->name('log');
});

Route::prefix('/retorno-interno')->middleware('auth')->name('internal_returns.')->controller(App\Http\Controllers\InternalReturnsController::class)->group(function () {
    Route::get('/', 'mine')->name('mine');
    Route::get('/painel', 'panel')->name('panel');
    Route::get('/pool', 'pool')->name('pool');
    Route::get('/pool/despacho', 'poolDispatch')->name('pool_dispatch');
    Route::get('/{reclaim}', 'show')->whereNumber('reclaim')->name('show');
});
Route::get('/profile/{id}', [App\Http\Controllers\HomeController::class, 'profile'])->middleware('auth')->name('profile');

Route::get('/company', [App\Http\Controllers\HomeController::class, 'company'])->middleware('auth')->name('company');

// Deve ficar fora de auth para não ser bloqueada pelo redirecionamento onlyparner.
Route::get('stop-impersonating', [ImpersonationController::class, 'stopImpersonating'])->name('stopImpersonating');

Route::prefix('/admin')->controller(AdminController::class)->name('admin.')->middleware(['auth', 'can:admin'])->group(function () {

    Route::prefix('/user')->name('user.')->group(function () {
        Route::get('/list', 'user_list')->name('list');
        Route::get('/hierarchy', 'user_hierarchy')->name('hierarchy');
        Route::get('/hierarchy/nodes', 'user_hierarchy_nodes')->name('hierarchy.nodes');
    });

    Route::prefix('/company')->name('company.')->group(function () {
        Route::get('/list', 'company_list')->name('list');
        Route::get('/contracts', 'company_contracts_list')->name('contracts_list');
    });

    Route::prefix('/category')->name('category.')->group(function () {
        Route::get('/', 'category_main')->name('main');
    });

    Route::prefix('/cancellation_categories')->name('cancellation_categories.')->group(function () {
        Route::get('/', 'cancellation_categories')->name('main');
    });

    Route::prefix('/protests')->name('protests.')->group(function () {
        Route::get('/measure-codes', 'protest_measure_codes')->name('measure_codes');
    });

    Route::prefix('/audits')->name('audits.')->group(function () {
        Route::get('/notes', 'audit_notes')->name('notes');
    });

    Route::prefix('/control')->name('control.')->middleware('can:superadm')->group(function () {
        Route::get('/d5', 'control_d5')->name('d5');
        Route::get('/viability', 'control_viability')->name('viability');
        Route::get('/notes', 'control_notes')->name('notes');
        Route::get('/workreports', 'control_workreports')->name('workreports');
        Route::get('/partials', 'control_partials')->name('partials');
        Route::get('/ads_requests', 'control_ads_requests')->name('ads_requests');
    });

    Route::post('/change_pass', 'change_password')->name('change_pass');
});

Route::prefix('/config')->controller(ConfigController::class)->name('config.')->middleware('auth')->middleware('can:admin')->group(function () {
    Route::get('/', 'main')->name('main');
    Route::prefix('/system')->name('system.')->group(function () {
        Route::get('/status', 'systemStatus')->name('status');
        Route::get('/history', 'systemHistory')->name('history');
        Route::get('/schedule', 'systemSchedule')->middleware('can:superadm')->name('schedule');
        Route::get('/sqlsrv-health', 'sqlsrvHealth')->middleware('can:superadm')->name('sqlsrv_health');
        Route::get('/technologies', 'technologies')->middleware('can:superadm')->name('technologies');
        Route::get('/maintenance', 'systemMaintenance')->middleware('can:superadm')->name('maintenance');
        Route::get('/api-tokens', 'applicationApiTokens')->name('api_tokens');
    });
    Route::get('/services', 'services')->name('services');
    Route::get('/ads-request-recipients', 'adsRequestRecipients')->name('ads_request_recipients');
    Route::get('/acceptance-terms', 'acceptanceTerms')->middleware('can:superadm')->name('acceptance_terms');
    Route::get('/analysis-closure-rules', 'analysisClosureRules')->middleware('can:superadm')->name('analysis_closure_rules');
    Route::get('/post-work-process-rules', 'postWorkProcessRules')->name('post_work_process_rules');
    Route::get('/self-assign-rules', 'selfAssignRules')->name('self_assign_rules');
    Route::get('/internal-return-rules', 'internalReturnRules')->name('internal_return_rules');
    Route::get('/holiday-calendar', 'holidayCalendar')->name('holiday_calendar');
    Route::get('/partner-dashboard-legal-notes', 'partnerDashboardLegalNotes')->middleware('can:superadm')->name('partner_dashboard_legal_notes');
    Route::prefix('/system')->name('system.')->group(function () {
        Route::get('/jobs_view', 'jobs_view')->name('jobs_view');
        Route::post('/jobs_view/restart', function (Request $request) {
            Artisan::call('queue:restart');

            return response()->json(['ok' => true, 'message' => 'queue:restart enviado']);
        })->middleware('can:superadm', 'throttle:2,1')->name('restart_jobs');
    });
});

Route::prefix('/config/wall')->controller(WallController::class)->name('config.wall.')->middleware('auth')->middleware('can:superadm')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/settings', 'updateSettings')->name('settings');
    Route::post('/walls', 'storeWall')->name('wall.store');
    Route::put('/walls/{wall}', 'updateWall')->name('wall.update');
    Route::delete('/walls/{wall}', 'destroyWall')->name('wall.delete');

    Route::post('/screens', 'storeScreen')->name('screen.store');
    Route::put('/screens/{screen}', 'updateScreen')->name('screen.update');
    Route::delete('/screens/{screen}', 'destroyScreen')->name('screen.delete');

    Route::post('/screens/{screen}/items', 'storeItem')->name('item.store');
    Route::put('/items/{item}', 'updateItem')->name('item.update');
    Route::delete('/items/{item}', 'destroyItem')->name('item.delete');
});

Route::prefix('/services/{service}')->controller(ServicesController::class)->name('services.')->middleware('auth')->middleware('check.service.dispatch:services')->group(function () {
    Route::get('/', 'main')->name('main');
    Route::get('/production/{prod}', 'production')->name('production');
    Route::get('/to_accompany', 'accompany')->name('accompany');
    // A caixa do Encerramento saiu do Serviço: o pedido chega como RI (links antigos e avisos já enviados caem em Meus RIs).
    Route::get('/closure_inbox', fn (string $service) => redirect()->route(app(\App\Services\InternalReturn\Support\InternalReturnSettings::class)->receives($service) ? 'services.internal_returns' : 'services.main', ['service' => $service]))->name('closure_inbox');
    Route::get('/closure_transfers', 'closureTransfers')->name('transfers');
    Route::get('/my_historic', 'historic')->name('historic');
    Route::get('/waiting_d5_create', 'waiting_d5_create')->name('waiting_d5_create');
    Route::get('/waiting_list', 'waiting_list')->name('waiting');
    Route::get('/hiringSurvey', 'hiringsurvey')->name('hiringsurvey');
    Route::get('/waiting_return', 'waiting_return')->name('waiting_return');
    Route::get('/protocolNote/{note}', 'protocolNote')->name('protocolNote');
    Route::get('/ads_requests', 'adsRequests')->name('ads.requests');
    // Retorno interno dentro da atividade (menu do Serviço → Retorno interno): os RIs com o usuário e os que ele pediu.
    Route::get('/retorno_interno', 'internalReturns')->name('internal_returns');
    Route::get('/retorno_interno/solicitados', 'internalReturnsRequested')->name('internal_returns.requested');
    Route::get('/retorno_interno/painel', 'internalReturnsPanel')->name('internal_returns.panel');

    Route::prefix('/protests')->name('protests.')->group(function () {
        Route::get('/list', 'protests_list')->name('list');
        Route::get('/closed', 'protests_closed')->name('closed');
        Route::get('/view/{protest}', 'protests_view')->name('view');
    });

    Route::prefix('/cancellations')->name('cancellations.')->group(function () {
        Route::get('/queue', 'cancellation_exec_queue')->name('queue');
        Route::get('/ongoing', 'cancellation_exec_ongoing')->name('ongoing');
        Route::get('/ongoing/{request}', 'cancellation_exec_show')->whereNumber('request')->name('ongoing.show');
        Route::get('/ongoing-bulk', 'cancellation_exec_bulk')->name('ongoing.bulk');
        Route::get('/history', 'cancellation_exec_history')->name('history');
    });

    Route::prefix('/uncancellations')->name('uncancellations.')->group(function () {
        Route::get('/create', 'uncancellation_create')->name('create');
        Route::get('/queue', 'uncancellation_exec_queue')->name('queue');
        Route::get('/ongoing', 'uncancellation_exec_ongoing')->name('ongoing');
        Route::get('/ongoing/{request}', 'uncancellation_exec_show')->whereNumber('request')->name('ongoing.show');
        Route::get('/history', 'uncancellation_exec_history')->name('history');
    });

    Route::prefix('/externo')->name('oexterno.')->group(function () {
        Route::get('/obras_liberadas', 'oexterno_released_works')->name('released_works');
        Route::get('/undefined', 'oexterno_undefined')->name('undefined');
        Route::get('/waiting_payment', 'oexterno_waiting_payment')->name('waiting_payment');
        Route::get('/waiting_orgao', 'oexterno_waiting_orgao')->name('waiting_orgao');
        Route::get('/waiting_taxa', 'oexterno_waiting_taxa')->name('waiting_taxa');
        Route::get('/dashboard', 'oexterno_dashboard')->name('dashboard')->middleware('can:management');
    });

});

Route::prefix('/construction/{service}')->controller(ConstructionController::class)->name('construction.')->middleware('auth')->middleware('check.service.dispatch:services')->group(function () {
    Route::get('/', 'main')->name('main');
    Route::get('/production/{prod}')->name('production');
    Route::get('/to_accompany', 'accompany')->name('accompany');
    Route::get('/my_historic', 'historic')->name('historic');
    Route::get('/viab_returned', 'returned')->name('returned');
    Route::get('/waiting_list', 'waiting')->name('waiting');
    Route::get('/lookatnotes', 'lookatnotes')->name('lookatnotes');

    Route::prefix('/responser')->name('responser.')->group(function () {
        Route::get('/', 'responser_main')->name('main');
    });
});

Route::prefix('/dispatch/{service}')->controller(DispatchController::class)->name('dispatch.')->middleware('auth')->middleware('check.service.dispatch:services')->group(function () {
    Route::get('/main', 'survey_main')->name('main');
    Route::get('/partner', 'partner')->name('partner');
    Route::get('/partner/stack', 'partner_stack')->name('partner.stack');
    Route::get('/stack', 'survey_stack')->name('stack');
    Route::get('/stack2', 'survey_stack2')->name('stack2');
    Route::get('/transfer', 'survey_transfer')->name('transprod');
    Route::get('/intern_returns', 'returnD5')->name('d5');
    Route::get('/intern_returns/pedidos', 'returnD5Asked')->name('d5.asked'); // controle dos RIs que a atividade pediu
    Route::get('/map_info', 'survey_map')->name('mapinfo');
    Route::get('/closure_inbox', 'closureInbox')->name('closure_inbox');
    Route::get('/dashboard', 'dashboard')->name('dashboard');
    Route::get('/deposit_calendar', 'depositCalendar')->name('deposits');
    Route::get('/historic', 'historic')->name('historic');
    Route::get('/waitingFiveNote', 'waitingFiveNote')->name('waitingFiveNote');
    Route::get('/ads_requests', 'adsRequests')->name('ads.requests');
    Route::get('/cancellations/queue', 'cancellationQueue')->name('cancellation.queue');
    Route::get('/cancellations/categories', 'cancellationCategories')->name('cancellation.categories');
    Route::get('/cancellations/history', 'cancellationHistory')->name('cancellation.history');
    Route::get('/cancellations/{request}', 'cancellationShow')->whereNumber('request')->name('cancellation.show');
});

Route::prefix('/monitor')->controller(MonitorController::class)->name('monitor.')->middleware('auth')->middleware('can:management')->group(function () {
    Route::get('/service', 'services')->name('services');
    Route::get('/inconsistency', 'inconsistency')->name('inconsistency');
    Route::get('/analises', 'analises')->name('analises');
    Route::get('/logupdates', 'logger')->name('logsupdate');
});

Route::prefix('/reports')->controller(ReportsController::class)->name('reports.')->middleware('auth')->group(function () {
    Route::get('/wall/production', 'productionWall')->middleware('can:superadm')->name('wall.production');
    Route::get('/wall/{wall}/production-v2', 'productionWallV2')
        ->middleware('can:superadm')
        ->whereNumber('wall')
        ->name('wall.production_v2');
    Route::get('/wall/{wall}/production-v2/{screen}', 'productionWallV2Screen')
        ->middleware('can:superadm')
        ->whereNumber('wall')
        ->whereNumber('screen')
        ->name('wall.production_v2.screen');
    Route::get('/wall/{wall}/production-v2-vue', 'productionWallV2Vue')
        ->middleware('can:superadm')
        ->whereNumber('wall')
        ->name('wall.production_v2_vue');
    Route::get('/wall/{wall}/production-v2-vue/{screen}', 'productionWallV2VueScreen')
        ->middleware('can:superadm')
        ->whereNumber('wall')
        ->whereNumber('screen')
        ->name('wall.production_v2_vue.screen');
    Route::get('/general-sicode', 'generalSicode')->middleware('can:management')->name('general_sicode');
    Route::get('/ov-status', 'ovStatus')->middleware('can:management')->name('ov_status');
    Route::get('/productions', 'productions')->middleware('can:management')->name('productions');
    Route::get('/team-panel', 'teamPanel')->middleware('can:management')->name('team_panel');
    Route::get('/viabilies', 'viabilities')->middleware('can:management')->name('viabilities');
    Route::get('/return-intern', 'returnIntern')->middleware('can:management')->name('return_intern');
    Route::get('/return_intern/dashboard', 'return_intern_dashboard')->middleware('can:management')->name('return_intern_dashboard');
    Route::get('/return_intern/list', 'return_intern_list')->middleware('can:management')->name('return_intern_list');
    Route::get('/workreports', 'workreports')->name('workreport');
    Route::get('/informe_ads_tacita', 'informeAdsTacita')->name('informe_ads_tacita');
    Route::get('/ads_solicitadas', 'adsSolicitadas')->name('ads_solicitadas');
    Route::get('/rejeceted_workreports', 'rejectedWorkReports')->name('rejecetedWorkreport');
    Route::get('/search', 'search')->name('search');
    Route::get('/advancedsearch', 'advancedsearch')->name('advancedsearch');
    Route::get('/consulta_d5', 'consulta_d5')->name('consulta_d5');
    Route::get('/lookatnotes', 'lookatnotes')->name('lookatnotes');
    Route::get('/equipments', 'equipments')->name('equipments');
    Route::get('/historic_reject_reports', 'historicRejectReports')->name('historicRejectReports');
    Route::get('/return_work_reports', 'returnWorkReports')->middleware('can:management')->name('return_work_reports');
    Route::get('/cancellations/dashboard', 'cancellationDashboard')->middleware('can:management')->name('cancellations_dashboard');
    Route::get('/cancellations/list', 'cancellationList')->middleware('can:management')->name('cancellations_list');
    Route::get('/complaints/mede', 'complaintsMedeReport')->middleware('can:management')->name('complaints_mede');
    Route::get('/five-notes', 'fiveNotesReport')->middleware('can:management')->name('five_notes');
    Route::get('/post-work-process', 'postWorkProcessReport')->middleware('can:management')->name('post_work_process');
    Route::get('/project-deadlines', 'projectDeadlines')->middleware('can:management')->name('project_deadlines');
    Route::get('/project_review/dashboard', 'projectReviewDashboard')->middleware('can:projectReviewReports')->name('project_review_dashboard');
    Route::get('/project_review/history', 'projectReviewHistory')->middleware('can:projectReviewReports')->name('project_review_history');
});

Route::prefix('/wall/v1')->controller(ReportsController::class)->name('wall.v1.')->middleware('auth')->middleware('can:superadm')->group(function () {
    Route::get('/{wall}', 'productionWallV2')
        ->whereNumber('wall')
        ->name('show');
    Route::get('/{wall}/{screen}', 'productionWallV2Screen')
        ->whereNumber('wall')
        ->whereNumber('screen')
        ->name('screen');
});

Route::prefix('/ads')->controller(AdsController::class)->name('ads.')->middleware('auth')->group(function () {
    Route::get('/dashboard', 'dashboard')->name('dashboard');
});

Route::prefix('/forms')->name('forms.')->middleware('auth')->group(function () {
    Route::get('/viability/{id?}', App\Http\Livewire\Partner\Forms\Viability::class)
        ->middleware('partner.permission:viability.respond')
        ->name('viability');
});

Route::prefix('/testes')->controller(TesteController::class)->name('tests.')->group(function () {
    Route::get('/testes', 'productions')->middleware('can:superadm')->name('productions');
    Route::get('/page', 'page')->name('page');
    Route::get('/pdf', 'pdf')->name('pdf');
    Route::get('/design', function () {
        return View('desingtestview');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('impersonate/{userId}', [ImpersonationController::class, 'impersonate'])->name('impersonate');
});

Route::prefix('/cancelamentos')->controller(CancellationController::class)->middleware('auth')->name('cancellations.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/descancelamento', 'uncancellation')->name('uncancellation');
    Route::get('/historico', 'history')->name('history');
    Route::get('/{request}', 'show')->whereNumber('request')->name('show');
});

Route::prefix('/responsible')->controller(ResponsibleController::class)->middleware(['can:responsible'])->name('responsible.')->group(function () {
    Route::get('/', 'main')->name('main');

    Route::get('/validacao', 'approve_list')->name('validation');
    Route::get('/viabilidade', 'viability_waiting')->name('viability');
    Route::get('/informes', 'inform_obra')->name('informes');
    Route::get('/informes_parciais', 'partial_hist')->name('parciais');
    Route::get('/notas_d5', 'waiting_dfive')->name('d5');

    Route::get('/viab_list', 'viab_list')->name('viab_list');
    Route::get('/viability_waiting', 'viability_waiting')->name('viability_waiting');
    Route::get('/reject_viab', 'viab_reject')->name('rejecte_viab');
    Route::get('/justified_viab', 'justified_viab')->name('justified_viab');
    Route::get('/viab_historico', 'viab_hist')->name('viab_hist');
    Route::get('/informe_obra', 'inform_obra')->name('inform_obra');
    Route::get('/worked_list', 'inform_list')->name('inform_list');
    Route::get('/intern_return', 'intern_return')->name('intern_return');
    Route::get('/approval_list', 'approve_list')->name('approve_list');
    Route::get('/approval_control', 'approve_control')->name('approve_control');
    Route::get('/approval_history', 'approve_hist')->name('approve_hist');
    Route::get('/partial_historic', 'partial_hist')->name('partial_hist');
    Route::get('/waitingDfive', 'waiting_dfive')->name('dfive.waiting');
    Route::get('/ads_requests', 'adsRequests')->name('ads.requests');
});

Route::prefix('/engineers')->controller(EngineerController::class)->middleware(['can:engineer'])->name('engineers.')->group(function () {
    Route::get('/', 'main')->name('main');
    Route::get('/validacao', 'analises_toAnalise')->name('validation');
    Route::get('/viabilidade', 'viability_waiting')->name('viability');
    Route::get('/informes', 'inform_obra')->name('informes');
    Route::get('/informes_parciais', 'waiting_parc')->name('parciais');
    Route::get('/notas_d5', 'waiting_dfive')->name('d5');

    Route::get('/viab_list', 'viab_list')->name('viab_list');
    Route::get('/viability_waiting', 'viability_waiting')->name('viability_waiting');
    Route::get('/reject_viab', 'viab_reject')->name('rejecte_viab');
    Route::get('/justified_viab', 'justified_viab')->name('justified_viab');
    Route::get('/viab_historico', 'viab_hist')->name('viab_hist');
    Route::get('/informe_obra', 'inform_obra')->name('inform_obra');
    Route::get('/worked_list', 'inform_list')->name('inform_list');
    Route::get('/intern_return', 'intern_return')->name('intern_return');
    Route::get('/viability_reports', 'viability_reports')->name('viabilityreports');
    Route::get('/waiting_inform_parc', 'waiting_parc')->name('info.parcial');
    Route::get('/hist_inform_parc', 'hist_parc')->name('hist.parcial');
    Route::get('/informes_sem_saldo_pep', 'pep_alerts')->name('pep_alerts');
    Route::get('/cartas-de-pagamento', 'paymentLetters')->name('payment_letters');
    Route::get('/cartas-de-pagamento/{letter}/visualizar', 'paymentLetterPreview')->whereNumber('letter')->name('payment_letters.preview');
    Route::get('/waitingDfive', 'waiting_dfive')->name('dfive.waiting');
    Route::get('/ads_requests', 'adsRequests')->name('ads.requests');
    Route::get('/ads_situation', 'adsSituation')->name('ads.situation');
    // Calendário de feriados mudou para Administração → Configurações → Integrações; o endereço antigo leva para lá.
    Route::get('/ads_calendar', fn () => redirect()->route('config.holiday_calendar'));
    Route::get('/cancelamentos/aprovacoes', 'cancellationApprovals')->name('cancellations.index');
    Route::get('/cancelamentos/aprovacoes/historico', 'cancellationApprovalsHistory')->name('cancellations.history');
    Route::get('/cancelamentos/aprovacoes/{request}', 'cancellationApprovalShow')->whereNumber('request')->name('cancellations.show');
    Route::get('/cancelamentos/em-processo', 'cancellationRegional')->name('cancellations.regional');

    Route::prefix('/analises')->name('analises.')->group(function () {
        Route::get('/dashboard', 'analises_dashboard')->name('dashboard');
        Route::get('/toAnalise', 'analises_toAnalise')->name('toAnalise');
        Route::get('/inAnalise', 'analises_inAnalise')->name('inAnalise');
        Route::get('/analised', 'analises_analised')->name('analised');
    });

    Route::prefix('/dashboards')->name('dashboard.')->group(function () {
        Route::get('/final_inform_dashboard', 'conclusion_dash')->name('conclusion_inform');

    });

});

Route::prefix('/project-review')->controller(ProjectReviewController::class)->middleware('auth')->middleware(['can:analyst'])->name('project_review.')->group(function () {
    Route::get('/list', 'list')->name('list');
    Route::get('/dashboard', 'dashboard')->name('dashboard');
    Route::get('/history', 'history')->name('history');
    Route::get('/categories', 'categories')->name('categories');
});

Route::prefix('/quality')->controller(\App\Http\Controllers\QualityController::class)->middleware('auth')->name('quality.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/view-as', 'viewAs')->name('view-as');
    Route::post('/busca-em-massa', 'bulkSearch')->middleware('can:quality.access')->name('bulk-search');
    Route::get('/n1/meus-usuarios', 'n1Users')->middleware('can:quality.access')->name('n1.users');
    Route::get('/n1/{tab?}', 'n1')->middleware('can:quality.access')->where('tab', 'despachar|com-usuarios|analisar|devolvidos|no-n2')->name('n1');
    Route::post('/n1/despachar', 'n1Dispatch')->middleware('can:quality.access')->name('n1.dispatch');
    Route::post('/n1/reatribuir', 'n1Reassign')->middleware('can:quality.access')->name('n1.reassign');
    Route::post('/n1/exportar-despacho', 'exportN1Dispatch')->middleware('can:quality.access')->name('n1.export-dispatch');
    Route::get('/n2/{tab?}', 'n2')->middleware('can:quality.access')->where('tab', 'decidir|encerrar|com-n1|empresas')->name('n2');
    Route::get('/dashboard', 'dashboard')->middleware('can:quality.access')->name('dashboard');
    Route::get('/relatorio', 'report')->middleware('can:quality.manage')->name('report');
    Route::get('/pool', 'pool')->middleware('can:quality.pool')->name('pool');
    Route::post('/dispatch', 'dispatch')->middleware('can:quality.pool')->name('dispatch');
    Route::get('/queue', 'queue')->middleware('can:quality.access')->name('queue');
    Route::get('/history', 'history')->middleware('can:quality.access')->name('history');
    Route::get('/processes/{qualityProcess}', 'show')->name('process');
    Route::get('/processes/{qualityProcess}/checklist', 'checklist')->name('process.checklist');
    Route::put('/processes/{qualityProcess}/checklist/{run}', 'saveChecklist')->name('process.checklist.save');
    Route::match(['post', 'put'], '/processes/{qualityProcess}/checklist/{run}/devolver', 'returnFromChecklist')->name('process.checklist.return');
    Route::post('/processes/{qualityProcess}/checklist/entries/{entry}/resolver', 'resolveChecklist')->name('process.checklist.resolve');
    Route::post('/processes/{qualityProcess}/checklist/entries/{entry}/validar', 'validateChecklist')->name('process.checklist.validate');
    Route::get('/processes/{qualityProcess}/arquivos.zip', [\App\Http\Controllers\QualityFilesController::class, 'zip'])->name('process.files.zip');
    Route::get('/processes/{qualityProcess}/arquivos/{file}', [\App\Http\Controllers\QualityFilesController::class, 'download'])->name('process.file');
    Route::get('/processes/{qualityProcess}/arquivos/{file}/visualizar', [\App\Http\Controllers\QualityFilesController::class, 'preview'])->name('process.file.preview');
    Route::post('/processes/{qualityProcess}/assign', 'assign')->name('process.assign');
    Route::post('/processes/{qualityProcess}/approve', 'approve')->name('process.approve');
    Route::post('/processes/{qualityProcess}/reject', 'reject')->name('process.reject');
    Route::post('/processes/{qualityProcess}/contest', 'contest')->name('process.contest');
    Route::post('/processes/{qualityProcess}/comment', 'comment')->name('process.comment');
    Route::post('/processes/{qualityProcess}/retry-closing', 'retryClosing')->name('process.retry-closing');
    Route::get('/categories', 'categories')->middleware('can:quality.manage')->name('categories');
    Route::get('/checklists', 'checklists')->middleware('can:quality.manage')->name('checklists');
    Route::get('/settings', 'settings')->middleware('can:quality.manage')->name('settings');
    Route::get('/team', 'team')->middleware('can:quality.manage')->name('team');
});

// Programação de obras (docs/programacao/README.md)
Route::prefix('/programacao')->controller(\App\Http\Controllers\WorkScheduleController::class)->middleware(['auth', 'can:work_schedule.view'])->name('work_schedule.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/sem-programacao', 'pending')->name('pending');
    Route::get('/enviadas', 'sent')->name('sent');
    Route::get('/obra', 'find')->name('find');
    Route::get('/obra/{note}', 'work')->whereNumber('note')->name('work');
    Route::get('/responsaveis', 'members')->middleware('can:work_schedule.manage')->name('members');
});

// Programação no portal da parceira: só as obras enviadas a ela (o nome `partner.*` libera a rota para o usuário só parceira)
Route::get('/partner/programacao', [\App\Http\Controllers\WorkScheduleController::class, 'partner'])
    ->middleware(['auth', 'partner.permission:work_schedule.list'])
    ->name('partner.work_schedule.index');
Route::get('/partner/programacao/obra/{note}', [\App\Http\Controllers\WorkScheduleController::class, 'partnerWork'])
    ->middleware(['auth', 'partner.permission:work_schedule.list'])
    ->name('partner.work_schedule.work');

// Partners Route's
Route::prefix('/partner/admin')
    ->controller(\App\Http\Controllers\PartnerAdminController::class)
    ->name('partner.admin.')
    ->middleware(['auth', 'partner.permission:admin_panel.access'])
    ->group(function () {
        Route::get('/users', 'users')->middleware('partner.permission:admin_users.view')->name('users');
        Route::get('/users/create', 'createUser')->middleware('partner.permission:admin_users.create')->name('users.create');
        Route::post('/users', 'storeUser')->middleware('partner.permission:admin_users.create')->name('users.store');
        Route::post('/users/bulk-update', 'bulkUpdateUsers')->middleware('partner.permission:admin_users.update')->name('users.bulk_update');
        Route::get('/users/import-template', 'importTemplate')->middleware('partner.permission:admin_users.template_export')->name('users.import_template');
        Route::post('/users/import-preview', 'previewImport')->middleware('partner.permission:admin_users.bulk_import')->name('users.import.preview');
        Route::post('/users/import-confirm', 'confirmImport')->middleware('partner.permission:admin_users.bulk_import')->name('users.import.confirm');
        Route::get('/users/{user}/edit', 'editUser')->middleware('partner.permission:admin_users.update')->name('users.edit');
        Route::put('/users/{user}', 'updateUser')->middleware('partner.permission:admin_users.update')->name('users.update');
        Route::post('/users/{user}/reset-password', 'resetUserPassword')->middleware('partner.permission:admin_users.update')->name('users.reset_password');
        Route::delete('/users/{user}', 'disableUser')->middleware('partner.permission:admin_users.disable')->name('users.disable');
        Route::post('/users/{user}/restore', 'restoreUser')->middleware('partner.permission:admin_users.disable')->name('users.restore');
        Route::get('/audit', 'auditEvents')->middleware('partner.permission:admin_audit.view')->name('audit');
    });

Route::prefix('/partner')->controller(PartnerController::class)->name('partner.')->middleware('auth')->group(function () {
    Route::get('/', 'main')->middleware('partner.permission:portal.access')->name('main.viability');
    Route::get('/search-notes', 'searchNotes')->middleware('partner.permission:portal.search_notes')->name('search.notes');
    Route::get('/todo-viability', 'viability')->middleware('partner.permission:viability.list')->name('todo.viability');
    // Route::get('/hired-viability', 'hired_viability')->name('hired.viability');
    Route::get('/historic-viability', 'historic_viab')->middleware('partner.permission:viability.history')->name('hist.viability');
    Route::get('/workreport', 'workreport')->middleware('partner.permission:conclusion_reports.create')->name('report.workreport');
    Route::get('/workedlist', 'workedlist')->middleware('partner.permission:conclusion_reports.list')->name('report.workedlist');
    Route::get('/rejectedWorked', 'rejectedWorked')->middleware('partner.permission:conclusion_reports.rejected')->name('report.rejectedWorked');
    Route::get('/rejectedWorked/reinform/{token}', 'reinformWorkreport')->middleware('partner.permission:conclusion_reports.reinform')->name('report.reinformWorkreport');
    Route::get('/rejected_viability_list', 'rejectedViabList')->middleware('partner.permission:viability.rejected')->name('rejected.viability');
    Route::get('/tacit_viab_list', 'tacitViabList')->middleware('partner.permission:viability.tacit')->name('tacit.viability');
    Route::get('/declared_eqipment', 'declaredEquipment')->middleware('partner.permission:conclusion_reports.equipment')->name('declared.equipment');
    Route::get('/partialreport', 'partialreport')->middleware('partner.permission:partial_reports.create')->name('report.partial');
    Route::get('/partialreportlist', 'partialreportlist')->middleware('partner.permission:partial_reports.list')->name('report.partiallist');
    // Carta de pagamento: a mesma tela, filtrada pelo tipo de informe da aba (docs/pagamento/CARTA_DE_PAGAMENTO.md).
    Route::get('/cartas-de-pagamento/finais', 'paymentLettersFinal')->middleware('partner.permission:conclusion_reports.payment_letters')->name('payment_letters.final');
    Route::get('/cartas-de-pagamento/parciais', 'paymentLettersPartial')->middleware('partner.permission:partial_reports.payment_letters')->name('payment_letters.partial');
    Route::get('/send_ads_form', 'sendAdsForm')->middleware('partner.permission:conclusion_reports.ads_delivery')->name('report.sendAdsForm');
    Route::get('/ads_requests', 'adsRequests')->middleware('partner.permission:conclusion_reports.ads_requests')->name('ads.requests');
    Route::get('/encerramento/pendencias', 'closureIssues')->middleware('partner.permission:closure.issues.list')->name('closure.issues');
    Route::get('/encerramento/obra/{note}', 'closureWorkShow')->whereNumber('note')->middleware('partner.permission:closure.issues.respond')->name('closure.work.show');
    Route::get('/encerramento/pendencia/{issue}', 'closureIssueShow')->whereNumber('issue')->middleware('partner.permission:closure.issues.list')->name('closure.issue.show');
    Route::get('/encerramento/historico', 'closureHistory')->middleware('partner.permission:closure.issues.list')->name('closure.history');
    Route::get('/search_notes', 'searchNotes')->middleware('partner.permission:portal.search_notes')->name('search.notes.legacy');

    Route::prefix('/note_d5')->name('note_d5.')->group(function () {
        Route::get('/list', 'partner_d5_list')->middleware('partner.permission:d5_notes.list')->name('list');
        Route::get('/returned', 'partner_d5_returned')->middleware('partner.permission:d5_notes.returned')->name('returned');
        Route::get('/historic', 'partner_d5_historic')->middleware('partner.permission:d5_notes.history')->name('historic');
    });
});

Route::prefix('/btzero')->controller(BtzeroController::class)->name('btzero.')->middleware('auth')->group(function () {
    Route::get('/', 'main')->name('main');
    Route::get('/btzero_report', 'btzeroReport')->name('btzeroReport');
    Route::get('/hist_inform', 'histInform')->name('histInform');
    Route::get('/smc_rejecteds', 'SmcRejecteds')->name('smcRejecteds');
});

// System Manager
Route::prefix('/system')->controller(SystemController::class)->name('system.')->middleware('auth')->middleware('can:superadm')->group(function () {
    Route::get('/', 'commands')->name('main');
    Route::post('/commands/execute', 'execute')->name('artisan.execute');
    Route::get('/commands/status/{pid}', 'checkStatus')->name('artisan.status');

});

Route::prefix('/protests')->controller(ProtestController::class)->name('protests.')->middleware('auth')->group(function () {
    Route::get('/common/overview', 'common_overview')->name('common.overview');
    Route::get('/common/note/{note}', 'common_note')->name('common.note');

    Route::prefix('/services')->name('services.')->group(function () {
        Route::get('/', 'main')->name('main');
        Route::get('/view/{jobId}', 'view')->name('view');
        Route::get('/view_controller/{jobId}', 'view_controller')->name('view_controller');
        Route::get('/view_only/{medProtestId}', 'view_only')->name('view_only');
        Route::get('/accompany', 'accompany')->name('accompany');
        Route::get('/history', 'history')->name('history');
    });

    Route::prefix('/dispatch')->name('dispatch.')->group(function () {
        Route::get('/', 'dispatch_lists')->name('lists');
        Route::get('/view/{protest}', 'dispatch_view')->name('view');
        Route::get('/view_only/{protest}', 'dispatch_view_only')->name('view_only');
        Route::get('/closeds', 'dispatch_closeds')->name('closeds');
        Route::get('/config_users', 'dispatch_config_users')->name('config_users');
        Route::get('/per_user', 'dispatch_per_user')->name('per_user');
        Route::get('/monitoring', 'dispatch_monitoring')->name('monitoring');
    });

    Route::prefix('/dispatch-btzero')->name('dispatch_btzero.')->group(function () {
        Route::get('/', 'dispatch_btzero_lists')->name('lists');
        Route::get('/view/{protest}', 'dispatch_view')->name('view');
        Route::get('/view_only/{protest}', 'dispatch_view_only')->name('view_only');
        Route::get('/closeds', 'dispatch_btzero_closeds')->name('closeds');
        Route::get('/config_users', 'dispatch_config_users')->name('config_users');
        Route::get('/per_user', 'dispatch_per_user')->name('per_user');
        Route::get('/monitoring', 'dispatch_btzero_monitoring')->name('monitoring');
    });

    Route::prefix('/partner')->name('partner.')->group(function () {
        Route::get('/', 'partner_main')->middleware('partner.permission:complaints.index')->name('main');
        Route::get('/view/{medProtestId}', 'partner_view')->middleware('partner.permission:complaints.show')->name('view');
        Route::get('/view_only/{medProtestId}', 'partner_view_only')->middleware('partner.permission:complaints.show')->name('view_only');
        Route::get('/history', 'partner_history')->middleware('partner.permission:complaints.history')->name('history');

    });

    Route::get('/dashboard', 'dashboard')->middleware('can:management')->name('dashboard');
    Route::get('/print/{medProtestId}', 'print')->name('print');
});

Route::prefix('/PDF')->controller(PdfController::class)->name('pdf.')->middleware('auth')->group(function () {
    Route::get('/chkList_FTVEO/{id?}', 'checkList')->name('checklist');
    Route::get('/chkListFiscal/{id?}', 'checkListFiscal')->name('checklistFiscal');
});

// Files Controller Manager
Route::prefix('/files')->controller(FilesController::class)->name('files.')->middleware('auth')->group(function () {
    Route::get('/', 'main')->name('main');
    Route::get('/evidence/{file}/preview', 'previewEvidence')->name('evidence.preview');
    Route::get('/files/{file}/preview', 'preview')->name('preview');
    Route::get('/files/{file}/download', 'download')->name('download');
    Route::get('/files/zip', 'zipSelected')->name('zip');
    Route::get('/batches/{batch}/download', 'downloadBatch')->middleware(['signed', 'throttle:30,1'])->name('batch.download');
    // Arquivo do Azure Blob lido pelo servidor (url()/temporaryUrl() no modo proxy): assinada, com validade e logada.
    Route::get('/blob/{disk}/{path}', 'blob')->where('path', '.*')->middleware(['signed', 'throttle:240,1'])->name('blob');
});

// Módulo Jurídico
Route::prefix('juridico')->name('legal.')->middleware(['auth'])->controller(\App\Http\Controllers\LegalController::class)->group(function () {
    // Controlador
    Route::get('/fila', 'queue')->name('queue');
    Route::get('/triagem', 'triage')->name('triage');
    Route::get('/demanda/{uuid}', 'demandDetail')->name('demand.detail');
    Route::get('/arquivo/{file}', 'file')->name('file.show');
    Route::get('/subdemanda/{uuid}', 'subdemandDetail')->name('subdemand.detail');
    Route::get('/subdemandas/monitor', 'subdemandMonitor')->name('subdemand.monitor');

    // Campo
    Route::get('/minhas-tarefas', 'fieldQueue')->name('field.queue');
    Route::get('/tarefa/{uuid}', 'fieldResponse')->name('field.response');

    // Gestão
    Route::get('/dashboard', 'dashboard')->name('dashboard');
    Route::get('/casos', 'cases')->name('cases');
    Route::get('/relatorios', 'reports')->name('reports');
});

Route::post('juridico/tag/update', [\App\Http\Controllers\Legal\DemandTagController::class, 'update'])
    ->middleware(['auth'])
    ->name('legal.tag.update');

Route::prefix('encerramento')->name('closure.')->middleware(['auth', 'can:closure.manager'])
    ->controller(\App\Http\Controllers\ClosureController::class)->group(function () {
        Route::get('/', 'overview')->name('overview');
        Route::get('/meta', 'meta')->name('meta');
        Route::get('/passivo', 'passive')->name('passive');
    });

Route::prefix('encerramento')->name('closure.')->middleware(['auth', 'can:closure.dispatch'])
    ->controller(\App\Http\Controllers\ClosureController::class)->group(function () {
        Route::get('/configuracoes', 'settings')->name('settings');
    });

Route::prefix('encerramento')->name('closure.')->middleware(['auth', 'can:closure.manage'])
    ->controller(\App\Http\Controllers\ClosureController::class)->group(function () {
        Route::get('/configuracoes/status-usuario', 'statusMap')->name('status_map');
    });

Route::prefix('encerramento')->name('closure.')->middleware(['auth'])
    ->controller(\App\Http\Controllers\ClosureController::class)->group(function () {
        // Legadas: redirect 302 para dispatch.* / services.* do Service Encerramento (o acesso é decidido lá).
        Route::get('/despacho', 'dispatch')->name('dispatch');
        Route::get('/despacho/painel', 'dispatchDashboard')->name('dispatch.dashboard');
        Route::get('/minha-atividade', 'myWork')->name('work');
        Route::get('/atividades-disponiveis', 'availableWork')->name('work.available');
        Route::get('/obra/{note}', 'workShow')->whereNumber('note')->name('work.show');
    });

Route::get('/encerramento/ordem/{order}', [\App\Http\Controllers\ClosureController::class, 'orderDetail'])
    ->whereNumber('order')
    ->middleware(['auth', 'can:closure.view'])
    ->name('closure.order.detail');

Route::prefix('juridico/externo')->name('legal.external.')->controller(\App\Http\Controllers\LegalController::class)->group(function () {
    Route::get('/tarefa/{assignment_id}', 'fieldResponseExternal')
        ->middleware(['signed', 'throttle:30,1'])
        ->name('response');
    Route::get('/subdemanda/{token}', 'subdemandResponseExternal')
        ->middleware(['throttle:60,1'])
        ->name('subdemand.response');
    Route::get('/arquivo/{file}', 'file')
        ->middleware(['signed', 'throttle:60,1'])
        ->name('file.show');
    Route::get('/expirado', 'externalExpired')->name('expired');
});
