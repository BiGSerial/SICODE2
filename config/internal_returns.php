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

        // Toda atividade de serviço pode pedir RI; só pede depois de ligada na configuração.
        [App\Services\Production\ActivityInternalReturnOrigin::class, ['folder' => 'analises', 'label' => 'Análise']],
        [App\Services\Production\ActivityInternalReturnOrigin::class, ['folder' => 'analises_pre', 'label' => 'Pré-análise']],
        [App\Services\Production\ActivityInternalReturnOrigin::class, ['folder' => 'analises_inc', 'label' => 'Análise (inc)']],
        [App\Services\Production\ActivityInternalReturnOrigin::class, ['folder' => 'cadastro', 'label' => 'Cadastro']],
        [App\Services\Production\ActivityInternalReturnOrigin::class, ['folder' => 'fluxo_reverso', 'label' => 'Fluxo reverso']],
        [App\Services\Production\ActivityInternalReturnOrigin::class, ['folder' => 'levantamento', 'label' => 'Levantamento']],
        [App\Services\Production\ActivityInternalReturnOrigin::class, ['folder' => 'desenho', 'label' => 'Desenho']],
        [App\Services\Production\ActivityInternalReturnOrigin::class, ['folder' => 'comissionamento', 'label' => 'Comissionamento']],
        [App\Services\Production\ActivityInternalReturnOrigin::class, ['folder' => 'publicacao', 'label' => 'Publicação']],
        [App\Services\Production\ActivityInternalReturnOrigin::class, ['folder' => 'fiscalizacao', 'label' => 'Fiscalização']],
    ],

    /*
     * Onde cada origem mora no menu (o RI fica em cada atividade envolvida, não centralizado): `services` = pasta da atividade
     * de serviço (menu do Serviço → Retorno interno → Meus pedidos); `areas` = menus próprios (Engenharia, Responsável).
     * As atividades que RECEBEM RI vêm da configuração de destinos (Administração → Configurações → Retorno interno).
     */
    /*
     * Lista de RI de cada atividade que RECEBE RI (Serviço → Retorno interno → Meus RIs): é a MESMA lista da atividade (mesmas
     * colunas, Iniciar, formulário que encerra e entrega o RI), recortada só para RI (trait SplitsInternalReturns + <x-ops.ri-note>).
     * Toda atividade que resolve RI resolve assim: o configurador só deixa ligar o recebimento de RI numa atividade listada aqui.
     */
    'activity_lists' => [
        'desenho'         => 'services.desenho.main',
        'levantamento'    => 'services.levantamento.main',
        'fiscalizacao'    => 'services.supervision.main',
        'analises'        => 'services.analises.accompany.main',
        'analises_pre'    => 'services.analises_pre.accompany.main',
        'analises_inc'    => 'services.incorporation.accompany.main',
        'cadastro'        => 'services.cadastro.accompany.main',
        'fluxo_reverso'   => 'services.reverse.accompany.main',
        'comissionamento' => 'services.comission.main',

        // Formulário preso ao informe, à Ordem ou ao protocolo: a mesma lista, com um formulário de resolução do RI.
        'publicacao'   => 'services.internal-return.main',
        'pagamento'    => 'services.internal-return.main',
        'oexterno'     => 'services.internal-return.main',
        'contratacao'  => 'services.internal-return.main',
        'encerramento' => 'services.internal-return.main',
    ],

    'activity_origins' => [
        'services' => [
            'pagamento'       => ['payment'],
            'analises'        => ['activity_analises'],
            'analises_pre'    => ['activity_analises_pre'],
            'analises_inc'    => ['activity_analises_inc'],
            'cadastro'        => ['activity_cadastro'],
            'fluxo_reverso'   => ['activity_fluxo_reverso'],
            'levantamento'    => ['activity_levantamento'],
            'desenho'         => ['activity_desenho'],
            'comissionamento' => ['activity_comissionamento'],
            'publicacao'      => ['activity_publicacao'],
            'fiscalizacao'    => ['activity_fiscalizacao'],
            'oexterno'        => ['external_organ'],
            'encerramento'    => ['closure'],
            'contratacao'     => ['hiring', 'partner_reply'],
        ],
        'areas' => [
            'engineering' => ['engineering'],
            'responsible' => ['responsible', 'project_analysis'],
        ],
    ],
];
