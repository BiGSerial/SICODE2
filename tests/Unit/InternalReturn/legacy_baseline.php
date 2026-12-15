<?php

/*
 * Exceções legadas do módulo de Retorno Interno (docs/ri/PLANO_RI.md §8).
 *
 * Código fora de app/Services/InternalReturn/ que ainda mexe em RI do jeito antigo, com o número de
 * ocorrências por regra. Esta lista SÓ PODE DIMINUIR: arquivo novo ou contagem maior quebra o teste
 * (use os contratos InternalReturns/InternalReturnQuery); ao migrar um ponto, baixe o número aqui.
 *
 * Gerada em 2026-12-10 (Fase 0).
 */

return [
    'create' => [
    ],
    'd5_production' => [
        'app/Http/Livewire/Services/Supervision/Forms/Jobform.php' => 1,
    ],
    'touch' => [
        'app/Console/Commands/Closure/SyncInternalReturns.php'                          => 2,
        'app/Console/Commands/Fix/FixProductionsRI.php'                                 => 3,
        'app/Console/Commands/Reclaims/CloseCompletedProductionReclaims.php'            => 12,
        'app/Console/Commands/Reclaims/DeduplicateActive.php'                           => 4,
        'app/Console/Commands/SqlLog/HiredStatusLog.php'                                => 2,
        'app/Console/Commands/SqlLog/HiringStatusLog.php'                               => 2,
        'app/Console/Commands/SqlLog/Reclaims.php'                                      => 7,
        'app/Console/Commands/SqlLog/ViabiliyLog.php'                                   => 5,
        'app/Console/Commands/Tools/RetrofillProjectValidationReclaims.php'             => 4,
        'app/Console/Commands/Tools/TacitInApproval.php'                                => 6,
        'app/Console/Kernel.php'                                                        => 3,
        'app/Exports/Hiring/WaitingListExport.php'                                      => 4,
        'app/Exports/Oexterno/ExternalReclaimsExport.php'                               => 6,
        'app/Exports/Reports/ProductionsExportList.php'                                 => 1,
        'app/Http/Livewire/Admin/Control/ViabilityList.php'                             => 1,
        'app/Http/Livewire/Closure/Works/Show.php'                                      => 1,
        'app/Http/Livewire/Components/Count/CountReturn.php'                            => 4,
        'app/Http/Livewire/Components/Count/Oexterno/CountReturn.php'                   => 2,
        'app/Http/Livewire/Construction/Hiring/Returned.php'                            => 1,
        'app/Http/Livewire/Construction/Hiring/Waiting.php'                             => 9,
        'app/Http/Livewire/Construction/Responser/Main.php'                             => 1,
        'app/Http/Livewire/Dispatchs/Common/ReclaimInfo.php'                            => 15,
        'app/Http/Livewire/Engineers/Analises/AnaliseDashboard.php'                     => 15,
        'app/Http/Livewire/Engineers/Counts/Analises/InApprovalReturn.php'              => 6,
        'app/Http/Livewire/Partner/Main.php'                                            => 4,
        'app/Http/Livewire/ProjectValidation/Concerns/IsProjectValidationControl.php'   => 2,
        'app/Http/Livewire/Reports/Concerns/LoadsReturnInternDetails.php'               => 3,
        'app/Http/Livewire/Reports/Concerns/ReturnInternFilters.php'                    => 4,
        'app/Http/Livewire/Reports/OpenReturnInterns.php'                               => 15,
        'app/Http/Livewire/Reports/ReturnInternDashboard.php'                           => 2,
        'app/Http/Livewire/Reports/ReturnInternList.php'                                => 2,
        'app/Http/Livewire/Responsible/Actions/RejectProject.php'                       => 5,
        'app/Http/Livewire/Services/Desenho/Actions/Responserinfo.php'                  => 1,
        'app/Http/Livewire/Services/Desenho/Forms/Analise.php'                          => 5,
        'app/Http/Livewire/Services/Oexterno/Actions/ConfirmWorkReturn.php'             => 10,
        'app/Http/Livewire/Services/Oexterno/WaitingReturn.php'                         => 2,
        'app/Http/Livewire/Services/Publication/Forms/Analise.php'                      => 2,
        'app/Models/Comment.php'                                                        => 1,
        'app/Models/External.php'                                                       => 1,
        'app/Models/File.php'                                                           => 1,
        'app/Models/HiringWaiting.php'                                                  => 2,
        'app/Models/Production.php'                                                     => 2,
        'app/Models/Subcategory.php'                                                    => 1,
        'app/Models/Viability.php'                                                      => 1,
        'app/Models/ViabilityApproval.php'                                              => 1,
        'app/Observers/ClosureReclaimObserver.php'                                      => 2,
        'app/Providers/AppServiceProvider.php'                                          => 2,
        'app/Services/Closure/ClosureInternalReturnService.php'                         => 6,
        'app/Services/Closure/ClosureWorkDossier.php'                                   => 3,
        'app/Services/HiringStatus/Rules/ApprovalWithCompletedReclaimRule.php'          => 2,
        'app/Services/HiringStatus/Rules/ApprovalWithPendingReclaimRule.php'            => 2,
        'app/Services/HiringStatus/Rules/ApprovalWithoutReclaimsRule.php'               => 1,
        'app/Services/HiringStatus/Rules/ViabilityRejectedWithCompletedReclaimRule.php' => 2,
        'app/Services/HiringStatus/Rules/ViabilityRejectedWithPendingReclaimRule.php'   => 2,
        'app/Services/HiringStatus/Rules/ViabilityRejectedWithoutReclaimsRule.php'      => 1,
        'app/Services/HiringStatus/Rules/WaitingsWithPendingReclaimRule.php'            => 1,
        'app/Services/ProjectValidation/ProjectValidationQuery.php'                     => 1,
        'app/Services/ProjectValidation/ProjectValidationRowPresenter.php'              => 1,
        'app/Services/Reports/Production/ProductionReportAnalytics.php'                 => 1,
        'app/Services/Reports/ProductionWallDataService.php'                            => 3,
        'app/Services/Viability/ViabilityReviewQuery.php'                               => 1,
        'app/Services/Wall/Screen/ProductionScreenDataService.php'                      => 7,
    ],
    'dispatch_ri' => [
    ],
];
