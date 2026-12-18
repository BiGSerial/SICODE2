<?php

return [
    'ruleset' => env('SICODE_RULESET', 'es'),

    'display_name' => env('SICODE_DISPLAY_NAME', env('APP_NAME', 'sicode')),

    // Carta de pagamento no encerramento da Medição (docs/pagamento/CARTA_DE_PAGAMENTO.md). Desligada por ora: anexar a carta
    // ou marcar "Não há carta" é opcional. Com true, volta a ser obrigatório (carta ou motivo) para encerrar.
    'payment_letter' => [
        'required' => (bool) env('SICODE_PAYMENT_LETTER_REQUIRED', false),
    ],

    'storage' => [
        'state'                => strtolower(env('SICODE_STORAGE_STATE', env('SICODE_RULESET', 'es'))),
        'path_prefix_by_state' => [
            'es' => env('SICODE_STORAGE_PREFIX_ES', 'es'),
            'sp' => env('SICODE_STORAGE_PREFIX_SP', 'sp'),
        ],
        'files_disk_by_state' => [
            'es' => env('SICODE_FILES_DISK_ES', env('SICODE_FILES_DISK', 'local')),
            'sp' => env('SICODE_FILES_DISK_SP', env('SICODE_FILES_DISK', 'local')),
        ],
        'evidence_disk_by_state' => [
            'es' => env('SICODE_EVIDENCE_DISK_ES', env('SICODE_EVIDENCE_DISK', env('SICODE_FILES_DISK_ES', env('SICODE_FILES_DISK', 'local')))),
            'sp' => env('SICODE_EVIDENCE_DISK_SP', env('SICODE_EVIDENCE_DISK', env('SICODE_FILES_DISK_SP', env('SICODE_FILES_DISK', 'local')))),
        ],

        // Disco real dos nomes antigos gravados no banco (`files.disk` = null/'local'/'public', idem evidências e Jurídico).
        // Com os arquivos movidos para o Blob: SICODE_STORAGE_ALIAS_LOCAL=azure_local e SICODE_STORAGE_ALIAS_PUBLIC=azure_public.
        // Vazio = sem troca. Só o App\Services\Files\FileStorageService usa (exportações e temporários seguem no disco local).
        'disk_aliases' => array_filter([
            'local'  => env('SICODE_STORAGE_ALIAS_LOCAL'),
            'public' => env('SICODE_STORAGE_ALIAS_PUBLIC'),
        ]),

        // Durante a migração: arquivo que não está no Blob ainda é procurado no disco local/public de verdade.
        'local_fallback' => (bool) env('SICODE_STORAGE_LOCAL_FALLBACK', true),

        // Azure fora na hora de salvar: o documento espera no servidor e o `sicode:storage-sync` envia depois.
        'contingency' => (bool) env('SICODE_STORAGE_CONTINGENCY', true),

        // Dias antes do vencimento do certificado do Azure em que os superadministradores são avisados (uma vez cada).
        'certificate_alert_days' => env('AZURE_CERT_ALERT_DAYS', '60,30,15,7'),
    ],

    // Cada valor lido via SicodeRules já tem um default (o comportamento padrão/histórico).
    // Overrides persistidos em system_settings têm prioridade sobre este arquivo.
    // Formato da chave: sicode.rules.{ruleset}.{caminho_da_regra}
    // Exemplos:
    // - sicode.rules.sp.analysis.environment_without_reason = true
    // - sicode.rules.sp.analysis.conclusions = {"ISR - LIBERADO":"ISR - LIBERADO","ENVIADO PARA O STATUS 3":"ENVIADO PARA O STATUS 3"}
    //
    // Só é preciso declarar aqui a regra de uma região quando ela foge desse padrão —
    // cada região roda em seu próprio banco/deployment, então não existe "es vs sp" a
    // resolver em runtime, é só documentar a exceção daquele deployment específico.
    //
    // post_work_process (relatório Processo de Medição – Pós Obra): só declare aqui o que fugir do padrão.
    // Padrão: limits = fiscal_dispatch 2 · fiscalization 3 · measurement 3 · total 8; business_days = true (dias úteis;
    // false = dias corridos, vale também para o vencimento da Lista para Fiscalização);
    // measurement_label = "Medição/Pagamento". Prazos, unidade e início também são editáveis em Administração → Configurações → Prazos do processo pós-obra. Exemplo de exceção:
    //   'post_work_process' => [
    //       'limits'             => ['fiscal_dispatch' => 1, 'fiscalization' => 4, 'measurement' => 3, 'total' => 8],
    //       'measurement_label'  => 'Pagamento',
    //   ],
    //
    // work_report.fields: campos Sim/Não do Informe de Obra (default true = aparece e é
    // obrigatório). 'team' é texto (não Sim/Não): quando false, some e fica nulo.
    // work_report.dd_mode: required (default) | optional | hidden.
    //
    // work_schedule.enabled: módulo Programação (docs/programacao/README.md). Sem a chave = false: menu, telas e permissões
    // dele não existem. Ligado no ES abaixo; SP desligado. system_settings (sicode.rules.{ruleset}.work_schedule.enabled) tem a palavra final.
    'rules' => [
        'es' => [
            'ads' => [
                // Prazo de entrega da ADS: dias úteis (true) ou corridos (false). O dia do registro é o dia 0; vence às 23:59 do 3º dia.
                'delivery_deadline' => [
                    'days'          => 3,
                    'business_days' => true,
                ],
            ],
            'publication' => [
                // Prazo para publicar após a entrega do INFORME (dias corridos por padrão; `business_days` troca para úteis).
                'deadline' => [
                    'days'          => 2,
                    'business_days' => false,
                ],
            ],
            'payment' => [
                'measurement_deadline' => [
                    'days'          => 15,
                    'business_days' => false,
                ],
                // Prazo do Acompanhamento de Pagamento (Serviços), contado em dias inteiros (a hora é ignorada): Parcial da aprovação do
                // engenheiro; Final da entrega da ADS do informe. `business_days` troca dias úteis (sem fim de semana e feriado) por corridos.
                'accompany_deadline' => [
                    'partial' => ['days' => 20, 'business_days' => false],
                    'final'   => ['days' => 20, 'business_days' => false],
                ],
            ],
            'dispatch' => [
                'allows_company_stack'            => true,
                'partner_can_claim_company_stack' => true,
                'survey'                          => [
                    'requires_dd' => true,
                ],
                'supervision' => [
                    'requires_dd' => true,
                ],
            ],

            'work_report' => [
                // Campos de Sim/Não do Informe de Obra. Quando false, o campo some
                // do formulário e o valor salvo é sempre forçado para "Não".
                'fields' => [
                    'equipment'  => true,
                    'changes'    => true,
                    'damage'     => true,
                    'connection' => true,
                ],
                // required: campo visível e obrigatório | optional: visível, não obrigatório | hidden: some do formulário
                'dd_mode'                     => 'required',
                'blocks_without_budget'       => false, // bloqueio desligado: o informe entra e vai para a lista de observação
                'monitors_budget'             => true,  // por enquanto só no ES
                'requires_files'              => true,
                'blocks_by_note_status'       => true,
                'split_btzero_ep_final_flows' => false,
                'final_scope_order_prefixes'  => [
                    'network'    => ['150', '170', '190'],
                    'connection' => [],
                ],
            ],

            'analysis' => [
                'environment_without_reason' => false,
                'conclusions'                => [
                    'ISR - LIBERADO'           => 'ISR - LIBERADO',
                    'ENVIADO A CAMPO'          => 'ENVIADO A CAMPO',
                    'ENVIADO AO DESENHO'       => 'ENVIADO AO DESENHO',
                    'ENVIADO CARTA AO CLIENTE' => 'ENVIADO CARTA AO CLIENTE',
                    'ENVIADO RESPOSTA EMPRESA' => 'ENVIADO RESPOSTA EMPRESA',
                    'ENVIADO PARA O STATUS 21' => 'ENVIADO PARA O STATUS 21',
                ],
                'pre_analysis_conclusions' => [
                    'ISR - LIBERADO'               => 'ISR - LIBERADO',
                    'ENVIADO A CAMPO'              => 'ENVIADO A CAMPO',
                    'ENVIADO AO DESENHO/ORÇAMENTO' => 'ENVIADO AO DESENHO/ORÇAMENTO',
                    'ENVIADO CARTA AO CLIENTE'     => 'ENVIADO CARTA AO CLIENTE',
                    'ENVIADO RESPOSTA EMPRESA'     => 'ENVIADO RESPOSTA EMPRESA',
                    'ENVIADO PARA CONSTRUÇÃO'      => 'ENVIADO PARA CONSTRUÇÃO',
                    'ARQUIVADO'                    => 'ARQUIVADO',
                ],
            ],

            // Programação de obras (docs/programacao/README.md): ligada no ES. SP segue desligado (sem a chave = false).
            'work_schedule' => [
                'enabled' => true,
            ],
        ],

        'sp' => [
            // Validação de Projetos (Responsável/Engenharia) não existe em SP: sem fila, sem aprovação tácita, sem RI automático, e a
            // Contratação não exige a aprovação. Pode ser religada em Administração › Encerramento de análise.
            'project_validation' => [
                'enabled' => false,
            ],
            'ads' => [
                // Prazo de entrega da ADS: dias úteis (true) ou corridos (false).
                'delivery_deadline' => [
                    'days'          => 3,
                    'business_days' => false,
                ],
            ],
            'publication' => [
                // Prazo para publicar após a entrega do INFORME (dias corridos por padrão; `business_days` troca para úteis).
                'deadline' => [
                    'days'          => 2,
                    'business_days' => false,
                ],
            ],
            'payment' => [
                'measurement_deadline' => [
                    'days'          => 8,
                    'business_days' => true,
                ],
                // Prazo do Acompanhamento de Pagamento (Serviços), contado em dias inteiros (a hora é ignorada): Parcial da aprovação do
                // engenheiro; Final da entrega da ADS do informe. `business_days` troca dias úteis (sem fim de semana e feriado) por corridos.
                'accompany_deadline' => [
                    'partial' => ['days' => 8, 'business_days' => true],
                    'final'   => ['days' => 8, 'business_days' => true],
                ],
            ],
            'dispatch' => [
                // SP tem sistema próprio de despacho; DD não é exigida aqui.
                'allows_company_stack'            => true,
                'partner_can_claim_company_stack' => true,
                'survey'                          => ['requires_dd' => false],
                'supervision'                     => ['requires_dd' => false],
                'payment'                         => ['ignores_operation_40_after_operation_30_confirmed' => true],
            ],

            'work_report' => [
                // SP já cobre isso em sistema paralelo, então esses campos ficam fora do Informe de Obra.
                'fields' => [
                    'equipment'  => false,
                    'changes'    => false,
                    'damage'     => true,
                    'connection' => false,
                    'meeters'    => false,
                    'team'       => false,
                ],
                'dd_mode'                     => 'required',
                'blocks_without_budget'       => false,
                'monitors_budget'             => false, // por enquanto só no ES
                'requires_files'              => false,
                'blocks_by_note_status'       => false,
                'split_btzero_ep_final_flows' => true,
                'final_scope_order_prefixes'  => [
                    'network'    => ['150', '170', '190'],
                    'connection' => [],
                ],
            ],

            'analysis' => [
                'environment_without_reason' => true,
                'conclusions'                => [
                    'ISR - LIBERADO'           => 'ISR - LIBERADO',
                    'ENVIADO A CAMPO'          => 'ENVIADO A CAMPO',
                    'ENVIADO AO DESENHO'       => 'ENVIADO AO DESENHO',
                    'ENVIADO CARTA AO CLIENTE' => 'ENVIADO CARTA AO CLIENTE',
                    'ENVIADO RESPOSTA EMPRESA' => 'ENVIADO RESPOSTA EMPRESA',
                    'ENVIADO PARA O STATUS 3'  => 'ENVIADO PARA O STATUS 3',
                    'ENVIADO PARA O STATUS 4'  => 'ENVIADO PARA O STATUS 4',
                ],
                'pre_analysis_conclusions' => [
                    'ISR - LIBERADO'               => 'ISR - LIBERADO',
                    'ENVIADO A CAMPO'              => 'ENVIADO A CAMPO',
                    'ENVIADO AO DESENHO/ORÇAMENTO' => 'ENVIADO AO DESENHO/ORÇAMENTO',
                    'ENVIADO CARTA AO CLIENTE'     => 'ENVIADO CARTA AO CLIENTE',
                    'ENVIADO RESPOSTA EMPRESA'     => 'ENVIADO RESPOSTA EMPRESA',
                    'ENVIADO PARA CONSTRUÇÃO'      => 'ENVIADO PARA CONSTRUÇÃO',
                    'ARQUIVADO'                    => 'ARQUIVADO',
                    'ENVIADO PARA O STATUS 3'      => 'ENVIADO PARA O STATUS 3',
                    'ENVIADO PARA O STATUS 4'      => 'ENVIADO PARA O STATUS 4',
                ],
            ],
        ],
    ],
];
