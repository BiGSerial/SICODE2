<?php

namespace App\Support\Search;

/**
 * O que a busca de telas (Ctrl+K) sabe além do nome no menu: o que cada tela faz e como as pessoas a chamam (docs/BUSCA_DE_TELAS.md).
 *
 * - SCREENS: rota => [frase, "apelido, apelido"]. Tela que muda só pelo parâmetro usa `rota:parâmetro`. Todo item de menu precisa de entrada.
 * - EXTRA: telas que não estão em menu nenhum, com o nome, o caminho e quem pode abrir.
 * - ACTIONS: funcionalidades (o que se faz dentro de uma tela). Só entram para quem tem acesso a alguma das telas indicadas.
 * - OUT: rotas que não são destino de busca, com o motivo. Rota nova sem entrada aqui nem acima faz o teste falhar.
 */
final class ScreenCatalog
{
    public const SCREENS = [
        // ---------- Despacho das atividades
        'dispatch.main'                    => ['Obras esperando você escolher quem vai fazer.', 'despacho, despachar, lista de despacho, fila do despacho, atribuir obra, distribuir obras'],
        'dispatch.stack'                   => ['Obras já despachadas: com quem estão, prazo e situação.', 'controle, pilha, acompanhar despacho, com quem esta a obra, obras despachadas'],
        'dispatch.dashboard'               => ['Números da atividade: produção, fila e prazos.', 'dashboard, indicadores, graficos, numeros da atividade, painel analitico'],
        'dispatch.historic'                => ['Tudo o que já foi despachado na atividade.', 'historico do despacho, despachos antigos'],
        'dispatch.transprod'               => ['Pedidos de transferência de obra entre usuários, para aprovar ou recusar.', 'transferencia, aprovar transferencia, pedidos de transferencia'],
        'dispatch.ads.requests'            => ['Ver e tratar as ADS que a empreiteira pediu.', 'lista de ads, ads solicitada, pedido de ads, requisicao de ads'],
        'dispatch.waitingFiveNote'         => ['Obras paradas esperando a nota D5.', 'esperando d5, sem d5, d5 pendente'],
        'dispatch.cancellation.queue'      => ['Pedidos de cancelamento: quem está tratando e o que falta.', 'despachar cancelamento, fila de cancelamento, pedidos de cancelamento'],
        'dispatch.cancellation.categories' => ['Cadastrar as categorias usadas nos pedidos de cancelamento.', 'motivos de cancelamento, tipos de cancelamento'],
        'dispatch.cancellation.history'    => ['Cancelamentos já concluídos.', 'notas canceladas, cancelamentos antigos'],
        'dispatch.closure_inbox'           => ['Obras do Encerramento que dependem da sua atividade e podem ser adiantadas.', 'pendencias do encerramento, antecipar, obras do encerramento'],
        'dispatch.d5'                      => ['RIs que chegaram à atividade, para atribuir a um usuário.', 'atribuir ri, ri recebido, fila de ri, devolucoes recebidas'],
        'dispatch.d5.asked'                => ['Tudo o que a atividade devolveu para outras corrigirem.', 'ri pedido, ri enviado, controle de ri'],
        'dispatch.deposits'                => ['Datas de depósito por empresa: importar, editar e liberar.', 'calendario de deposito, previsao de deposito, data de deposito'],
        'dispatch.partner'                 => ['Obras despachadas para você dentro do seu contrato.', 'minhas obras despachadas, despacho do contrato'],
        'closure.status_map'               => ['Qual status do SAP cai na caixa de cada atividade.', 'mapa de status, de para de status, caixa das atividades'],
        'closure.settings'                 => ['Regras do Encerramento: prazos, auto-atribuição e acessos.', 'configurar encerramento, parametros do encerramento'],

        // ---------- Serviço das atividades
        'services.main'                       => ['As obras que esperam você nesta atividade.', 'minha fila, minhas obras, minha lista, o que tenho para fazer, pilha, minhas notas'],
        'services.main:disponiveis'           => ['Obras sem dono que você pode assumir.', 'obras livres, pegar obra, assumir obra'],
        'services.accompany'                  => ['Obras que estão com você: continuar, pausar, encerrar ou abrir RI.', 'em andamento, obras em andamento, o que estou fazendo, acompanhar'],
        'services.waiting'                    => ['Obras suas que estão em espera.', 'obras pausadas, em espera, aguardando'],
        'services.historic'                   => ['O que você já concluiu nesta atividade.', 'o que eu fiz, minhas obras concluidas, obras encerradas, minha producao'],
        'services.internal_returns'           => ['Obras que outra atividade devolveu para você corrigir.', 'ri recebido, resolver ri, corrigir obra, devolvido para mim, minhas devolucoes'],
        'services.internal_returns.requested' => ['O que você devolveu a outras atividades e o que já voltou para validar.', 'ri enviado, validar ri, ri que eu abri, acompanhar ri'],
        'services.transfers'                  => ['Passar obras suas para outra pessoa e responder pedidos.', 'transferencia, passar obra, pedir transferencia'],
        'services.ads.requests'               => ['Ver as ADS que a empreiteira pediu.', 'lista de ads, ads solicitada, pedido de ads'],
        'services.hiringsurvey'               => ['Obras do levantamento que estão em viabilidade.', 'viabilidade do levantamento'],
        'services.oexterno.dashboard'         => ['Números dos protocolos em órgãos externos.', 'painel do orgao externo, indicadores de entidade externa'],
        'services.oexterno.released_works'    => ['Obras que o órgão externo já liberou.', 'liberadas pelo orgao, licenca liberada, autorizacao liberada'],
        'services.oexterno.undefined'         => ['Protocolos sem situação definida.', 'sem status, protocolo sem situacao'],
        'services.oexterno.waiting_payment'   => ['Protocolos que esperam o pagamento da taxa.', 'pagar taxa, boleto, taxa do orgao'],
        'services.oexterno.waiting_taxa'      => ['Protocolos que esperam o órgão emitir a taxa.', 'emissao de taxa, taxa do orgao'],
        'services.oexterno.waiting_orgao'     => ['Protocolos que esperam resposta do órgão.', 'prefeitura, der, esperando orgao, licenca pendente'],
        'services.waiting_return'             => ['Obras paradas até outra atividade corrigir.', 'esperando ri, parada por ri'],
        'services.waiting_d5_create'          => ['Obras que ainda precisam da nota D5.', 'criar d5, falta d5'],
        'services.cancellations.queue'        => ['Notas esperando alguém executar o cancelamento.', 'executar cancelamento, fila de cancelamento'],
        'services.cancellations.ongoing'      => ['Cancelamentos que estão com você.', 'meus cancelamentos, cancelamento em andamento'],
        'services.cancellations.history'      => ['Cancelamentos que você concluiu.', 'cancelamentos feitos'],
        'services.uncancellations.queue'      => ['Notas canceladas que precisam ser reativadas.', 'reativar nota, desfazer cancelamento'],
        'services.uncancellations.ongoing'    => ['Descancelamentos que estão com você.', 'reativacao em andamento'],
        'services.uncancellations.history'    => ['Descancelamentos que você concluiu.', 'notas reativadas'],

        // ---------- Contratação
        'construction.main'        => ['Obras esperando contratação.', 'contratar obra, fila de contratacao, obras para contratar, minha fila'],
        'construction.accompany'   => ['Obras em viabilidade, para contratar quando aprovadas.', 'contratacao em andamento, aptas a contratar, contratar em lote'],
        'construction.historic'    => ['Obras que já foram contratadas e o que falta no SAP.', '0010 pendente, contratadas, historico de contratacao, pedido de contratacao'],
        'construction.waiting'     => ['Obras que a Contratação mandou corrigir, até a decisão final.', 'contratacao parada, esperando ri, ri da contratacao, devolver ri da contratacao'],
        'construction.lookatnotes' => ['Situação, localização e história de uma obra na contratação.', 'procurar nota na contratacao, onde esta a obra, localizacao da obra, linha do tempo da obra'],

        // ---------- Qualidade e análise de projeto
        'quality.dashboard'           => ['Situação geral dos projetos na Qualidade.', 'painel da qualidade, indicadores da qualidade'],
        'quality.report'              => ['Indicadores da Qualidade por empresa e período.', 'relatorio da qualidade, rejeicoes da qualidade'],
        'quality.pool'                => ['Projetos esperando ir para um analista N1.', 'despachar qualidade, distribuir projetos, fila da qualidade'],
        'quality.queue:em-andamento'  => ['Projetos em análise na Qualidade.', 'qualidade em andamento'],
        'quality.queue:aguardando-n2' => ['Projetos que esperam a decisão do N2.', 'esperando n2'],
        'quality.history'             => ['Projetos que já passaram pela Qualidade.', 'qualidade concluidos'],
        'quality.categories'          => ['Cadastrar os motivos de rejeição da Qualidade.', 'motivo de rejeicao, categorias da qualidade'],
        'quality.checklists'          => ['Montar o checklist que o analista preenche.', 'itens do checklist, checklist de projeto'],
        'quality.team'                => ['Definir quem é N1 e quem é N2.', 'analistas da qualidade, equipe da qualidade'],
        'quality.settings'            => ['Quais projetos entram na Qualidade.', 'configurar qualidade, amostragem'],
        'quality.n1:despachar'        => ['Obras suas para mandar a um desenhista.', 'despachar para desenhista'],
        'quality.n1:com-usuarios'     => ['Obras que estão com os desenhistas.', 'com o desenhista'],
        'quality.n1:analisar'         => ['Obras que voltaram para você analisar.', 'analisar projeto'],
        'quality.n1:devolvidos'       => ['Obras que o N2 devolveu.', 'devolvido pelo n2'],
        'quality.n1:no-n2'            => ['Obras que você enviou ao N2.', 'enviado ao n2'],
        'quality.n1.users'            => ['Os desenhistas que respondem a você.', 'meus desenhistas, minha equipe'],
        'quality.n2:decidir'          => ['Obras que esperam a sua decisão: aprovar ou devolver.', 'aprovar projeto, decisao do n2'],
        'quality.n2:encerrar'         => ['Obras decididas que falta encerrar.', 'encerrar qualidade'],
        'quality.n2:com-n1'           => ['Obras que você devolveu ao N1.', 'devolvido ao n1'],
        'quality.n2:empresas'         => ['A situação das obras por empresa.', 'qualidade por empreiteira'],
        'project_review.list'         => ['Projetos que esperam a sua análise.', 'analisar projeto, analise de projeto, fila de analise'],
        'project_review.history'      => ['Análises de projeto já feitas.', 'projetos analisados'],
        'project_review.dashboard'    => ['Indicadores da análise de projetos.', 'painel da analise de projeto'],
        'project_review.categories'   => ['Cadastrar as categorias da análise de projetos.', 'motivos da analise'],

        // ---------- Reclamações, ocorrências e cancelamento
        'protests.dashboard'                  => ['Indicadores das reclamações.', 'painel de reclamacoes, numeros de reclamacao'],
        'protests.dispatch.lists'             => ['Reclamações CIP que ninguém está tratando ainda.', 'despachar reclamacao, reclamacao aberta, cip, despacho de reclamacao'],
        'protests.dispatch.monitoring'        => ['Reclamações CIP que já estão com alguém.', 'controle de reclamacao, reclamacao em andamento'],
        'protests.dispatch.closeds'           => ['Reclamações CIP concluídas.', 'reclamacao fechada, reclamacao encerrada'],
        'protests.dispatch_btzero.lists'      => ['Reclamações de construção que ninguém está tratando ainda.', 'reclamacao de obra, bt zero, reclamacao aberta'],
        'protests.dispatch_btzero.monitoring' => ['Reclamações de construção que já estão com alguém.', 'reclamacao de obra em andamento, bt zero'],
        'protests.dispatch_btzero.closeds'    => ['Reclamações de construção concluídas.', 'reclamacao de obra fechada, bt zero'],
        'admin.protests.measure_codes'        => ['Definir se cada código de medida é CIP ou Construção.', 'codigo de medida, classificar reclamacao'],
        'protests.services.main'              => ['Reclamações que estão com você para responder.', 'minhas reclamacoes, responder reclamacao, minha fila de reclamacao'],
        'protests.services.accompany'         => ['Acompanhar as reclamações que você encaminhou.', 'reclamacao encaminhada'],
        'protests.services.history'           => ['Reclamações que você já respondeu.', 'reclamacoes respondidas'],
        'cancellations.index'                 => ['Pedir o cancelamento de uma ou mais notas.', 'cancelar nota, cancelar ov, pedido de cancelamento'],
        'cancellations.uncancellation'        => ['Pedir que uma nota cancelada volte a andar.', 'reativar nota, desfazer cancelamento, descancelar'],
        'cancellations.history'               => ['Os pedidos de cancelamento que você fez e a situação de cada um.', 'meus pedidos de cancelamento, situacao do cancelamento'],

        // ---------- Engenharia
        'engineers.main'                        => ['Resumo das viabilidades da sua engenharia.', 'painel da engenharia, painel de viabilidade'],
        'engineers.viab_list'                   => ['Obras que estão em viabilidade com a empreiteira.', 'viabilidade, obras em viabilidade'],
        'engineers.rejecte_viab'                => ['Viabilidades recusadas que precisam de tratativa.', 'viabilidade rejeitada, viabilidade recusada'],
        'engineers.intern_return'               => ['Obras que voltaram para a Engenharia responder.', 'ri da engenharia, devolucao da engenharia'],
        'engineers.justified_viab'              => ['Aprovar ou recusar a justificativa de viabilidade vencida.', 'justificativa, viabilidade tacita, aprovar justificativa'],
        'engineers.viab_hist'                   => ['Viabilidades já respondidas.', 'viabilidades antigas'],
        'engineers.viabilityreports'            => ['Resumo de viabilidades por empresa e período.', 'relatorio de viabilidade'],
        'engineers.analises.dashboard'          => ['Indicadores da validação de projetos.', 'painel de validacao'],
        'engineers.analises.toAnalise'          => ['Projetos esperando a validação da Engenharia.', 'validar projeto, aprovar projeto'],
        'engineers.analises.inAnalise'          => ['Projetos que estão sendo validados.', 'projeto em validacao'],
        'engineers.analises.analised'           => ['Projetos que a Engenharia já validou.', 'projetos aprovados'],
        'engineers.dashboard.conclusion_inform' => ['Números dos informes de obra.', 'painel de informe, indicadores de informe'],
        'engineers.info.parcial'                => ['Aprovar ou recusar informes parciais.', 'aprovar informe parcial, aprovar parcial'],
        'engineers.hist.parcial'                => ['Informes parciais já avaliados.', 'parciais antigos'],
        'engineers.inform_list'                 => ['Informes de conclusão de obra da sua engenharia.', 'informe final, obras informadas, informe de obra'],
        'engineers.inform_obra'                 => ['Informar a conclusão de uma obra pela Engenharia.', 'informar obra, informar conclusao, novo informe'],
        'engineers.ads.requests'                => ['ADS que a empreiteira pediu, para a Engenharia tratar.', 'lista de ads, ads solicitada, pedido de ads'],
        'engineers.ads.situation'               => ['Em que pé está cada ADS.', 'status da ads, acompanhar ads'],
        'engineers.dfive.waiting'               => ['Notas D5 que esperam solução.', 'd5 pendente, resolver d5'],
        'engineers.pep_alerts'                  => ['Informes parados porque o PEP não tem saldo.', 'pep sem saldo, orcamento estourado, saldo do pep'],
        'engineers.cancellations.index'         => ['Aprovar ou recusar pedidos de cancelamento.', 'aprovar cancelamento'],
        'engineers.cancellations.history'       => ['Cancelamentos que a Engenharia já avaliou.', 'cancelamentos aprovados'],
        'engineers.cancellations.regional'      => ['Notas da regional que estão sendo canceladas.', 'cancelamentos da regional'],
        'btzero.main'                           => ['Resumo dos informes de patrimônio SMC.', 'smc, bt zero, patrimonio'],
        'btzero.btzeroReport'                   => ['Informar o patrimônio SMC instalado.', 'lancar smc, informar ramal, bt zero'],
        'btzero.smcRejecteds'                   => ['Informes SMC recusados, para corrigir.', 'smc rejeitado, bt zero'],
        'btzero.histInform'                     => ['Patrimônios SMC já informados.', 'historico smc, bt zero'],

        // ---------- Responsável
        'responsible.viab_list'       => ['Obras da sua empresa que estão em viabilidade.', 'viabilidade'],
        'responsible.rejecte_viab'    => ['Viabilidades recusadas que precisam de tratativa.', 'viabilidade rejeitada'],
        'responsible.intern_return'   => ['Obras que voltaram para o Responsável responder.', 'ri do responsavel'],
        'responsible.justified_viab'  => ['Avaliar a justificativa de viabilidade vencida.', 'justificativa, viabilidade tacita'],
        'responsible.viab_hist'       => ['Viabilidades já respondidas.', 'viabilidades antigas'],
        'responsible.approve_list'    => ['Projetos esperando a validação do Responsável.', 'validar projeto, aprovar projeto'],
        'responsible.approve_control' => ['Projetos que estão sendo validados.', 'projeto em validacao'],
        'responsible.approve_hist'    => ['Projetos que o Responsável já validou.', 'projetos aprovados'],
        'responsible.partial_hist'    => ['Informes parciais já enviados.', 'parciais antigos'],
        'responsible.inform_list'     => ['Informes de conclusão de obra.', 'informe final, obras informadas'],
        'responsible.inform_obra'     => ['Informar a conclusão de uma obra.', 'informar obra, informar conclusao, novo informe'],
        'responsible.ads.requests'    => ['ADS que a empreiteira pediu.', 'lista de ads, ads solicitada, pedido de ads'],
        'responsible.dfive.waiting'   => ['Notas D5 que esperam solução.', 'd5 pendente, resolver d5'],

        // ---------- Jurídico
        'legal.queue'             => ['Demandas jurídicas que ninguém assumiu ainda.', 'juridico, processo juridico, fila do juridico, demanda juridica'],
        'legal.triage'            => ['Demandas jurídicas que estão com você.', 'minhas demandas juridicas'],
        'legal.subdemand.monitor' => ['Prazos e situação das subdemandas.', 'subdemanda, acompanhar subdemanda'],
        'legal.field.queue'       => ['Tarefas do Jurídico para você responder.', 'responder demanda juridica, minhas tarefas juridicas'],
        'legal.dashboard'         => ['Indicadores do Jurídico.', 'painel do juridico'],
        'legal.cases'             => ['Achar um caso por processo, nota ou parte.', 'processo juridico, procurar processo, numero do processo'],
        'legal.reports'           => ['Relatórios das demandas jurídicas.', 'relatorio do juridico'],

        // ---------- Consultas
        'reports.search'                => ['Ver tudo de uma nota ou OV: onde está, com quem e o histórico.', 'nota, ov, obra, ver nota, procurar nota, pesquisar nota, buscar ov, onde esta a nota, situacao da nota, historico da nota, consultar obra'],
        'reports.consulta_d5'           => ['Achar uma nota D5 e ver a situação dela.', 'procurar d5, buscar d5, pesquisar d5'],
        'reports.advancedsearch'        => ['Cruzar vários critérios para achar notas e exportar.', 'filtro avancado, pesquisa avancada'],
        'reports.workreport'            => ['Todas as obras informadas, com busca e exportação.', 'informe de obra, lista de informes, informe de conclusao'],
        'reports.rejecetedWorkreport'   => ['Informes de obra recusados e o motivo.', 'informe recusado, informe devolvido'],
        'reports.historicRejectReports' => ['Todas as recusas de informe, mesmo as já corrigidas.', 'recusas antigas de informe'],
        'ads.dashboard'                 => ['Todas as ADS pedidas e entregues, de todas as áreas.', 'lista de ads, ads, pedido de ads, consultar ads, ads entregue'],
        'reports.equipments'            => ['Equipamentos que a empreiteira declarou na obra.', 'transformador, poste, material declarado, numero de serie'],
        'reports.lookatnotes'           => ['Em que pé está a contratação de uma obra.', 'status de contratacao, obra contratada'],

        // ---------- Relatórios
        'reports.team_panel'               => ['Produção e pendências da sua equipe.', 'minha equipe, producao da equipe, painel da gerencia'],
        'reports.general_sicode'           => ['Relatório com todas as notas e a fase de cada uma.', 'relatorio geral, base completa, planilha geral'],
        'reports.ov_status'                => ['Há quanto tempo cada OV está no status atual.', 'tempo no status, ov parada'],
        'reports.productions'              => ['O que cada pessoa produziu no período.', 'produtividade, producao por usuario'],
        'reports.project_deadlines'        => ['Cumprimento do prazo dos projetos.', 'aderencia de prazo, tmep, prazo do projeto'],
        'reports.viabilities'              => ['Viabilidades por empresa, situação e prazo.', 'viabilidade por empreiteira'],
        'reports.project_review_dashboard' => ['Indicadores das análises de projeto.', 'painel da analise de projeto'],
        'reports.project_review_history'   => ['Lista das análises de projeto feitas.', 'historico da analise de projeto'],
        'reports.five_notes'               => ['Notas D5 por período, situação e empresa, com Excel.', 'planilha de d5, lista de d5'],
        'reports.post_work_process'        => ['Tempo de cada etapa depois da obra pronta, até o pagamento.', 'pos obra, processo de medicao, tempo de medicao'],
        'reports.return_intern'            => ['RIs abertos em todas as atividades.', 'ri aberto, relatorio de ri'],
        'reports.return_intern_dashboard'  => ['Indicadores dos retornos internos antigos.', 'historico de ri, numeros de ri'],
        'reports.return_intern_list'       => ['Lista dos retornos internos antigos.', 'planilha de ri'],
        'reports.return_work_reports'      => ['Informes recusados e reenviados, para a gestão.', 'returnwork, informe recusado, retrabalho de informe'],
        'reports.cancellations_dashboard'  => ['Indicadores de cancelamento.', 'numeros de cancelamento, painel de cancelamento'],
        'reports.cancellations_list'       => ['Todos os cancelamentos, com exportação.', 'planilha de cancelamento'],
        'reports.complaints_mede'          => ['Reclamações por período, com exportação.', 'planilha de reclamacao'],
        'reports.informe_ads_tacita'       => ['Obras informadas sem a entrega da ADS no prazo.', 'ads tacita, ads vencida, ads nao entregue'],
        'internal_returns.panel'           => ['Números do RI em todas as atividades.', 'dashboard de ri, indicadores de ri'],
        'internal_returns.pool_dispatch'   => ['RIs abertos de todas as atividades que você despacha.', 'todos os ri, fila de ri'],

        // ---------- Parceira
        'partner.main.viability'          => ['Resumo do que a sua empresa tem a fazer.', 'inicio da parceira, painel da empreiteira'],
        'partner.todo.viability'          => ['Obras para a sua empresa responder a viabilidade.', 'responder viabilidade, fazer viabilidade'],
        'partner.rejected.viability'      => ['Viabilidades recusadas em tratativa.', 'viabilidade rejeitada'],
        'partner.tacit.viability'         => ['Viabilidades vencidas que precisam de justificativa.', 'justificar viabilidade, viabilidade vencida'],
        'partner.hist.viability'          => ['Viabilidades que a sua empresa já respondeu.', 'viabilidades antigas, checklist de viabilidade'],
        'partner.report.workreport'       => ['Informar que uma obra terminou.', 'informar obra, informe final, obra pronta, novo informe'],
        'partner.report.rejectedWorked'   => ['Informes recusados, para corrigir e reenviar.', 'reinformar, corrigir informe, informe recusado'],
        'partner.report.sendAdsForm'      => ['Enviar a ADS de uma obra.', 'enviar ads, anexar ads'],
        'partner.ads.requests'            => ['Pedir ADS e acompanhar os pedidos.', 'solicitar ads, pedir ads, lista de ads'],
        'partner.report.workedlist'       => ['Obras que a sua empresa já informou.', 'informes enviados, obras informadas'],
        'partner.declared.equipment'      => ['Equipamentos que a sua empresa declarou.', 'transformador, poste, material declarado'],
        'partner.report.partial'          => ['Informar uma parte da obra já pronta.', 'informe parcial, obra parcial'],
        'partner.report.partiallist'      => ['Informes parciais que a sua empresa enviou.', 'parciais enviados'],
        'engineers.payment_letters'       => ['Cartas de pagamento das parceiras: situação, termo assinado e download.', 'carta de pagamento, carta retida, termo de recebimento, baixar cartas em massa'],
        'partner.payment_letters.final'   => ['Baixar a carta de pagamento das medições finais.', 'carta de pagamento, carta de liberacao, carta do informe final, baixar carta'],
        'partner.payment_letters.partial' => ['Baixar a carta de pagamento das parciais pagas.', 'carta de pagamento da parcial, carta parcial, baixar carta'],
        'protests.partner.main'           => ['Reclamações para a sua empresa responder.', 'responder reclamacao'],
        'protests.partner.history'        => ['Reclamações que a sua empresa já respondeu.', 'reclamacoes respondidas'],
        'partner.note_d5.list'            => ['Notas D5 para a sua empresa resolver.', 'd5 pendente, resolver d5'],
        'partner.note_d5.returned'        => ['Notas D5 recusadas, para corrigir.', 'd5 recusada, d5 rejeitada'],
        'partner.note_d5.historic'        => ['Notas D5 que a sua empresa já resolveu.', 'd5 resolvida'],
        'partner.closure.issues'          => ['Pendências do Encerramento para a sua empresa.', 'pendencia de encerramento, liberar deposito'],
        'partner.closure.history'         => ['Pendências do Encerramento já resolvidas.', 'pendencias resolvidas'],
        'partner.admin.users'             => ['Usuários da sua empresa: criar, editar e redefinir senha.', 'criar usuario, senha, acesso'],
        'partner.admin.audit'             => ['O que foi alterado nos usuários da sua empresa.', 'log da parceira'],

        // ---------- Programação de obras (docs/programacao/README.md)
        'work_schedule.pending'       => ['Obras contratadas e liberadas que ainda não têm data: enviar à parceira ou programar.', 'programacao, programar obra, carteira, sem programacao, sem data, agendar obra, enviar a parceira'],
        'work_schedule.sent'          => ['Obras enviadas à parceira: aprovar datas, confirmar a execução e cobrar retorno.', 'aprovar data, proposta da parceira, execucao informada, sem retorno, aguardando informe, programadas'],
        'work_schedule.members'       => ['Quem programa e quem acompanha cada regional.', 'programadores, responsaveis da programacao, cobertura das regionais'],
        'partner.work_schedule.index' => ['Obras que o programador enviou à sua empresa: propor datas e informar a execução.', 'programacao, propor data, informar execucao, obras para programar'],

        // ---------- Administração
        'admin.user.list'                      => ['Criar, editar e bloquear usuários, e redefinir senha.', 'criar usuario, novo usuario, permissao, acesso, senha, bloquear usuario'],
        'admin.user.hierarchy'                 => ['Quem responde a quem.', 'organograma, gestor, equipe'],
        'admin.company.list'                   => ['Empresas parceiras, unidades, contratos e atividades liberadas.', 'empreiteira, cadastrar empresa, nova empresa, contrato da empreiteira, contratos das empresas, contrato vencido, filial'],
        'admin.category.main'                  => ['Todas as categorias, motivos e conclusões do sistema.', 'catalogo, motivo, subcategoria, conclusao, categoria de ri'],
        'admin.control.d5'                     => ['Corrigir dados de uma nota D5.', 'editar d5, corrigir d5'],
        'admin.control.viability'              => ['Corrigir dados de uma viabilidade.', 'editar viabilidade'],
        'admin.control.notes'                  => ['Corrigir dados de uma nota.', 'editar nota, corrigir nota'],
        'admin.control.workreports'            => ['Corrigir ou remover um informe de obra.', 'editar informe, remover informe'],
        'admin.control.partials'               => ['Corrigir ou remover um informe parcial.', 'editar parcial'],
        'admin.audits.notes'                   => ['Quem alterou uma nota, o quê e quando.', 'log da nota, quem mexeu, auditoria'],
        'config.services'                      => ['Cadastro das atividades do sistema.', 'configurar atividade'],
        'config.self_assign_rules'             => ['Em quais atividades o usuário pode assumir obras sozinho.', 'auto atribuicao, assumir'],
        'config.internal_return_rules'         => ['Quais atividades pedem e recebem RI, e os prazos.', 'configurar ri, prazo de ri'],
        'config.wall.index'                    => ['Montar as telas do Wall.', 'configurar wall, tv, painel de tv'],
        'reports.wall.production_v2'           => ['Abrir o Wall em tela cheia.', 'tv, tela cheia, monitoramento'],
        'config.acceptance_terms'              => ['Texto que a parceira aceita ao informar a obra.', 'termo, aceite'],
        'config.partner_dashboard_legal_notes' => ['Avisos que aparecem no painel da parceira.', 'aviso da parceira'],
        'config.analysis_closure_rules'        => ['Regras para encerrar uma análise.', 'regra de analise'],
        'config.post_work_process_rules'       => ['Prazo de cada etapa depois da obra pronta.', 'prazo pos obra, prazo de medicao'],
        'config.ads_request_recipients'        => ['Quem recebe o e-mail dos pedidos de ADS.', 'email de ads, destinatario de ads'],
        'admin.control.ads_requests'           => ['Ver se os pedidos de ADS foram enviados.', 'ads com erro, envio de ads'],
        'config.holiday_calendar'              => ['Feriados que contam no cálculo dos prazos.', 'feriado, dia util'],
        'config.system.api_tokens'             => ['Chaves de acesso da API.', 'token, integracao'],
        'config.system.status'                 => ['Se o servidor e os serviços estão no ar.', 'servidor, saude do sistema, sistema lento'],
        'config.system.technologies'           => ['Versões do PHP, do Laravel e dos componentes do sistema.', 'versao, tecnologias, php, laravel'],
        'monitor.services'                     => ['O que cada usuário está produzindo agora.', 'monitorar producao, quem esta trabalhando'],
        'config.system.history'                => ['Rotinas que já rodaram e o resultado.', 'rotinas, execucao'],
        'config.system.jobs_view'              => ['Fila de tarefas em segundo plano.', 'fila, exportacao travada'],
        'config.system.schedule'               => ['Rotinas agendadas e os horários.', 'agendamento, cron'],
        'config.system.maintenance'            => ['Avisar todos, por perfil, ou tirar o sistema do ar numa manutenção programada.', 'manutencao, manutencao programada, tirar do ar, down, aviso de manutencao, parada programada, aviso do sistema, comunicado, recado, novo endereco, avisar usuarios, mudanca de endereco'],
        'config.system.sqlsrv_health'          => ['Se a sincronização com os bancos externos está funcionando.', 'sincronizacao, atualizacao do banco'],
        'files.main'                           => ['Achar, baixar e enviar arquivos das obras.', 'anexos, foto, baixar arquivo, documentos'],
    ];

    /** rota => [nome, caminho, ícone, frase, apelidos, permissão (gate) ou null = qualquer usuário da EDP, "*" = também só-parceira]. */
    public const EXTRA = [
        'home'                           => ['Meu painel', 'Início', 'ri-home-4-line', 'A sua página inicial, com a sua produção e pendências.', 'inicio, home, pagina inicial, meus numeros', null],
        'profile'                        => ['Meu perfil', 'Conta', 'ri-user-line', 'Seus dados, foto e senha.', 'minha conta, meus dados, trocar senha, mudar foto', null],
        'protests.dispatch.per_user'     => ['Reclamações por usuário', 'Reclamações · Despacho', 'ri-team-line', 'Quantas reclamações estão com cada pessoa.', 'carga de reclamacao, quem esta com reclamacao', 'can_dispatch'],
        'protests.dispatch.config_users' => ['Usuários das reclamações', 'Reclamações · Despacho', 'ri-user-settings-line', 'Quem pode receber reclamações.', 'configurar usuarios de reclamacao', 'can_dispatch'],
        'protests.common.overview'       => ['Consulta de reclamações', 'Reclamações', 'ri-search-eye-line', 'Achar uma reclamação e ver a situação dela.', 'procurar reclamacao, buscar reclamacao', null],
        'closure.overview'               => ['Visão geral do Encerramento', 'Gestão · Encerramento', 'ri-dashboard-3-line', 'Situação das Ordens no ciclo de encerramento.', 'painel do encerramento, ciclo de encerramento', 'closure.manager'],
        'closure.meta'                   => ['Meta do Encerramento', 'Gestão · Encerramento', 'ri-focus-3-line', 'A meta do mês e quanto falta.', 'meta do mes, meta de encerramento', 'closure.manager'],
        'closure.passive'                => ['Passivo do Encerramento', 'Gestão · Encerramento', 'ri-archive-line', 'Ordens antigas que ainda não foram encerradas.', 'passivo, ordens antigas', 'closure.manager'],
        'monitor.analises'               => ['Monitor das análises', 'Monitoramento · Relatórios', 'ri-pulse-line', 'Atividade das análises agora.', 'monitorar analise', 'management'],
        'monitor.inconsistency'          => ['Inconsistências', 'Monitoramento · Relatórios', 'ri-error-warning-line', 'Notas com dados que não batem.', 'erro de dados, dados inconsistentes', 'management'],
        'monitor.logsupdate'             => ['Atualizações do banco', 'Monitoramento · Relatórios', 'ri-database-2-line', 'Quando os dados foram atualizados pela última vez.', 'ultima atualizacao, dados desatualizados', 'management'],
        'system.main'                    => ['Comandos do sistema', 'Sistema · Administração', 'ri-terminal-box-line', 'Rodar rotinas do sistema à mão.', 'rodar comando, artisan', 'superadm'],
        'partner.search.notes'           => ['Consulta de notas', 'Portal da parceira', 'ri-search-eye-line', 'Achar uma nota da sua empresa.', 'procurar nota, buscar obra', '*'],
    ];

    /** Como o pessoal chama a atividade quando não é pelo nome do cadastro (pasta da atividade => apelidos). O nome do cadastro já vale. */
    public const ACTIVITIES = [
        'pagamento'     => 'medição, pagamento',
        'oexterno'      => 'órgão externo, entidade externa',
        'analises_inc'  => 'incorporação',
        'fluxo_reverso' => 'reverso',
        'encerramento'  => 'encerrar ordem',
    ];

    /** Telas que só existem na atividade que tem a view: nas outras o menu mostra o item, mas a rota responde 403. */
    public const PER_ACTIVITY_VIEW = [
        'dispatch.dashboard'    => 'dispatchs.%s.dashboard',
        'dispatch.deposits'     => 'dispatchs.%s.deposits',
        'services.main'         => 'services.%s.main',
        'services.historic'     => 'services.%s.historic',
        'services.ads.requests' => 'services.%s.ads_requests',
    ];

    /** Porta de entrada da atividade: quem digita só o nome dela cai aqui. */
    public const ACTIVITY_DOORS = ['services.main', 'dispatch.main', 'construction.main'];

    /**
     * Funcionalidades: [nome, frase, apelidos, telas, atividades (pastas) ou null = todas]. `telas` são rotas do índice; a ação aparece
     * uma vez por tela a que a pessoa tem acesso, e leva até ela.
     */
    public const ACTIONS = [
        'despachar'             => ['Despachar uma obra', 'Marque a obra na lista e escolha quem vai fazer. Vale para várias de uma vez.', 'atribuir obra, mandar obra para alguem, distribuir obra, despachar em lote, designar', ['dispatch.main'], null],
        'reatribuir'            => ['Trocar o responsável de uma obra', 'No controle, reatribua a obra ou tire da pessoa.', 'reatribuir, desatribuir, remover despacho, tirar obra do usuario, mudar responsavel', ['dispatch.stack'], null],
        'priorizar'             => ['Marcar obra como prioridade', 'No controle, selecione as obras e use Priorizar.', 'priorizar, urgente, prioridade, remover prioridade', ['dispatch.stack'], ['analises', 'analises_pre', 'desenho', 'fluxo_reverso', 'levantamento', 'comissionamento', 'fiscalizacao', 'publicacao', 'pagamento']],
        'assumir'               => ['Assumir uma obra', 'Pegue para você uma obra que está sem dono.', 'assumir obra, pegar obra, auto atribuir, autoatribuicao', ['services.main'], ['cadastro', 'analises', 'analises_pre', 'analises_inc', 'fluxo_reverso', 'pagamento']],
        'transferir'            => ['Transferir uma obra', 'Passe para outra pessoa uma obra que está com você.', 'transferir obra, passar obra, mandar para colega, vou sair de ferias', ['services.accompany', 'services.transfers'], null],
        'transferir-lista'      => ['Transferir uma obra', 'Passe para outra pessoa uma obra que está com você.', 'transferir obra, passar obra, mandar para colega, vou sair de ferias', ['services.main'], ['desenho', 'levantamento', 'comissionamento', 'fiscalizacao']],
        'pausar'                => ['Pausar ou encerrar uma obra', 'Abra a obra que está com você: as duas ações ficam no formulário dela.', 'pausar, encerrar obra, finalizar obra, concluir obra, fechar obra', ['services.accompany'], null],
        'ads-comparar'          => ['Comparar a ADS da parceira com a do fiscal', 'Na lista da Medição, use Comparar ADS na linha do informe final.', 'comparar ads, diferenca da ads, conferir ads, materiais da ads, excel da ads, processar ads', ['services.accompany'], ['pagamento']],
        'ads-entregar'          => ['Entregar a planilha da ADS ao encerrar', 'No informe final aceito, suba a planilha. Parceira reenviou: envie outra ou Vale a mesma.', 'subir ads, entregar ads, vale a mesma, corrigir ads, ads corrigida, planilha do fiscal', ['services.main'], ['fiscalizacao']],
        'obras-d5'              => ['Ver as pendências D5 das obras informadas', 'Cartão Pendências D5 filtra as obras; o selo abre a linha do tempo do fiscal.', 'pendencia d5, d5 aberta, d5 liberada, d5 realizada, conclusao do fiscal, historico do fiscal, pendencias da obra', ['partner.report.workedlist'], null],
        'cartas-lote'           => ['Associar cartas de pagamento em lote', 'Em Cartas em lote, suba ORDEM - CENTRO - NOTA/OV; o resumo mostra as que falharam.', 'cartas em lote, varias cartas, subir cartas, associar cartas, carta em massa, lote de cartas', ['services.accompany'], ['pagamento']],
        'carta-pagamento'       => ['Anexar a carta de pagamento', 'Ao encerrar a medição, anexe a carta ou diga por que não há. Com D5, ela fica retida.', 'carta de pagamento, anexar carta, sem carta, reter carta, liberar carta', ['services.accompany'], ['pagamento']],
        'pausar-lista'          => ['Pausar ou encerrar uma obra', 'Abra a obra que está com você: as duas ações ficam no formulário dela.', 'pausar, encerrar obra, finalizar obra, concluir obra, fechar obra', ['services.main'], ['desenho', 'levantamento', 'comissionamento', 'fiscalizacao', 'oexterno']],
        'associar-dd'           => ['Associar DD às notas', 'Relacione o número do DD às notas na lista do despacho.', 'numero de dd, dd, vincular dd', ['dispatch.main'], ['fiscalizacao', 'levantamento']],
        'buscar-varias'         => ['Buscar várias notas de uma vez', 'Cole uma lista de notas no botão ao lado da busca.', 'colar notas, busca em massa, lista de notas, busca multipla', ['dispatch.main', 'dispatch.stack'], ['analises', 'analises_pre', 'desenho', 'levantamento', 'fiscalizacao', 'pagamento']],
        'importar-deposito'     => ['Importar o calendário de depósitos', 'Suba a planilha com as datas de depósito.', 'planilha de deposito, subir calendario', ['dispatch.deposits'], null],
        'ri-validar'            => ['Validar ou devolver um RI', 'Quando o RI voltar, confira a entrega e valide ou devolva.', 'aceitar ri, aprovar ri, recusar ri', ['services.internal_returns.requested'], null],
        'contratar-obra'        => ['Contratar obras', 'Marque as obras aptas e use Contratar selecionadas.', 'contratar em lote, concluir contratacao, recontratar, trocar empreiteira', ['construction.accompany'], null],
        'obra-viabilidade'      => ['Enviar uma obra para a viabilidade', 'Marque a obra na lista e escolha a empreiteira.', 'mandar para viabilidade, viabilizar obra', ['construction.main', 'construction.waiting'], null],
        'ri-contratacao'        => ['Pedir a correção de uma obra (RI)', 'Marque a obra na Lista de Contratação e use Retorno interno.', 'abrir ri na contratacao, devolver projeto, corrigir projeto', ['construction.main'], null],
        'ri-atualizar'          => ['Atualizar o pedido de um RI', 'Enquanto o RI não for entregue, acrescente o que mudou.', 'complementar ri, mudar pedido do ri, corrigir pedido de ri', ['construction.waiting', 'services.internal_returns.requested'], null],
        'linha-do-tempo'        => ['Ver a linha do tempo de uma obra', 'Na consulta da Contratação, use Histórico na linha da obra.', 'historia da obra, historico da obra, o que aconteceu com a obra', ['construction.lookatnotes', 'reports.lookatnotes'], null],
        'trocar-senha'          => ['Trocar a minha senha', 'No seu perfil.', 'mudar senha, alterar senha, esqueci a senha, nova senha', ['profile'], null],
        'trocar-foto'           => ['Trocar a minha foto', 'No seu perfil.', 'mudar foto, avatar, imagem do perfil', ['profile'], null],
        'novo-usuario'          => ['Criar um usuário', 'O sistema avisa se a pessoa já existe e reativa em vez de duplicar.', 'cadastrar usuario, adicionar usuario, novo acesso, reativar usuario, usuario duplicado', ['admin.user.list'], null],
        'novo-usuario-parceira' => ['Criar um usuário', 'Use Novo usuário na lista da sua empresa.', 'cadastrar usuario, adicionar usuario, novo acesso', ['partner.admin.users'], null],
        'novo-contrato'         => ['Cadastrar ou renovar um contrato', 'Em Empresas, abra o menu de três pontos da empresa e use Contratos e atividades.', 'novo contrato, renovar contrato, editar contrato, liberar atividade para empresa, validade do contrato', ['admin.company.list'], null],
        'copiar-acesso'         => ['Mandar o acesso para um usuário', 'Nos três pontos da linha, use Copiar acesso e cole no Teams.', 'copiar acesso, enviar login, mandar senha, dados de acesso', ['admin.user.list'], null],
        'senhas-pendentes'      => ['Senhas de quem ainda não trocou', 'Na lista de usuários, gere e baixe as senhas temporárias de quem ainda não entrou.', 'exportar senhas, lista de senhas, senha em massa, usuarios que nao acessaram, senha temporaria', ['admin.user.list'], null],
        'redefinir-senha'       => ['Redefinir a senha de um usuário', 'Abra o usuário na lista e redefina a senha.', 'resetar senha, usuario sem acesso, esqueceu a senha', ['admin.user.list', 'partner.admin.users'], null],
        'ver-como'              => ['Ver o sistema como outro usuário', 'Na lista de usuários, entre na visão da pessoa.', 'impersonar, entrar como, visao de outro usuario', ['admin.user.list'], null],
        'reinformar'            => ['Corrigir e reenviar um informe', 'Abra o informe recusado, corrija e envie de novo.', 'reinformar obra, reenviar informe', ['partner.report.rejectedWorked'], null],
    ];

    /** Rotas fora da busca. Chave = nome ou prefixo terminado em "*". */
    public const OUT = [
        'admin.company.contracts_list'      => 'Endereço antigo: leva a Empresas e contratos',
        'work_schedule.index'               => 'Endereço do topo: leva a Sem programação', 'work_schedule.find' => 'Busca da obra dentro da Programação', 'work_schedule.work' => 'Detalhe de um registro', 'partner.work_schedule.work' => 'Detalhe de um registro',
        'login*'                            => 'Acesso ao sistema', 'register' => 'Acesso ao sistema', 'password.*' => 'Acesso ao sistema', 'csrf_token' => 'Técnica', 'pending_alert.*' => 'Aviso que abre sozinho', 'maintenance_banner' => 'Consulta do aviso de manutenção', 'impersonate' => 'Ação da lista de usuários', 'stopImpersonating' => 'Ação do topo',
        'pdf.*'                             => 'Documento de uma obra', 'protests.print' => 'Documento de uma reclamação', 'exports.download' => 'Baixar arquivo', 'files.*' => 'Baixar ou ver um arquivo', 'engineers.payment_letters.preview' => 'Ver um arquivo (carta assinada)',
        '*.show'                            => 'Detalhe de um registro', '*.detail' => 'Detalhe de um registro', '*.view' => 'Detalhe de um registro', '*.view_only' => 'Detalhe de um registro', '*.view_controller' => 'Detalhe de um registro',
        '*.production'                      => 'Formulário de uma obra', 'construction.responser.main' => 'Formulário de uma obra', 'services.protocolNote' => 'Formulário de uma obra', 'forms.viability' => 'Formulário de uma obra', 'partner.report.reinformWorkreport' => 'Formulário de um informe',
        'partner.admin.users.*'             => 'Formulário da lista de usuários', 'services.uncancellations.create' => 'Formulário da lista de descancelamento', 'services.cancellations.ongoing.bulk' => 'Formulário da lista de cancelamento',
        'quality.index'                     => 'Redireciona para a tela do papel', 'quality.process*' => 'Detalhe de um projeto', 'quality.n1' => 'Entra por aba', 'quality.n2' => 'Entra por aba', 'quality.queue' => 'Entra por fila',
        'legal.file.show'                   => 'Arquivo', 'legal.external.*' => 'Link externo', 'legal.field.response' => 'Formulário de uma tarefa', 'protests.common.note' => 'Detalhe de uma nota',
        'engineers.'                        => 'Endereço antigo', 'engineers.informes' => 'Endereço antigo', 'engineers.parciais' => 'Endereço antigo', 'engineers.d5' => 'Endereço antigo', 'engineers.validation' => 'Endereço antigo', 'engineers.viability' => 'Endereço antigo', 'engineers.viability_waiting' => 'Endereço antigo',
        'responsible.main'                  => 'Endereço antigo', 'responsible.informes' => 'Endereço antigo', 'responsible.parciais' => 'Endereço antigo', 'responsible.d5' => 'Endereço antigo', 'responsible.validation' => 'Endereço antigo', 'responsible.viability' => 'Endereço antigo', 'responsible.viability_waiting' => 'Endereço antigo',
        'closure.work*'                     => 'Endereço antigo', 'closure.dispatch*' => 'Endereço antigo', 'reports.ads_solicitadas' => 'Endereço antigo', 'services.closure_inbox' => 'Endereço antigo', 'construction.returned' => 'Endereço antigo', 'partner.search.notes.legacy' => 'Endereço antigo', 'admin.cancellation_categories.main' => 'Substituída por Categorias e motivos',
        'reports.wall.*'                    => 'Wall: abre pelo item do menu', 'wall.v1.*' => 'Wall antigo', 'system.artisan.status' => 'Técnica', 'admin.user.hierarchy.nodes' => 'Técnica', 'tests*' => 'Teste',
        'internal_returns.mine'             => 'Cada atividade tem a sua tela (Meus RIs)', 'internal_returns.pool' => 'Cada atividade tem a sua tela (Meus RIs)',
        'company'                           => 'Substituída pela Home', 'config.main' => 'Capa das configurações: cada item já está na busca',
        'dispatch.partner.stack'            => 'Controle de quem despacha por contrato: abre pela lista', 'dispatch.stack2' => 'Visão alternativa do controle', 'dispatch.mapinfo' => 'Mapa aberto pela lista do Levantamento',
        'protests.dispatch_btzero.per_user' => 'Igual à de Reclamações por usuário', 'protests.dispatch_btzero.config_users' => 'Igual à de Usuários das reclamações',
        'services.protests.*'               => 'Substituída por Reclamações', 'services.internal_returns.panel' => 'Painel do RI aberto de dentro da atividade', 'screens.*' => 'A própria busca',
    ];

    /** @return array{0: string, 1: string}|null frase e apelidos */
    public static function describe(string $route, ?string $param = null): ?array
    {
        return ($param !== null ? self::SCREENS[$route . ':' . $param] ?? null : null) ?? self::SCREENS[$route] ?? null;
    }

    public static function outReason(string $route): ?string
    {
        foreach (self::OUT as $pattern => $reason) {
            if ($pattern === $route || (str_contains($pattern, '*') && \Illuminate\Support\Str::is($pattern, $route))) {
                return $reason;
            }
        }

        return null;
    }
}
