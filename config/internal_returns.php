<?php

/*
 * Módulo de Retorno Interno (docs/ri/PLANO_RI.md).
 *
 * `origins`: as origens que existem no código, cada uma com a sua classe InternalReturnOrigin, que mora no módulo
 * da origem (o módulo de RI não conhece as origens). Quais estão ligadas, rotas e prazos ficam na tela
 * Administração → Configurações → Retorno interno.
 */
return [
    'origins' => [
        App\Services\Closure\ClosureInternalReturnOrigin::class,
        App\Services\ExternalOrgan\ExternalOrganInternalReturnOrigin::class,
        App\Services\Viability\InternalReturn\EngineeringInternalReturnOrigin::class,
        App\Services\Viability\InternalReturn\ResponsibleInternalReturnOrigin::class,
        App\Services\Viability\InternalReturn\ProjectAnalysisInternalReturnOrigin::class,
        App\Services\Hiring\HiringInternalReturnOrigin::class,
        App\Services\Hiring\PartnerReplyInternalReturnOrigin::class,
        App\Services\Payment\PaymentInternalReturnOrigin::class,
    ],
];
