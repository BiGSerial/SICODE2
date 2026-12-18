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

    public const TOPIC_HELP = 'Em todas as telas';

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
