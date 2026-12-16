# Guia do usuário — Pendências de Encerramento

## O que é uma pendência

Registra, de forma estruturada, por que uma Ordem não pode avançar e o que a parceira precisa fazer. Não altera o SAP nem as operações. Quando bloqueia a Ordem, ela fica em **Aguardando Parceira** e volta ao ponto anterior ao resolver a última pendência bloqueadora.

## Abrir (equipe interna)

Na **Gestão da Obra**, em **Enviar à parceira**, escolha categoria e subcategoria, empresa parceira, se é bloqueante, as Ordens envolvidas e descreva. Categorias: Material/MIGO pendente, Documentação/As-built, Medição, Depósito, Apontamento de horas/operações, Dados da obra e Outros. Categorias inativadas continuam visíveis nas pendências antigas.

## Fluxo

1. A equipe envia a pendência à parceira.
2. A parceira responde.
3. A equipe **valida**, **devolve** para correção (mesmo registro, novo ciclo) ou **resolve**.

Cada passo guarda data, autor, origem e mensagem, e aparece no chat da obra.

## Portal da parceira

- **Menu:** o item **Encerramento** ganha uma **bolinha vermelha** quando há pendência esperando você, e o link **Pendências** mostra a **quantidade** (aguardando resposta + devolvidas para correção).
- **Encerramento > Pendências:** lista só as pendências da sua empresa, com o tempo de espera de cada uma. Filtre por Nota/Ordem, situação e categoria. **Exportar Excel** gera a lista com os filtros da tela.
- **Ver pedido e responder:** abre a pendência por inteiro. Você lê o que o Encerramento pediu (descrição, **lista de exigências**, se a Ordem fica travada), o **motivo da devolução** quando ela volta para correção, o histórico com data de cada etapa e o tempo entre elas, e os arquivos já trocados.
- **Seu retorno:** responda **cada exigência** (Atendido, Não se aplica ou Não consigo atender; nos dois últimos a justificativa é obrigatória), escreva a mensagem e anexe as **evidências** (PDF, imagens, Excel, Word, CSV, TXT ou ZIP, até 10 MB cada). Depois de enviado, o retorno fica visível em modo leitura. **Exportar Excel** baixa o pedido, suas respostas e o histórico.
- **Encerramento > Meu histórico:** em quais obras e pendências você já respondeu, o que respondeu, quando, quantos anexos e o que aconteceu depois (aceita, devolvida, em validação ou aguardando). Filtros por busca, situação e período, e exportação em Excel.
- **Obra:** abra a obra para ver o chat. A parceira só vê mensagens marcadas como **Com parceira** e só de obras ligadas à sua empresa. Ela pode escrever no chat, mas não altera posse, status interno, SAP ou operações.
- **Quem observa (superadm):** vê as telas da parceira como **uma empresa por vez** (seletor no topo), em modo somente leitura, sem controles internos e sem responder em nome dela.

## Encerramento com Medição, Fiscalização e Desenho: RI

Pendência é só com a parceira. Para pedir correção a outra atividade, use **Abrir RI…** (menu de ações da Ordem ou Gestão da Obra): escolha para quem devolver, a categoria e o que corrigir. A obra fica travada até o RI ser encerrado. Acompanhe em **RIs solicitados**. Quem recebe resolve em **Meus RIs**, no menu da própria atividade.

## Em acompanhamento (despacho de Medição e Fiscalização)

No menu de **Despacho** da atividade, **Encerramento › Em acompanhamento** lista todas as Ordens do Encerramento, despachadas ou não, que estão em um status do usuário (SAP) ligado à atividade. A Ordem sai sozinha quando o status muda (até 5 minutos). Cada cartão no topo é um status e filtra a lista; há também filtros, busca em massa e Excel.

**Antecipar:** clique em **Despachar**, escolha o usuário da atividade, a categoria e o que precisa ser resolvido. Ele recebe um RI em **Meus RIs** e a linha passa a mostrar com quem está. A Ordem não fica travada. Quem a assumir no Encerramento vê o RI em **RIs solicitados** com o selo **Antecipado**, e é quem valida a entrega.

O botão só aparece se a gestão tiver ligado **Encerramento → sua atividade** em Configurações › Retorno interno.

### Como a gestão liga um status a um serviço
**Encerramento › Gestão do ciclo › Mapa de status por serviço**. Em cada serviço, marque os status que pertencem a ele e clique em **Salvar**. Um status só pode pertencer a **um** serviço: se já estiver em outro, aparece desabilitado com o nome do dono — libere-o lá primeiro. O número ao lado de cada status é quantas Ordens do Encerramento estão nele agora.

## Avisos

A parceira recebe sino e toast quando uma pendência é enviada ou devolvida e quando chega mensagem "Com parceira". A equipe é avisada quando a parceira responde ou escreve. No histórico da pendência, o Encerramento vê a resposta **por exigência** (atendido / não se aplica / não consigo, com a justificativa) e a quantidade de anexos.
