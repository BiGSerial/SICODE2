<?php

namespace App\Support\Tours;

/**
 * Tutoriais do sistema (docs/TOURS.md). Todo recurso novo entra aqui: uma entrada, `data-tour="…"` nos elementos da tela e, se a tela tiver
 * lista ou formulário, a simulação em resources/views/tours/<chave>.blade.php.
 *
 * - Passo cujo elemento não está na tela vem da simulação (obra fictícia, nada é gravado); se também não estiver lá, é pulado. Sem nenhum
 *   passo o tutorial não aparece. Por isso um só serve a vários perfis.
 * - `demo.*` = passo que só existe na simulação (formulário, encerramento). `needs` = só vale se essa âncora existir na página.
 * - Os itens do menu lateral já têm âncora: `nav.<chave do item>`.
 * - `rule` = a restrição do passo (o que é obrigatório, quem pode, quando o botão não aparece). Só regra que existe no código.
 * - Toda janela começa por um passo com ela inteira, dizendo o que é: `intro:` no modal, `intro` da <x-tour.scene> na simulação.
 * - `modal:` = tutorial de um modal: abre quando ele abre e só olha dentro dele. Modal global usa a rota '*'.
 * - Vários na mesma rota: todos na lista do "?"; abre sozinho o primeiro que o usuário não viu, um por página.
 */
class TourRegistry
{
    /** Temas da lista, na ordem em que os tutoriais aparecem em all(). */
    public const TOPIC_RI = 'Retorno interno';

    public const TOPIC_CLOSURE = 'Encerramento';

    public const TOPIC_HIRING = 'Contratação';

    public const TOPIC_USERS = 'Usuários';

    public const TOPIC_COMPANIES = 'Empresas e contratos';

    public const TOPIC_PAYMENT = 'Medição e pagamento';

    public const TOPIC_ENGINEERING = 'Engenharia e viabilidade';

    public const TOPIC_HELP = 'Em todas as telas';

    public const TOPIC_SCHEDULE = 'Programação de obras';

    /** Administração do sistema (manutenção programada). */
    public const TOPIC_SYSTEM = 'Sistema';

    /** Tutorial do próprio "?": em todas as telas, abre em seguida ao primeiro tutorial da pessoa (resources/js/tours). */
    public const HELP = 'tutoriais';

    /** @return list<Tour> */
    public function all(): array
    {
        return [
            new Tour('ri-menu', self::TOPIC_RI, 'Retorno interno no menu', 'Onde ficam os RIs que chegam e os que você pediu.', ['services.main', 'services.accompany', 'dispatch.main', 'dispatch.stack'], '2027-02-28', [
                ['anchor' => 'nav.meus-ris', 'title' => 'Meus RIs', 'text' => 'Quando outra atividade devolve uma obra para você corrigir, ela chega aqui, separada da sua lista. RI tem prioridade e prazo curto.'],
                ['anchor' => 'nav.ris-solicitados', 'title' => 'RIs solicitados', 'text' => 'O que você devolveu a outras atividades: com quem está, há quanto tempo e o que já voltou para você validar.'],
                ['anchor' => 'nav.return', 'title' => 'RIs que chegam à atividade', 'text' => 'Aqui você atribui a um usuário, troca o responsável ou cancela.'],
                ['anchor' => 'nav.return-asked', 'title' => 'RIs pedidos pela atividade', 'text' => 'Tudo o que a sua atividade devolveu para outras, para você acompanhar em um só lugar.'],
                ['anchor' => 'nav.enc-acomp', 'title' => 'Obras do Encerramento', 'text' => 'Mostra as obras do Encerramento que dependem da sua atividade. Você pode despachar uma para adiantar o trabalho.'],
            ]),

            new Tour('ri-abrir', self::TOPIC_RI, 'Como abrir um RI', 'Devolva uma obra para outra atividade corrigir.', ['services.accompany'], '2027-02-28', [
                ['anchor' => 'ri.abrir', 'title' => 'Abrir RI', 'text' => 'Precisa que outra atividade corrija algo? Abra o RI na linha da obra.', 'side' => 'left', 'needs' => 'nav.ris-solicitados', 'rule' => 'O botão só aparece na obra que está com você, e se a sua atividade puder pedir RI.'],
                ['anchor' => 'demo.abrir-form', 'title' => 'Diga o que corrigir', 'text' => 'Escolha a atividade, a categoria e descreva o problema. Pode preencher à vontade: é só um exemplo.', 'needs' => 'nav.ris-solicitados', 'rule' => 'Tudo é obrigatório, menos os anexos. Você não pode ter dois RIs abertos da mesma obra para a mesma atividade.'],
                ['anchor' => 'demo.abrir-fim', 'title' => 'RI enviado', 'text' => 'Você acompanha em "RIs solicitados" e valida quando ele voltar.', 'needs' => 'nav.ris-solicitados', 'rule' => 'A sua atividade fica pausada até você validar a entrega.'],
            ]),

            new Tour('ri-resolver', self::TOPIC_RI, 'Como resolver um RI', 'Do pedido à entrega, com um formulário de exemplo.', ['services.internal_returns'], '2027-02-28', [
                ['anchor' => 'nav.meus-ris', 'title' => 'Seus RIs ficam aqui', 'text' => 'O número ao lado mostra quantos RIs estão com você e há quanto tempo o mais antigo espera.'],
                ['anchor' => 'ri.nota', 'title' => 'Veja o pedido', 'text' => 'Clique no selo da nota para abrir o que foi pedido, conversar com quem pediu e ver o histórico.'],
                ['anchor' => 'ri.acoes', 'title' => 'Comece a resolver', 'text' => 'Use o botão de ação da linha, como nas outras atividades.', 'side' => 'left', 'rule' => 'RI vencido fica registrado como atrasado.'],
                ['anchor' => 'demo.resolver-form', 'title' => 'Diga o que foi feito', 'text' => 'Escolha a conclusão e descreva a correção. Pode preencher à vontade: é só um exemplo.', 'rule' => 'Conclusão e descrição são obrigatórias. Os campos podem mudar conforme a atividade.'],
                ['anchor' => 'demo.resolver-encerrar', 'title' => 'Encerre e entregue', 'text' => 'Ao encerrar, quem pediu é avisado para validar.', 'rule' => 'Depois de entregue, o RI só volta para você se for devolvido.'],
                ['anchor' => 'demo.resolver-fim', 'title' => 'RI entregue', 'text' => 'Se algo ainda faltar, o RI volta para você com o motivo, num novo ciclo.'],
            ]),

            new Tour('ri-meus', self::TOPIC_RI, 'Meus RIs: onde está o trabalho', 'Cada número leva à lista certa.', ['internal_returns.mine'], '2027-06-30', [
                ['anchor' => 'ri.resumo-geral', 'title' => 'Clique no número', 'text' => 'Cada cartão abre a lista dele: para resolver, atrasados, esperando sua validação ou retornos sem ação.', 'rule' => 'A tela abre sozinha na primeira lista que tem algo para você.'],
                ['anchor' => 'ri.fila-despacho', 'title' => 'Fila do seu despacho', 'text' => 'RIs pedidos que esperam alguém despachar. O botão abre a fila de RI da atividade.', 'optional' => true, 'rule' => 'Só para quem despacha a atividade; aparece quando há RI esperando.'],
            ]),

            new Tour('ri-solicitados', self::TOPIC_RI, 'Como acompanhar e validar', 'Veja com quem está o RI e valide a entrega.', ['services.internal_returns.requested'], '2027-02-28', [
                ['anchor' => 'ri.resumo', 'title' => 'O que falta', 'text' => '"Em andamento" ainda está com a outra atividade. "Esperando sua validação" já voltou e depende de você.'],
                ['anchor' => 'ri.nota', 'title' => 'Abra o RI', 'text' => 'Clique no selo da nota para ver o pedido, a conversa e o histórico.'],
                ['anchor' => 'ri.antecipado', 'title' => 'Antecipado', 'text' => 'A outra atividade começou a resolver antes de você pedir. Como a obra agora está com você, é você quem valida.'],
                ['anchor' => 'ri.com-quem', 'title' => 'Com quem está', 'text' => 'O responsável agora e há quanto tempo o RI está parado com ele.', 'side' => 'left'],
                ['anchor' => 'demo.validar-entrega', 'title' => 'Confira a entrega', 'text' => 'Veja o que foi feito e os anexos enviados.'],
                ['anchor' => 'demo.validar-acoes', 'title' => 'Valide ou devolva', 'text' => 'Validar encerra o RI. Devolver manda de volta com o que ainda falta.', 'rule' => 'Só vale depois da entrega. Devolver exige o motivo. Se o prazo de validação vencer, o RI é aceito sozinho.'],
                ['anchor' => 'demo.validar-fim', 'title' => 'RI encerrado', 'text' => 'A sua atividade volta a andar.'],
            ]),

            new Tour('ri-despacho', self::TOPIC_RI, 'Como atribuir um RI', 'Escolha quem da atividade vai resolver.', ['dispatch.d5'], '2027-02-28', [
                ['anchor' => 'ri.sem-atribuicao', 'title' => 'O que ainda não tem dono', 'text' => 'Mostra só os RIs que esperam você escolher quem vai resolver.'],
                ['anchor' => 'ri.nota', 'title' => 'Veja o pedido', 'text' => 'Clique no selo da nota para abrir o pedido, a conversa e o histórico.'],
                ['anchor' => 'ri.atribuir', 'title' => 'Atribua ou cancele', 'text' => 'Para atribuir vários de uma vez, marque as linhas.', 'side' => 'left', 'rule' => 'Cancelar exige o motivo e só vale antes da entrega.'],
                ['anchor' => 'demo.atribuir-form', 'title' => 'Escolha quem resolve', 'text' => 'O RI vai direto para a pilha dessa pessoa, com aviso.', 'rule' => 'Só o despacho da atividade que recebe o RI pode atribuir.'],
                ['anchor' => 'demo.atribuir-fim', 'title' => 'RI atribuído', 'text' => 'Se precisar, você ainda pode trocar o responsável.'],
            ]),

            new Tour('ri-pedidos', self::TOPIC_RI, 'Como controlar os RIs pedidos', 'Acompanhe tudo o que a sua atividade pediu.', ['dispatch.d5.asked'], '2027-02-28', [
                ['anchor' => 'nav.return-asked', 'title' => 'Controle do que foi pedido', 'text' => 'Todos os RIs que a sua atividade pediu, de todos os usuários.', 'rule' => 'Aqui você só acompanha. Quem atribui é o despacho da atividade que recebeu o RI.'],
                ['anchor' => 'ri.sem-atribuicao', 'title' => 'Parados na fila', 'text' => 'Filtra os RIs que a outra atividade ainda não atribuiu a ninguém.'],
                ['anchor' => 'ri.nota', 'title' => 'Abra o detalhe', 'text' => 'Clique no selo da nota para ver o pedido, a conversa e o histórico.'],
                ['anchor' => 'ri.excel', 'title' => 'Leve para o Excel', 'text' => 'Exporta a lista com os filtros da tela. O arquivo chega na sua Central de Notificação.', 'side' => 'bottom'],
            ]),

            new Tour('ri-painel', self::TOPIC_RI, 'Como ler o Painel do RI', 'O que cada bloco de números mostra.', ['services.internal_returns.panel', 'internal_returns.panel'], '2027-02-28', [
                ['anchor' => 'painel.agora', 'title' => 'A situação agora', 'text' => 'RIs abertos, atrasados e parados na fila, sem depender do período.', 'side' => 'bottom', 'rule' => 'O painel é só para a gerência e a administração.'],
                ['anchor' => 'painel.periodo', 'title' => 'O que aconteceu no período', 'text' => 'Muda com as datas e os filtros acima. Retrabalho é a parte devolvida para correção.', 'side' => 'bottom'],
                ['anchor' => 'painel.parados', 'title' => 'Onde estão parados', 'text' => 'Quantos RIs há em cada etapa e há quanto tempo.', 'side' => 'top'],
                ['anchor' => 'painel.voltar', 'title' => 'Volte para a lista', 'text' => 'Leva de volta para os RIs.', 'side' => 'bottom'],
            ]),

            new Tour('encerramento-antecipar', self::TOPIC_CLOSURE, 'Como antecipar uma obra do Encerramento', 'Despache uma obra antes que o Encerramento peça.', ['dispatch.closure_inbox'], '2027-02-28', [
                ['anchor' => 'nav.enc-acomp', 'title' => 'Em acompanhamento', 'text' => 'Obras do Encerramento que estão em um status da sua atividade. Elas saem daqui sozinhas quando o status muda.'],
                ['anchor' => 'enc.status', 'title' => 'Filtre pelo status', 'text' => 'Clique em um cartão para ver só as obras daquele status.', 'side' => 'bottom'],
                ['anchor' => 'enc.antecipar', 'title' => 'Despache para adiantar', 'text' => 'Escolha um usuário da sua atividade para resolver antes que o Encerramento peça.', 'side' => 'left', 'rule' => 'O botão só aparece para o despacho, em obra sem RI aberto na sua atividade, e se ela puder receber RI do Encerramento.'],
                ['anchor' => 'demo.antecipar-form', 'title' => 'Explique o que resolver', 'text' => 'Escolha a empresa, a pessoa e descreva o que precisa ser feito. Ela recebe em "Meus RIs".', 'rule' => 'Todos os campos são obrigatórios. Só aparecem pessoas que atendem a sua atividade.'],
                ['anchor' => 'demo.antecipar-fim', 'title' => 'Obra despachada', 'text' => 'A Ordem não fica travada. Quem a assumir no Encerramento vê o RI e valida a entrega.'],
            ]),

            new Tour('contratacao-lista', self::TOPIC_HIRING, 'Como enviar uma obra para a frente', 'Marque as obras e mande para a viabilidade ou para o retorno interno.', ['construction.main'], '2027-03-31', [
                ['anchor' => 'contr.marcar', 'title' => 'Marque as obras', 'text' => 'Marque uma ou várias. A caixa do topo marca todas as livres da página.', 'side' => 'bottom', 'rule' => 'Obra em viabilidade ou em retorno interno não pode ser marcada.'],
                ['anchor' => 'demo.contr-barra', 'title' => 'Escolha o que fazer', 'text' => 'Com obras marcadas, esta barra aparece embaixo da lista. Daqui a obra vai para a viabilidade ou para o retorno interno (RI).', 'side' => 'top'],
                ['anchor' => 'demo.contr-ri-form', 'title' => 'Peça a correção', 'text' => 'Diga qual atividade resolve, classifique e descreva o problema. Pode preencher à vontade: é só um exemplo.', 'rule' => 'Tudo é obrigatório, e a mensagem precisa ter pelo menos 10 letras.'],
                ['anchor' => 'demo.contr-fim', 'title' => 'Acompanhe o retorno', 'text' => 'A obra fica em "Aguardando retorno interno" até a Contratação decidir.', 'rule' => 'Se outra área já tiver um RI aberto da obra nessa atividade, o despacho dela decide o que fazer.'],
            ]),

            new Tour('contratacao-retorno', self::TOPIC_HIRING, 'Como cuidar dos retornos internos', 'Atualize o pedido, devolva ou mande a obra para a viabilidade.', ['construction.waiting'], '2027-03-31', [
                ['anchor' => 'cri.situacao', 'title' => 'Com quem está a vez', 'text' => '"Em resolução" ainda está com a outra atividade. "Resolvidos" já voltou e espera a decisão da Contratação.', 'side' => 'bottom'],
                ['anchor' => 'ri.nota', 'title' => 'Veja o que aconteceu', 'text' => 'Clique no selo da nota para abrir o pedido, a conversa e o histórico do RI.'],
                ['anchor' => 'cri.acoes', 'title' => 'Aja na própria linha', 'text' => 'Mudou o que precisa ser feito? Use "Atualizar pedido". Se a entrega não resolveu, use "Devolver".', 'side' => 'left', 'rule' => 'Atualizar: só antes da entrega. Devolver: só depois dela. Quem faz isso passa a acompanhar o RI.'],
                ['anchor' => 'demo.cri-atualizar-form', 'title' => 'Atualize o pedido', 'text' => 'Escreva o que mudou e, se ajudar, anexe arquivos. Quem está resolvendo é avisado.', 'rule' => 'O texto é obrigatório. Se a pessoa já tiver começado, o prazo dela recomeça.'],
                ['anchor' => 'demo.cri-viab-form', 'title' => 'Mande para a viabilidade', 'text' => 'Resolvido? Marque a linha, clique em "Enviar para viabilidade" e escolha a empreiteira e o responsável.', 'rule' => 'Os dois são obrigatórios, e a obra precisa ter ordem aberta.'],
                ['anchor' => 'demo.cri-fim', 'title' => 'Tudo fica registrado', 'text' => 'O RI é encerrado, e o pedido e a resposta seguem na conversa da viabilidade.', 'rule' => 'A empreiteira não vê essa conversa.'],
            ]),

            new Tour('contratacao-contratar', self::TOPIC_HIRING, 'Como contratar obras', 'Filtre as aptas e contrate várias de uma vez.', ['construction.accompany'], '2027-03-31', [
                ['anchor' => 'acontr.aptas', 'title' => 'Veja só as aptas', 'text' => 'Mostra as obras que já podem ser contratadas. O número diz quantas são.', 'side' => 'bottom', 'rule' => 'Só a viabilidade aprovada pode ser contratada.'],
                ['anchor' => 'acontr.editar', 'title' => 'Troque a empreiteira', 'text' => 'Muda a empreiteira e o responsável, ou refaz a contratação da obra.', 'side' => 'left'],
                ['anchor' => 'demo.acontr-barra', 'title' => 'Contrate em lote', 'text' => 'Marque as obras e clique em "Contratar selecionadas". Também dá para copiar ordem e nota para o Excel.', 'side' => 'top', 'rule' => 'Ao confirmar, as obras ficam contratadas e saem desta lista.'],
            ]),

            new Tour('contratacao-contratadas', self::TOPIC_HIRING, 'Como conferir o que foi contratado', 'Veja para quem foi e o que ainda espera o SAP.', ['construction.historic'], '2027-03-31', [
                ['anchor' => 'feitas.situacao', 'title' => 'O que falta no SAP', 'text' => 'Clique em um cartão para filtrar. A pendente foi contratada aqui, mas a operação 0010 ainda não está confirmada no SAP.', 'side' => 'bottom'],
                ['anchor' => 'feitas.periodo', 'title' => 'Escolha o período', 'text' => 'Primeiro o tipo de data, depois o início e o fim.', 'side' => 'bottom'],
            ]),

            new Tour('contratacao-consulta', self::TOPIC_HIRING, 'Como achar onde a obra está', 'Situação, localização e a história da obra.', ['construction.lookatnotes', 'reports.lookatnotes'], '2027-03-31', [
                ['anchor' => 'cons.situacao', 'title' => 'Filtre pela situação', 'text' => 'Cada cartão é uma etapa. Clique para ver só as obras dela e clique de novo para voltar a todas.', 'side' => 'bottom', 'rule' => 'Em obra recontratada, vale sempre a última viabilidade.'],
                ['anchor' => 'cons.localizacao', 'title' => 'Com quem a obra está', 'text' => 'Mostra a área que tem a vez, como Validação de Projetos, RI Desenho, Empreiteira ou Construção. Passe o mouse para ver os detalhes.', 'side' => 'left'],
                ['anchor' => 'cons.historico', 'title' => 'Veja a história inteira', 'text' => 'Abre a linha do tempo da obra, da validação do projeto até a contratação.', 'side' => 'left'],
            ]),

            new Tour('programacao-carteira', self::TOPIC_SCHEDULE, 'Como tirar obras da carteira', 'Envie à parceira para ela propor a data, ou programe direto.', ['work_schedule.pending'], '2027-03-31', [
                ['anchor' => 'prog.cartoes', 'title' => 'Onde cada obra está', 'text' => 'Clique em um cartão para ver só as obras não enviadas, as que esperam a parceira ou as que têm data para aprovar.', 'side' => 'bottom'],
                ['anchor' => 'prog.filtros', 'title' => 'Recorte a lista', 'text' => 'Filtre por empreiteira, regional, município, programador ou responsável.', 'side' => 'bottom', 'rule' => 'A lista já vem só com as obras das suas bases e das empresas sob a sua responsabilidade.'],
                ['anchor' => 'prog.lista', 'title' => 'Marque as obras', 'text' => 'As que vencem antes vêm primeiro. Marque as que você quer mandar para a parceira.', 'side' => 'top'],
                ['anchor' => 'prog.enviar', 'title' => 'Envie à parceira', 'text' => 'Ela passa a ver a obra no portal e propõe a data. A proposta volta para você aprovar.', 'side' => 'top', 'rule' => 'Só vai a obra que tem empreiteira contratada e nenhum pedido aberto.'],
                ['anchor' => 'prog.abrir', 'title' => 'Abra a obra', 'text' => 'Na tela da obra você programa direto, sem passar pela parceira, e vê o histórico.', 'side' => 'left'],
            ]),

            new Tour('programacao-enviadas', self::TOPIC_SCHEDULE, 'Como acompanhar o que a parceira fez', 'Aprove as datas e confirme a execução.', ['work_schedule.sent'], '2027-03-31', [
                ['anchor' => 'env.abas', 'title' => 'Uma aba para cada etapa', 'text' => 'Aguardando a parceira, Para aprovar, Programadas, Execução para confirmar, Sem retorno e Aguardando informe.', 'side' => 'bottom'],
                ['anchor' => 'env.lista', 'title' => 'Aprove ou devolva', 'text' => 'Na aba Para aprovar, aprove em lote, ajuste e aprove, ou devolva com o motivo para ela propor outra data.', 'side' => 'top', 'rule' => 'A data só vira programação oficial depois que você aprova.'],
                ['anchor' => 'env.confirmar', 'title' => 'Confirme a execução', 'text' => 'O que a parceira informou só conta depois da sua confirmação. Se estiver errado, devolva o informe.', 'side' => 'left', 'rule' => 'Abaixo do programado, a restrição é obrigatória.'],
            ]),

            new Tour('programacao-obra', self::TOPIC_SCHEDULE, 'Como programar a obra', 'Datas, execução e histórico em uma tela só.', ['work_schedule.work'], '2027-03-31', [
                ['anchor' => 'obra.acoes', 'title' => 'Envie ou programe direto', 'text' => 'Enviar à parceira pede a data a ela. Programar direto registra a data já oficial.', 'side' => 'bottom', 'rule' => 'Só a Gestão e o programador da base ou da empresa da obra alteram; o responsável só acompanha.'],
                ['anchor' => 'obra.resumo', 'title' => 'Quanto falta', 'text' => 'Executado, programado a executar, reprogramações, fim da operação 20 e vencimento da nota.', 'side' => 'bottom'],
                ['anchor' => 'obra.grade', 'title' => 'Cada data da obra', 'text' => 'Pelo menu da linha você altera, reprograma, confirma a execução ou cancela.', 'side' => 'top', 'rule' => 'Reprogramar pede a restrição. A confirmação só vale a partir do dia programado.'],
                ['anchor' => 'obra.historico', 'title' => 'Tudo fica registrado', 'text' => 'Cada programação, reprogramação e execução, com quem fez, quando e o motivo.', 'side' => 'top'],
            ]),

            new Tour('programacao-parceira', self::TOPIC_SCHEDULE, 'Como propor as datas', 'As obras que o programador enviou à sua empresa.', ['partner.work_schedule.index'], '2027-03-31', [
                ['anchor' => 'parc.abas', 'title' => 'Onde está cada obra', 'text' => 'Esperando a sua data, Em aprovação, Programadas e Informe de obra.', 'side' => 'bottom'],
                ['anchor' => 'parc.lista', 'title' => 'Suas obras', 'text' => 'Só aparecem as obras que o programador enviou para a sua empresa.', 'side' => 'top'],
                ['anchor' => 'parc.propor', 'title' => 'Proponha a data', 'text' => 'A data vai para o programador aprovar. Obra de vários dias leva uma data para cada parte.', 'side' => 'left', 'rule' => 'A data só vale depois que o programador aprova.'],
            ]),

            new Tour('programacao-parceira-obra', self::TOPIC_SCHEDULE, 'Como informar a execução', 'Digite quanto foi feito na linha da data.', ['partner.work_schedule.work'], '2027-03-31', [
                ['anchor' => 'parcobra.propor', 'title' => 'Proponha outra data', 'text' => 'Use quando falta programar uma parte da obra.', 'side' => 'bottom'],
                ['anchor' => 'parcobra.grade', 'title' => 'Informe na linha', 'text' => 'A partir do dia programado, digite o % executado e, se ficou abaixo, o que aconteceu.', 'side' => 'top', 'rule' => 'Abaixo do programado, a explicação é obrigatória.'],
                ['anchor' => 'parcobra.enviar', 'title' => 'Envie', 'text' => 'O programador confirma ou devolve. Com 100% confirmado, a obra vai para o Informe de obra.', 'side' => 'left'],
            ]),

            new Tour('usuarios-gestao', self::TOPIC_USERS, 'Como cadastrar sem duplicar', 'Confira se a pessoa já existe, reative e mande o acesso.', ['admin.user.list'], '2027-03-31', [
                ['anchor' => 'usu.busca', 'title' => 'Procure do seu jeito', 'text' => 'Aceita nome incompleto, com erro de digitação, e-mail ou nome antigo. Os mais parecidos vêm primeiro.', 'side' => 'bottom', 'rule' => 'A lista abre só com quem tem acesso. Para achar quem saiu, escolha "Todos".'],
                ['anchor' => 'usu.novo', 'title' => 'Novo usuário', 'text' => 'O cadastro é um passo a passo que confere se a pessoa já existe.', 'side' => 'bottom'],
                ['anchor' => 'demo.usu-quem-form', 'title' => 'Comece por quem é', 'text' => 'Enquanto você digita, aparecem ao lado os cadastros parecidos, inclusive de quem saiu ou mudou de empresa.', 'rule' => 'Nome e e-mail são obrigatórios.'],
                ['anchor' => 'demo.usu-conferir', 'title' => 'É a mesma pessoa?', 'text' => 'Reative o cadastro antigo em vez de criar outro: a história continua com a pessoa.', 'rule' => 'Para criar mesmo com um cadastro muito parecido, é preciso justificar com pelo menos 15 letras.'],
                ['anchor' => 'demo.usu-acesso', 'title' => 'Mande o acesso', 'text' => 'Copie o texto pronto e cole no Teams. Ele também fica no menu de três pontos de cada usuário.', 'rule' => 'Cada pessoa recebe uma senha temporária própria, que só aparece até ela trocar no primeiro acesso.'],
                ['anchor' => 'usu.senhas', 'title' => 'Senhas de quem não trocou', 'text' => 'Gera de novo a senha de quem ainda não entrou e trocou, e mostra a lista para copiar ou baixar em Excel. Use a busca e os filtros para escolher, por exemplo, uma empresa.', 'side' => 'bottom', 'rule' => 'Só entra quem ainda não trocou a senha temporária, e a anterior deixa de valer. Para incluir quem já trocou, redefina a senha dele antes.'],
                ['anchor' => 'usu.acoes', 'title' => 'Mude um acesso', 'text' => 'Edite, redefina a senha ou remova. Quem foi removido pode ser reativado depois.', 'side' => 'left', 'rule' => 'Ninguém remove o próprio acesso nem o do administrador principal.'],
            ], version: 2),

            new Tour('empresas-cadastro', self::TOPIC_COMPANIES, 'Empresas e contratos em uma tela só', 'Ache, confira a validade e edite tudo no mesmo lugar.', ['admin.company.list'], '2027-03-31', [
                ['anchor' => 'nav.empresas', 'title' => 'Contratos agora ficam aqui', 'text' => 'A tela de Contratos saiu do menu. Empresa, unidade e contrato se cadastram nesta.', 'side' => 'right'],
                ['anchor' => 'emp.cartoes', 'title' => 'Veja o que está vencendo', 'text' => 'Cada cartão mostra quantas empresas estão naquela situação. Clique para filtrar e clique de novo para voltar.', 'side' => 'bottom', 'rule' => 'Vencendo = até 60 dias do fim. Conta o contrato que termina por último.'],
                ['anchor' => 'emp.busca', 'title' => 'Ache pelo que você tem', 'text' => 'Serve o nome da empresa, o número do contrato, o município, o e-mail ou a atividade.', 'side' => 'bottom'],
                ['anchor' => 'emp.acoes', 'title' => 'Abra o cadastro', 'text' => 'Editar abre tudo da empresa. Os três pontos levam direto aos contratos, às unidades ou às permissões.', 'side' => 'left', 'rule' => 'Só dá para desativar a empresa sem usuário com acesso e sem unidade ativa.'],
                ['anchor' => 'demo.emp-contrato', 'title' => 'Cadastre o contrato', 'text' => 'Informe o número, a validade e as atividades que a empresa pode fazer.', 'side' => 'top', 'rule' => 'Número, validade, tipo e ao menos uma atividade são obrigatórios. O número não se repete na mesma empresa.'],
            ]),

            // "Comparar ADS" da lista da Medição (docs/ads/COMPONENTES_ADS.md): o botão na linha e o modal.
            new Tour('ads-comparar-linha', self::TOPIC_PAYMENT, 'Comparar a ADS da parceira com a do fiscal', 'Onde fica e para que serve.', ['services.accompany'], '2027-06-30', [
                ['anchor' => 'medicao.comparar-ads', 'title' => 'Comparar ADS', 'text' => 'Na linha do informe final, o botão abre a comparação da ADS da parceira com a do fiscal, ou permite carregá-la.', 'side' => 'left', 'optional' => true, 'rule' => 'Em toda linha de informe final; a parcial não tem. Sem comparação, processe as planilhas. Não trava a Medição.'],
            ]),
            new Tour('modal-ads-comparar', self::TOPIC_PAYMENT, 'A comparação da ADS', 'Parceira × fiscal, linha a linha.', ['services.accompany'], '2027-06-30', [
                ['anchor' => 'adscomparar.arquivos', 'title' => 'As duas ADS', 'text' => 'Parceira: a ADS anexada ao informe. Fiscal: a entregue na Fiscalização; sem entrega, escolha uma planilha que a Fiscalização enviou.', 'side' => 'bottom', 'rule' => 'Na tácita não há ADS da parceira: aparece só a do fiscal, sem comparação. Processar lê o que falta.'],
                ['anchor' => 'adscomparar.situacao', 'title' => 'Veja as diferenças', 'text' => 'Totais e linhas com diferença por ordem, operação e material: alterada, só na parceira ou só no fiscal.', 'side' => 'top'],
                ['anchor' => 'adscomparar.decisao', 'title' => 'Conferido ou correção', 'text' => '"Conferido" fica no histórico. "Pedir correção ao fiscal" fecha a janela e abre o RI já preenchido com as diferenças.', 'side' => 'top', 'optional' => true, 'rule' => 'A correção só é registrada quando o RI é aberto. O fiscal responde com ADS nova ou "Vale a mesma".'],
                ['anchor' => 'adscomparar.excel', 'title' => 'Excel', 'text' => 'Gera o Excel da comparação na fila; o link chega nas notificações.', 'side' => 'top', 'optional' => true],
            ], modal: 'ads-comparar', intro: ['title' => 'Comparar ADS', 'text' => 'Esta janela compara a ADS da parceira com a que o fiscal devolveu, no informe final.']),

            // Avisos e manutenção (docs/admin/MANUTENCAO_PROGRAMADA.md): só o superadm.
            new Tour('manutencao-programada', self::TOPIC_SYSTEM, 'Como agendar uma manutenção', 'Aviso com contagem regressiva, down na hora e a liberação.', ['config.system.maintenance'], '2027-06-30', [
                ['anchor' => 'manutencao.agendar', 'title' => 'Agende', 'text' => 'Escolha o início, a duração prevista e a mensagem. Todos desta região veem o aviso 2 h antes, com a contagem.', 'side' => 'right', 'optional' => true, 'rule' => 'Só o superadm. Pelo menos 30 min à frente; uma manutenção por vez em cada região.'],
                ['anchor' => 'manutencao.atual', 'title' => 'A manutenção agendada', 'text' => 'Mostra quando começa e a previsão de volta. Antes de começar, dá para cancelar.', 'side' => 'left', 'rule' => 'O aviso pode ser fechado até faltarem 30 min; depois fica fixo. Na hora, o sistema sai do ar sozinho.'],
                ['anchor' => 'manutencao.link', 'title' => 'Seu link de entrada', 'text' => 'Com o sistema fora do ar, abra este link para entrar, conferir e liberar.', 'side' => 'left', 'optional' => true, 'rule' => 'Não compartilhe: quem abre o link entra durante a manutenção.'],
                ['anchor' => 'manutencao.liberar', 'title' => 'Libere', 'text' => 'A volta é manual: ao liberar, o sistema volta para todos e as telas abertas recarregam sozinhas.', 'side' => 'left', 'optional' => true, 'rule' => 'Só aparece com a manutenção em andamento.'],
                ['anchor' => 'manutencao.historico', 'title' => 'Histórico', 'text' => 'Quem agendou, cancelou ou liberou, e quando.', 'side' => 'top'],
            ]),

            new Tour('avisos-sistema', self::TOPIC_SYSTEM, 'Como publicar um aviso do sistema', 'Recado em janela para os perfis escolhidos, no período marcado.', ['config.system.maintenance'], '2027-06-30', [
                ['anchor' => 'avisos.novo', 'title' => 'Escreva o aviso', 'text' => 'Título e mensagem. Ex.: o endereço atual será descontinuado; acesse o novo.', 'side' => 'right', 'rule' => 'Só o superadm. Título de 5 a 120 caracteres; mensagem de 10 a 1.000.'],
                ['anchor' => 'avisos.variaveis', 'title' => 'Endereço e nome do sistema', 'text' => 'Escreva {APP_URL} ou {APP_NAME}: o aviso mostra o endereço e o nome desta região.', 'side' => 'right', 'rule' => 'Só essas duas variáveis. Nenhuma outra do servidor é trocada no texto.'],
                ['anchor' => 'avisos.link', 'title' => 'Link opcional', 'text' => 'O aviso ganha um botão que abre o link em outra aba, como o novo endereço do sistema.', 'side' => 'right', 'rule' => 'Endereço completo, começando com http:// ou https://.'],
                ['anchor' => 'avisos.perfis', 'title' => 'Quem vê', 'text' => 'Marque os perfis: só administradores, só engenheiros, só parceiras... A conta mostra quantas pessoas recebem.', 'side' => 'right', 'rule' => 'Nenhum marcado = todos. Com vários, vê quem tiver qualquer um deles.'],
                ['anchor' => 'avisos.lista', 'title' => 'Avisos publicados', 'text' => 'Período, público e situação de cada aviso. O que está no ar pode ser cancelado.', 'side' => 'left', 'rule' => 'Cada pessoa vê a janela uma vez de manhã e uma à tarde, até o fim do período.'],
            ]),

            // Cartas de pagamento em lote (docs/pagamento/CARTA_DE_PAGAMENTO.md): o botão da pilha e o modal.
            new Tour('cartas-lote', self::TOPIC_PAYMENT, 'Cartas de pagamento em lote', 'Associe várias cartas às medições da sua pilha de uma vez.', ['services.accompany'], '2027-06-30', [
                ['anchor' => 'medicao.cartas-lote', 'title' => 'Cartas em lote', 'text' => 'Abre o envio de várias cartas de uma vez. Cada uma vai para a medição certa da sua pilha pelo nome do arquivo.', 'side' => 'bottom', 'rule' => 'Só associa às medições em aberto com você. A parceira só vê a carta quando a medição for encerrada.'],
            ]),
            new Tour('modal-cartas-lote', self::TOPIC_PAYMENT, 'O envio das cartas em lote', 'Tipo do lote, nome dos arquivos e o resumo.', ['services.accompany'], '2027-06-30', [
                ['anchor' => 'cartaslote.tipo', 'title' => 'Final ou parcial', 'text' => 'Diga se o lote é de informes finais ou parciais. Só entram as medições desse tipo.', 'side' => 'bottom', 'rule' => 'Carta de medição do outro tipo volta no resumo como "Lote errado".'],
                ['anchor' => 'cartaslote.nome', 'title' => 'O nome acha a obra', 'text' => 'O nome é ORDEM - CENTRO DE TRABALHO - NOTA/OV. A ordem acha a obra na sua pilha e a Nota/OV confere.', 'side' => 'bottom', 'rule' => 'Nome fora do padrão, ordem fora da pilha ou Nota/OV diferente não associam.'],
                ['anchor' => 'cartaslote.arquivos', 'title' => 'Os arquivos', 'text' => 'Arraste os arquivos para a área ou clique nela. A barra mostra o envio de cada um.', 'side' => 'top', 'rule' => 'PDF, JPG ou PNG, até 20 MB cada, até 200 por lote.'],
                ['anchor' => 'cartaslote.associar', 'title' => 'Associe e veja o resumo', 'text' => 'Ao associar, o resumo mostra quantas entraram e, primeiro, as que não entraram, com o motivo.', 'side' => 'top', 'rule' => 'Carta nova para a mesma medição substitui a anterior. No encerramento dá para trocar ou dispensar.'],
            ], modal: 'cartas-lote', intro: ['title' => 'Cartas em lote', 'text' => 'Esta janela associa várias cartas de pagamento às medições da sua pilha.']),

            new Tour('carta-pagamento', self::TOPIC_PAYMENT, 'Como baixar a carta de pagamento', 'Onde ficam as cartas liberadas e como confirmar o recebimento.', ['partner.payment_letters.final', 'partner.payment_letters.partial'], '2027-06-30', [
                ['anchor' => 'nav.conc-carta', 'title' => 'Carta nova avisa no menu', 'text' => 'O número vermelho ao lado de Carta de pagamento conta as cartas liberadas que a sua empresa ainda não baixou.', 'side' => 'right', 'rule' => 'O número some quando todas forem baixadas. As cartas das parciais avisam no item de Informes parciais.'],
                ['anchor' => 'carta.cartoes', 'title' => 'O que falta baixar', 'text' => 'Os cartões contam as cartas liberadas, as que a sua empresa ainda não baixou e as já recebidas. Clique para filtrar.', 'side' => 'bottom', 'rule' => 'Final e parcial ficam em abas diferentes: Informes de conclusão e Informes parciais.'],
                ['anchor' => 'carta.periodo', 'title' => 'Filtre pelo período', 'text' => 'Escolha o mês ou o intervalo De/Até da liberação da carta. Os cartões e a lista passam a contar só esse período.', 'side' => 'bottom', 'rule' => 'O período vale pela data em que a EDP liberou a carta.'],
                ['anchor' => 'carta.linha', 'title' => 'Uma carta por medição', 'text' => 'A data é a da liberação pela EDP. Em Recebimento aparece quem assinou e quando.', 'side' => 'bottom', 'rule' => 'Com D5, a carta só aparece depois que a D5 for resolvida e a Medição encerrar a D5.'],
                ['anchor' => 'carta.baixar', 'title' => 'Baixe a carta', 'text' => 'Na primeira vez abre a declaração de recebimento e o arquivo só baixa depois do aceite. Depois de recebida, baixa direto.', 'side' => 'left', 'rule' => 'A assinatura é uma vez por carta, por qualquer usuário da empresa.'],
                ['anchor' => 'demo.carta-aceite', 'title' => 'Assine o recebimento', 'text' => 'Escreva o seu nome completo e marque a declaração. Pode preencher à vontade: é só um exemplo.', 'side' => 'top', 'rule' => 'Nome e sobrenome são obrigatórios. Cada download fica registrado com o seu usuário, a data, a hora e o endereço de acesso.'],
                ['anchor' => 'demo.carta-fim', 'title' => 'Pronto', 'text' => 'A carta baixa e a linha passa para Recebida.', 'rule' => 'Se o arquivo não conferir com a assinatura gravada no anexo, o download é bloqueado.'],
            ], 2),

            new Tour('engenharia-cartas', self::TOPIC_PAYMENT, 'Como acompanhar as cartas de pagamento', 'Situação de cada carta, o termo assinado e o download em massa.', ['engineers.payment_letters'], '2027-06-30', [
                ['anchor' => 'engcarta.cartoes', 'title' => 'Em que pé está cada carta', 'text' => 'Retida (a D5 ainda não foi encerrada), aguardando o aceite da parceira, assinada ou sem carta. Clique para filtrar.', 'side' => 'bottom'],
                ['anchor' => 'engcarta.linha', 'title' => 'Uma carta por medição', 'text' => 'Mostra quando foi anexada e por quem, quando foi liberada e quem assinou o recebimento.', 'side' => 'bottom', 'rule' => 'Carta sem carta mostra o motivo que a Medição registrou.'],
                ['anchor' => 'engcarta.acoes', 'title' => 'Baixe e confira o termo', 'text' => 'Depois do aceite, baixe quantas vezes quiser. "Ver termo" mostra a declaração assinada, por quem, o dia e a hora.', 'side' => 'left', 'rule' => 'Só aparece depois que a parceira assina o recebimento. Retida e aguardando aceite não baixam.'],
                ['anchor' => 'engcarta.marcar', 'title' => 'Baixe várias de uma vez', 'text' => 'Marque as cartas e use "Baixar selecionadas", ou baixe todas as assinadas do filtro pelo botão do topo.', 'side' => 'bottom', 'rule' => 'Só cartas assinadas. Até 1.000 por ZIP; o link chega na Central de Notificações e expira em 24 horas.'],
            ]),

            // Modais: abrem quando o modal abre. O do RI é global, por isso vale em todas as telas.
            new Tour('modal-ri-detalhe', self::TOPIC_RI, 'O detalhe do RI', 'Situação, pedido, conversa e ações em uma janela só.', ['*'], '2027-02-28', [
                ['anchor' => 'rid.resumo', 'title' => 'A situação do RI', 'text' => 'Em que etapa está, com quem e até quando.', 'side' => 'bottom', 'rule' => 'Se o prazo de validação vencer, o RI é aceito sozinho.'],
                ['anchor' => 'rid.pedido', 'title' => 'O que foi pedido', 'text' => 'A categoria, o texto do pedido, quem pediu e quem executa.', 'side' => 'right', 'rule' => 'O pedido não pode ser editado. Quem pediu pode complementar, antes da entrega.'],
                ['anchor' => 'rid.conversa', 'title' => 'Converse por aqui', 'text' => 'Tire dúvidas e envie anexos. Em "Histórico" fica tudo o que aconteceu com o RI.', 'side' => 'left', 'rule' => 'Cada arquivo pode ter até 30 MB. A conversa fecha quando o RI termina.'],
                ['anchor' => 'rid.acoes', 'title' => 'O que você pode fazer', 'text' => 'Só aparecem as ações que cabem a você nesta etapa, como validar ou devolver para correção.', 'side' => 'top', 'rule' => 'Validar e devolver: só depois da entrega. Complementar e cancelar: só antes dela.'],
            ], modal: 'ri-detalhe', intro: ['title' => 'Detalhe do RI', 'text' => 'Esta janela reúne tudo sobre o RI: a situação, o pedido, a conversa e o que você pode fazer.']),

            new Tour('modal-ri-pedir', self::TOPIC_RI, 'Como preencher o pedido de RI', 'Para quem vai, a categoria e o que corrigir.', ['*'], '2027-02-28', [
                ['anchor' => 'pedir.destino', 'title' => 'Escolha a atividade', 'text' => 'O RI vai para quem atendeu a obra nela ou, se não houver, para o despacho.', 'side' => 'bottom', 'rule' => 'Só aparecem as atividades que a sua pode acionar. Não cabem dois RIs seus abertos da mesma obra para a mesma atividade.'],
                ['anchor' => 'pedir.categoria', 'title' => 'Classifique o pedido', 'text' => 'As categorias mudam conforme a atividade escolhida.', 'side' => 'bottom', 'rule' => 'É obrigatória. Algumas subcategorias exigem anexo.'],
                ['anchor' => 'pedir.texto', 'title' => 'Descreva o problema', 'text' => 'Diga o que está errado ou faltando. Se ajudar, envie anexos logo abaixo.', 'side' => 'top', 'rule' => 'É obrigatório. Cada anexo pode ter até 30 MB. Depois de enviar, a sua atividade fica pausada.'],
            ], modal: 'ri-pedir', intro: ['title' => 'Pedido de RI', 'text' => 'Esta é a janela do pedido. Nela você diz para quem vai o RI e o que precisa ser corrigido.']),

            new Tour('modal-empresa', self::TOPIC_COMPANIES, 'O cadastro da empresa', 'Dados, contratos, unidades e permissões em seções.', ['admin.company.list'], '2027-03-31', [
                ['anchor' => 'empresa.secoes', 'title' => 'Escolha o assunto', 'text' => 'Cada seção cuida de uma parte do cadastro. O número ao lado diz quantos itens existem.', 'side' => 'bottom'],
                ['anchor' => 'empresa.dados', 'title' => 'Dados da empresa', 'text' => 'Nome, contato e em quantos dias sem login o usuário da parceira é desativado.', 'side' => 'bottom', 'rule' => 'Nome e e-mail são obrigatórios. Deixe os dias vazios para não desativar ninguém.'],
                ['anchor' => 'empresa.contratos', 'title' => 'Contratos e atividades', 'text' => 'Crie, renove ou remova contratos e marque quais atividades podem despachar.', 'side' => 'top', 'rule' => 'Contrato ligado a usuários não pode ser removido.'],
                ['anchor' => 'empresa.salvar', 'title' => 'Salve o que mudou', 'text' => 'Vale para Dados e Permissões. Endereços, centros, contratos e unidades já são gravados um a um.', 'side' => 'top'],
            ], modal: 'empresa-cadastro', intro: ['title' => 'Cadastro da empresa', 'text' => 'Esta janela reúne tudo da empresa: dados, endereços, centros, contratos, unidades e permissões.']),

            new Tour('modal-carta-recebimento', self::TOPIC_PAYMENT, 'O recebimento da carta', 'A declaração, o nome completo e o aceite.', ['partner.payment_letters.final', 'partner.payment_letters.partial'], '2027-06-30', [
                ['anchor' => 'recebimento.declaracao', 'title' => 'Leia a declaração', 'text' => 'Ela diz qual carta você está recebendo e o código de integridade do arquivo.', 'side' => 'bottom'],
                ['anchor' => 'recebimento.nome', 'title' => 'Seu nome completo', 'text' => 'O nome assina o recebimento junto com o usuário logado.', 'side' => 'bottom', 'rule' => 'Nome e sobrenome são obrigatórios.'],
                ['anchor' => 'recebimento.aceite', 'title' => 'Aceite a declaração', 'text' => 'Sem o aceite o arquivo não baixa.', 'side' => 'bottom', 'rule' => 'É obrigatório.'],
                ['anchor' => 'recebimento.assinar', 'title' => 'Assine e baixe', 'text' => 'O sistema grava o aceite assinado e entrega o arquivo.', 'side' => 'top', 'rule' => 'Assina-se uma vez por carta; o aceite marca a data de recebimento e os próximos downloads não pedem assinatura.'],
            ], modal: 'carta-recebimento', intro: ['title' => 'Recebimento da carta', 'text' => 'Esta janela registra que a sua empresa recebeu a carta de pagamento, antes do download.']),

            new Tour('obras-d5', self::TOPIC_CLOSURE, 'Pendências D5 nas obras informadas', 'Onde ver se a obra tem D5 e o que o fiscal concluiu.', ['partner.report.workedlist'], '2027-06-30', [
                ['anchor' => 'obras.d5-cartao', 'title' => 'Quantas obras têm pendência', 'text' => 'O cartão conta as obras com D5 aberta ou liberada para conclusão. Clique para ver só elas; clique de novo para tirar o filtro.', 'side' => 'bottom', 'rule' => 'D5 realizada não entra no cartão; use o filtro D5 para ver as realizadas.'],
                ['anchor' => 'obras.d5-selo', 'title' => 'O selo da D5', 'text' => 'Amarelo: pendência aberta (D5 ainda não despachada). Verde: liberada para a sua empresa concluir. Cinza: realizada. Clique para ver a linha do tempo do fiscal.', 'side' => 'right', 'rule' => 'Só aparece quando o informe tem D5.'],
            ]),

            new Tour('modal-d5-linha-do-tempo', self::TOPIC_CLOSURE, 'A linha do tempo da D5', 'As fiscalizações da D5 e o que o fiscal concluiu.', ['partner.report.workedlist'], '2027-06-30', [
                ['anchor' => 'd5linha.situacao', 'title' => 'Situação da D5', 'text' => 'O selo diz se a pendência está aberta, liberada para a sua empresa ou realizada.', 'side' => 'bottom'],
                ['anchor' => 'd5linha.eventos', 'title' => 'O que o fiscal concluiu', 'text' => 'Cada fiscalização mostra a data, o fiscal, a conclusão e as observações. Também aparecem a abertura, o despacho e a conclusão da D5.', 'side' => 'top', 'rule' => 'Só entram as fiscalizações associadas a esta D5.'],
            ], modal: 'd5-linha-do-tempo', intro: ['title' => 'Linha do tempo da D5', 'text' => 'Esta janela mostra o histórico da pendência (D5) do informe, com as conclusões do fiscal.']),

            new Tour('modal-carta-termo', self::TOPIC_PAYMENT, 'O termo de recebimento', 'Quem assinou, quando e o arquivo entregue.', ['engineers.payment_letters'], '2027-06-30', [
                ['anchor' => 'termo.carta', 'title' => 'A carta', 'text' => 'A miniatura mostra a 1ª página e abre a carta; ao lado, quem anexou e liberou e o código de integridade (SHA-256).', 'side' => 'bottom'],
                ['anchor' => 'termo.aceites', 'title' => 'Os aceites', 'text' => 'Cada download da parceira tem o nome assinado, o usuário logado, o dia, a hora e o texto aceito.', 'side' => 'top', 'rule' => 'O primeiro é o recebimento; os seguintes são novos downloads.'],
            ], modal: 'carta-termo', intro: ['title' => 'Termo de recebimento', 'text' => 'Esta janela mostra o recebimento assinado pela parceira, para auditoria.']),

            // Encerramento da Medição: o passo a passo e a carta de pagamento (o antigo 'modal-medicao-carta' entrou aqui).
            self::finishTour('medicao', 'Medição', ['services.accompany'], [
                ['anchor' => 'medicaoencerrar.resultado', 'title' => 'Resultado', 'text' => 'Escolha o resultado da medição (e o escopo, se houver mais de um).', 'side' => 'bottom', 'rule' => 'Resultado é obrigatório.'],
                ['anchor' => 'medicao.carta', 'title' => 'Carta de pagamento', 'text' => 'O selo diz o que acontece com a carta: liberada ao encerrar, retida pela D5 ou liberada agora. "Associada em lote" avisa que a carta já veio pela pilha.', 'side' => 'top', 'rule' => 'Por ora é opcional. A carta do lote é usada se você não anexar outra nem marcar "Não há carta".'],
                ['anchor' => 'medicao.carta-arquivo', 'title' => 'Anexe a carta', 'text' => 'Arraste o arquivo para a área ou clique nela. A barra mostra o envio, e a carta aparece abaixo para remover se precisar. Ao encerrar, ela é assinada (SHA-256).', 'side' => 'top', 'rule' => 'PDF, JPG ou PNG, até 20 MB. Com D5 a carta fica oculta para a parceira até a Medição encerrar a D5.'],
                ['anchor' => 'medicao.carta-sem', 'title' => 'Não há carta?', 'text' => 'Marque e explique o motivo. Ele fica no histórico da nota para auditoria.', 'side' => 'top', 'rule' => 'O motivo é obrigatório, com pelo menos 20 caracteres.'],
            ], 3),
            self::finishTour('fiscalizacao', 'Fiscalização', ['services.main', 'services.internal_returns'], [
                ['anchor' => 'fiscalizacaoencerrar.d5', 'title' => 'Precisa de D5?', 'text' => 'Responda primeiro; com SIM, preencha os dados da D5 e clique em "Próximo".', 'side' => 'bottom', 'rule' => 'Obrigatório fora da parcial e do retorno de D5.'],
                ['anchor' => 'fiscalizacaoencerrar.conclusao', 'title' => 'Conclusão', 'text' => 'Com D5: Fiscalizado Com Pendências. Retorno de D5: Resolvido ou Não Resolvido. Parcial: de Acordo ou Rejeitar.', 'side' => 'bottom', 'rule' => 'Conclusão, fotos da parceira e postes são obrigatórios.'],
                ['anchor' => 'fiscalizacaoencerrar.ads', 'title' => 'Entrega da ADS', 'text' => 'Arraste a planilha da ADS da fiscalização e clique em "Entregar ADS". Ela é lida na hora e conferida com o informe; a Medição compara com a da parceira.', 'side' => 'top', 'optional' => true, 'rule' => 'Obrigatória com Fiscalizado Sem ou Com Pendências. Parceira reenviou? Envie de novo ou "Vale a mesma" (justificativa de 20+ caracteres).'],
            ], 3),
            self::finishTour('comissionamento', 'Comissionamento', ['services.main', 'services.internal_returns'], [
                ['anchor' => 'comissionamentoencerrar.conclusao', 'title' => 'Conclusão', 'text' => 'Escolha a conclusão do comissionamento.', 'side' => 'bottom', 'rule' => 'Conclusão é obrigatória. Postes em branco não barra, mas o aviso pede confirmação.'],
            ]),
            self::finishTour('levantamento', 'Levantamento', ['services.main', 'services.internal_returns'], [
                ['anchor' => 'levantamentoencerrar.postes', 'title' => 'Postes', 'text' => 'Informe quantos postes foram levantados.', 'side' => 'bottom', 'rule' => 'Obrigatório (0 é aceito).'],
                ['anchor' => 'levantamentoencerrar.conclusao', 'title' => 'Conclusão e NE', 'text' => 'Escolha a conclusão e diga se foi Não executado.', 'side' => 'bottom', 'rule' => 'Órgão externo, vegetação, conclusão e NE são obrigatórios; NE = SIM exige motivo, causa (se houver) e informações.'],
            ]),
            self::finishTour('publicacao_job', 'Publicação', ['services.main', 'services.accompany'], [
                ['anchor' => 'publicacao_jobencerrar.ativos', 'title' => 'Qtd Ativos', 'text' => 'Informe a quantidade de ativos publicados.', 'side' => 'bottom', 'rule' => 'Obrigatório, só números.'],
                ['anchor' => 'publicacao_jobencerrar.resultado', 'title' => 'Resultado', 'text' => 'Escolha o resultado da publicação.', 'side' => 'bottom', 'rule' => 'Obrigatório. Sem informe de obra (nem ramal), o botão Encerrar não aparece.'],
            ]),
            self::finishTour('ri', 'Retorno interno', ['services.internal_returns'], [
                ['anchor' => 'riencerrar.conclusao', 'title' => 'Conclusão', 'text' => 'Escolha a conclusão do RI.', 'side' => 'bottom', 'rule' => 'Obrigatória, da lista de conclusões de RI.'],
                ['anchor' => 'riencerrar.info', 'title' => 'O que foi feito', 'text' => 'Descreva a correção para quem pediu.', 'side' => 'top', 'rule' => 'Obrigatório, de 3 a 5.000 caracteres.'],
            ]),
            self::finishTour('analises', 'Análises', ['services.accompany', 'services.internal_returns'], [
                ['anchor' => 'analisesencerrar.parametros', 'title' => 'Parâmetros de encerramento', 'text' => 'Escolha a conclusão e informe se a nota tem MMGD.', 'side' => 'top', 'rule' => 'Conclusão (liberada para a região) e MMGD são obrigatórios.'],
            ]),
            self::finishTour('analises_pre', 'Pré-análise', ['services.accompany', 'services.internal_returns'], [
                ['anchor' => 'analises_preencerrar.tipo', 'title' => 'Tipo de serviço', 'text' => 'Escolha o tipo de serviço para abrir os parâmetros de encerramento.', 'side' => 'bottom'],
                ['anchor' => 'analises_preencerrar.parametros', 'title' => 'Conclusão', 'text' => 'Escolha a conclusão da pré-análise.', 'side' => 'top', 'rule' => 'Conclusão obrigatória e liberada para a região.'],
            ]),
            self::finishTour('cadastro', 'Cadastro', ['services.accompany', 'services.internal_returns'], [
                ['anchor' => 'cadastroencerrar.resultado', 'title' => 'Resultado', 'text' => 'Escolha a conclusão e escreva as informações.', 'side' => 'top', 'rule' => 'Conclusão obrigatória; informações com ao menos 5 caracteres; endereço novo com rua, bairro, município e código.'],
            ]),
            self::finishTour('incorporacao', 'Incorporação', ['services.accompany', 'services.internal_returns'], [
                ['anchor' => 'incorporacaoencerrar.resultado', 'title' => 'Resultado', 'text' => 'Informe a finalidade, os postes e a conclusão.', 'side' => 'top', 'rule' => 'Quantidade de postes e conclusão são obrigatórias.'],
            ]),
            // Qualidade: a rodada que o usuário devolve ao N1 (Services\Desenho\Forms\QualityClosing), no Levantamento (informe) ou no Desenho (ordens).
            self::finishTour('qualidade', 'Qualidade', ['services.main'], [
                ['anchor' => 'qualidadeencerrar.informe', 'title' => 'Informe de encerramento', 'text' => 'No 1º ciclo, preencha o informe do Levantamento: postes, órgão externo, vegetação, conclusão e NE.', 'side' => 'bottom', 'optional' => true, 'rule' => 'Postes de 0 a 500; NE = SIM exige motivo, causa (se houver) e informações.'],
                ['anchor' => 'qualidadeencerrar.ordens', 'title' => 'Ordens do orçamento', 'text' => 'No 2º ciclo, informe as ordens com os custos de empresa e cliente.', 'side' => 'bottom', 'optional' => true, 'rule' => 'Ordem com 12 dígitos e prefixo 170, 180, 190, 193, 150 ou 200, sem repetir.'],
                ['anchor' => 'qualidadeencerrar.arquivos', 'title' => 'Arquivos da rodada', 'text' => 'Anexe e marque os arquivos que vão com esta rodada para o N1.', 'side' => 'top'],
            ]),
            self::finishTour('reversao', 'Fluxo reverso', ['services.accompany', 'services.internal_returns'], [
                ['anchor' => 'reversaoencerrar.resultado', 'title' => 'Resultado da análise', 'text' => 'Escolha o tipo de estudo, a conclusão dele e informe o MMGD.', 'side' => 'top', 'rule' => 'Tipo de estudo, conclusão do mesmo tipo e MMGD são obrigatórios.'],
            ]),

            new Tour('modal-pep-tratado', self::TOPIC_ENGINEERING, 'Marcar informe como tratado', 'Tirar da fila um informe sem saldo no PEP, com registro.', ['engineers.pep_alerts'], '2027-03-31', [
                ['anchor' => 'peptratado.informe', 'title' => 'Confira o informe', 'text' => 'Motivo, empresa, escopo, valor e há quanto tempo está na fila.', 'side' => 'bottom'],
                ['anchor' => 'peptratado.obs', 'title' => 'Diga o que foi feito', 'text' => 'A observação aparece no Histórico, junto com o seu nome e a data.', 'side' => 'top', 'rule' => 'Opcional, até 1.000 caracteres.'],
                ['anchor' => 'peptratado.confirmar', 'title' => 'Marque como tratado', 'text' => 'O informe sai dos Pendentes e vai para o Histórico.', 'side' => 'top', 'rule' => 'Se o saldo passar a cobrir, o informe sai sozinho 48 h depois, sem precisar marcar.'],
            ], modal: 'pep-tratado', intro: ['title' => 'Informe tratado', 'text' => 'Nesta janela você registra que o saldo do informe foi tratado.']),

            new Tour('modal-arquivo-editar', self::TOPIC_HELP, 'Editar um arquivo', 'Corrigir nome, nota, serviço ou trocar o arquivo.', ['reports.search'], '2027-06-30', [
                ['anchor' => 'arquivoeditar.atual', 'title' => 'Confira o arquivo', 'text' => 'O arquivo atual, com miniatura. Imagem abre no carrossel; fechar o carrossel não fecha esta janela.', 'side' => 'bottom'],
                ['anchor' => 'arquivoeditar.dados', 'title' => 'Corrija os dados', 'text' => 'Nome, nota e serviço do arquivo.', 'side' => 'right', 'rule' => 'Nome obrigatório (até 255). A nota precisa existir.'],
                ['anchor' => 'arquivoeditar.trocar', 'title' => 'Troque o arquivo', 'text' => 'Arraste o novo arquivo ou clique. A barra mostra o envio e dá para remover antes de salvar.', 'side' => 'left', 'rule' => 'Opcional. Até 20 MB; o novo fica no mesmo lugar e com o mesmo nome.'],
                ['anchor' => 'arquivoeditar.salvar', 'title' => 'Salve', 'text' => 'As mudanças valem na hora para quem consulta a nota.', 'side' => 'top', 'rule' => 'Só o superadm edita arquivos.'],
            ], modal: 'arquivo-editar', intro: ['title' => 'Editar arquivo', 'text' => 'Nesta janela você corrige os dados de um arquivo da nota ou troca o arquivo.']),

            new Tour('modal-arquivo-revisar', self::TOPIC_HELP, 'Revisar arquivos da produção', 'Enviar arquivo novo, nova revisão ou folhas a mais.', ['services.historic', 'construction.historic'], '2027-06-30', [
                ['anchor' => 'arquivorevisar.modo', 'title' => 'O que vai acontecer', 'text' => 'O selo aceso mostra o caminho: sem arquivo marcado, envia arquivo novo por tipo; com arquivo marcado, atualiza a revisão ou adiciona folhas.', 'side' => 'bottom'],
                ['anchor' => 'arquivorevisar.arquivos', 'title' => 'Marque o arquivo', 'text' => 'Use o ícone de marcar no arquivo que vai ser revisado (ele ganha o selo SELECIONADO). A lupa abre a imagem no carrossel; o Esc fecha só o carrossel.', 'side' => 'bottom', 'rule' => 'Só aparecem os arquivos deste serviço na nota.'],
                ['anchor' => 'arquivorevisar.enviar', 'title' => 'Envie', 'text' => 'Confira o nome da nova versão na confirmação antes de enviar.', 'side' => 'top', 'rule' => 'Arraste os arquivos no campo de envio (até 40 MB cada). Sem arquivo marcado, escolha o tipo primeiro.'],
            ], modal: 'arquivo-revisar', intro: ['title' => 'Revisão de arquivos', 'text' => 'Nesta janela você envia a nova revisão de um arquivo da produção ou arquivos novos.']),

            new Tour('modal-arquivo-enviar', self::TOPIC_HELP, 'Enviar arquivos para a nota', 'Escolher tipo e serviço e soltar os arquivos.', ['reports.search'], '2027-06-30', [
                ['anchor' => 'arquivoenviar.tipo', 'title' => 'Tipo e serviço', 'text' => 'O tipo entra no nome do arquivo (ex.: ASBUILT_…_Rev0) e o serviço separa os arquivos na consulta.', 'side' => 'bottom', 'rule' => 'O tipo é obrigatório antes de enviar.'],
                ['anchor' => 'arquivoenviar.arquivos', 'title' => 'Solte os arquivos', 'text' => 'Arraste vários de uma vez ou clique. Cada um sobe com a barra de progresso.', 'side' => 'top', 'rule' => 'Só os tipos e tamanhos da regra acima; arquivo suspeito é barrado.'],
                ['anchor' => 'arquivoenviar.fila', 'title' => 'Confira a fila', 'text' => 'Tudo que vai ser gravado, com tipo e serviço. Remova o que entrou errado.', 'side' => 'top'],
                ['anchor' => 'arquivoenviar.salvar', 'title' => 'Grave', 'text' => 'Os arquivos entram na nota com o nome padrão e a revisão seguinte.', 'side' => 'top'],
            ], modal: 'arquivo-enviar', intro: ['title' => 'Enviar arquivos', 'text' => 'Nesta janela você envia arquivos para a nota, de uma vez.']),

            self::finishTour('desenho', 'Desenho', ['services.main', 'services.internal_returns'], [
                ['anchor' => 'desenhoencerrar.resultado', 'title' => 'Resultado e conclusão', 'text' => 'Defina o pré-resultado e a conclusão. Em RI, a conclusão já vem do motivo pedido; troque só se fez outra coisa.', 'side' => 'bottom', 'rule' => 'Conclusão é obrigatória.'],
                ['anchor' => 'desenhoencerrar.arquivos', 'title' => 'Arquivos e órgão externo', 'text' => 'Escolha o tipo de envio para liberar o envio do arquivo. Responda se o projeto depende de órgão externo e, se sim, quais.', 'side' => 'top', 'rule' => 'Órgão externo é obrigatório. PDF do projeto: quando a conclusão do RI pede arquivo ou quando vai para Análise de Projeto.'],
            ]),

            new Tour('modal-viab-prazo', self::TOPIC_ENGINEERING, 'Adicionar prazo à viabilidade', 'Dar mais dias para a parceira responder, com motivo.', ['responsible.viab_list', 'engineers.viab_list'], '2027-03-31', [
                ['anchor' => 'viabprazo.resumo', 'title' => 'Veja o prazo', 'text' => 'Prazo original, prazo atual, dias já somados e quanto ainda dá para somar.', 'side' => 'bottom'],
                ['anchor' => 'viabprazo.dias', 'title' => 'Quantos dias', 'text' => 'Número positivo soma dias; negativo devolve dias já somados.', 'side' => 'top', 'rule' => 'No máximo 15 dias somados no total; nunca abaixo de zero.'],
                ['anchor' => 'viabprazo.motivo', 'title' => 'Explique o motivo', 'text' => 'O motivo fica gravado com o seu usuário.', 'side' => 'top', 'rule' => 'Obrigatório, de 10 a 255 caracteres.'],
                ['anchor' => 'viabprazo.salvar', 'title' => 'Ajuste o prazo', 'text' => 'O novo prazo vale na hora para a parceira.', 'side' => 'top'],
            ], modal: 'viab-prazo', intro: ['title' => 'Prazo da viabilidade', 'text' => 'Nesta janela você dá mais prazo para a parceira responder a viabilidade.']),

            new Tour('modal-enc-antecipar', self::TOPIC_CLOSURE, 'Como preencher o despacho', 'Quem resolve e o que precisa ser feito.', ['dispatch.closure_inbox'], '2027-02-28', [
                ['anchor' => 'antecipar.quem', 'title' => 'Escolha quem resolve', 'text' => 'Primeiro a empresa, depois a pessoa.', 'side' => 'bottom', 'rule' => 'Só aparecem pessoas que atendem a sua atividade.'],
                ['anchor' => 'antecipar.categoria', 'title' => 'Classifique', 'text' => 'Use a categoria que melhor descreve o que será feito.', 'side' => 'bottom', 'rule' => 'É obrigatória.'],
                ['anchor' => 'antecipar.texto', 'title' => 'Explique o que resolver', 'text' => 'Quem receber verá este texto no RI. A Ordem não fica travada.', 'side' => 'top', 'rule' => 'É obrigatório, com até 2.000 caracteres. Se já houver RI aberto da obra na atividade, o despacho é recusado.'],
            ], modal: 'enc-antecipar', intro: ['title' => 'Despacho para antecipar', 'text' => 'Esta é a janela do despacho. Nela você diz quem vai resolver a obra e o que precisa ser feito.']),

            new Tour('modal-obra-linha', self::TOPIC_HIRING, 'A linha do tempo da obra', 'O que aconteceu com a obra, em ordem.', ['construction.lookatnotes', 'reports.lookatnotes'], '2027-03-31', [
                ['anchor' => 'linha.etapas', 'title' => 'Leia de cima para baixo', 'text' => 'A etapa mais antiga vem primeiro. Cada uma mostra a data, quem fez e, nos retornos internos, o que foi pedido e respondido.', 'side' => 'left', 'rule' => 'Só aparece a etapa que tem data registrada.'],
            ], modal: 'obra-linha-do-tempo', intro: ['title' => 'Linha do tempo', 'text' => 'Esta janela conta a história da obra: validação do projeto, retornos internos, viabilidade e contratação.']),

            new Tour('modal-pendencias', self::TOPIC_HELP, 'O aviso de pendências', 'O que venceu ou está para vencer com você.', ['*'], '2027-03-31', [
                ['anchor' => 'pendencias.lista', 'title' => 'Vá direto resolver', 'text' => 'Mostra as obras, os retornos internos e as reclamações que estão com você. "Abrir" leva direto para a pendência.', 'side' => 'top', 'rule' => 'Entra o que já venceu, vence hoje ou no próximo dia. Atividade sem prazo definido não aparece.'],
                ['anchor' => 'pendencias.confirmar', 'title' => 'Confirme que viu', 'text' => 'Depois de confirmar, o aviso só volta no dia seguinte.', 'side' => 'top', 'rule' => 'Sem confirmar, ele reaparece em qualquer tela. Se você abrir uma pendência, ele espera 30 minutos.'],
            ], modal: 'pendencias', intro: ['title' => 'Suas pendências', 'text' => 'Esta janela abre todo dia enquanto houver algo vencido ou vencendo com você.']),

            // Sistêmicos: valem em todas as telas, então podem ser revistos de qualquer uma pelo "?".
            new Tour('busca-telas', self::TOPIC_HELP, 'Como usar a busca de telas', 'Procure pelo nome ou pelo que você quer fazer.', ['*'], '2027-06-30', [
                ['anchor' => 'busca.abrir', 'title' => 'Procure uma tela', 'text' => 'Não sabe onde fica alguma coisa? Clique na lupa ou aperte Ctrl+K em qualquer tela.', 'side' => 'bottom'],
                ['anchor' => 'demo.busca-digitar', 'title' => 'Escreva do seu jeito', 'text' => 'Pode ser o nome da tela ou uma pergunta, como "onde fica a lista de ADS". Acento e letra trocada não atrapalham.', 'side' => 'bottom', 'rule' => 'A busca acha telas e funções. Para achar uma obra, use Consultas, Notas/OVs.'],
                ['anchor' => 'demo.busca-resultado', 'title' => 'Veja onde fica', 'text' => 'Cada resultado mostra o caminho no menu e o que a tela faz. Use as setas e Enter, ou clique.', 'side' => 'top', 'rule' => 'Só aparecem as telas que você tem permissão para abrir.'],
                ['anchor' => 'demo.busca-mais', 'title' => 'Funções e tutoriais também', 'text' => 'Procure por uma ação, como "transferir obra", e vá direto ao lugar dela. Se houver tutorial, ele também aparece.', 'side' => 'top'],
            ]),

            // Sempre o último. Não vence: serve também a quem entrar no sistema daqui a anos.
            new Tour(self::HELP, self::TOPIC_HELP, 'Onde ficam os tutoriais', 'Como rever um tutorial e saber o que há de novo.', ['*'], '2099-12-31', [
                ['anchor' => 'tour.ajuda', 'title' => 'Os tutoriais ficam aqui', 'text' => 'Clique no "?" em qualquer tela para ver ou rever os tutoriais dela. O ponto amarelo avisa que há algum novo.', 'side' => 'bottom'],
                ['anchor' => 'demo.tutoriais-lista', 'title' => 'Escolha na lista', 'text' => 'Ela vem separada por tema. O selo "Novo" marca o que você ainda não viu.'],
            ]),
        ];
    }

    /**
     * Tutorial-padrão de um modal de encerramento (docs/PADRAO_TELAS.md §9.1): o modal tem `data-tour-modal="<chave>-encerrar"`
     * (ou `tour` no <x-ops.modal>), o passo a passo é <x-ops.finish-steps> e o rodapé fixo <x-ops.finish-bar> (com o <x-ops.finish-pending>). `$middle` = passos
     * próprios da atividade (campos que costumam faltar), entre o pedido do RI e o passo a passo.
     *
     * @param list<string> $routes
     * @param list<array{anchor: string, title: string, text: string, rule?: string, side?: string}> $middle
     */
    public static function finishTour(string $key, string $activity, array $routes, array $middle = [], int $version = 2): Tour
    {
        return new Tour("modal-{$key}-encerrar", self::TOPIC_CLOSURE, "Como encerrar: {$activity}", 'O passo a passo do que precisa estar pronto para encerrar (e entregar o RI).', $routes, '2027-06-30', [
            ['anchor' => 'encerrar.pedido', 'title' => 'O que foi pedido', 'text' => 'Num RI, comece pelo pedido: motivo e a descrição de quem pediu.', 'side' => 'bottom', 'optional' => true],
            ...$middle,
            ['anchor' => 'encerrar.passos', 'title' => 'Para encerrar', 'text' => 'O passo a passo mostra o que já está pronto (verde) e o que falta (amarelo), na ordem em que os campos aparecem na tela.', 'side' => 'top'],
            ['anchor' => 'encerrar.botoes', 'title' => 'Encerre', 'text' => 'O rodapé fica sempre à vista: mostra o próximo passo e quantos faltam. Ao encerrar, confirme no aviso; se faltar algo, ele diz o quê.', 'side' => 'top', 'rule' => 'Em RI, ao encerrar o RI é entregue e quem pediu valida.'],
        ], $version, "{$key}-encerrar", ['title' => "Encerrar: {$activity}", 'text' => 'Este tutorial mostra o passo a passo para encerrar a atividade.']);
    }

    public function find(string $key): ?Tour
    {
        foreach ($this->all() as $tour) {
            if ($tour->key === $key) {
                return $tour;
            }
        }

        return null;
    }

    /** @return list<Tour> */
    public function forRoute(?string $route): array
    {
        return array_values(array_filter($this->all(), fn (Tour $tour) => $route !== null && array_intersect([$route, '*'], $tour->routes) !== []));
    }
}
