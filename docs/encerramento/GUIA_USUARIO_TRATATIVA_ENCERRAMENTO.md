# Guia do usuário — Tratativa de Encerramento

Para quem executa as Ordens (operador). Menu **ATIVIDADES > PÓS OBRA > SERVIÇO > ENCERRAMENTO**. Na barra lateral: **LISTA ENCERRAMENTO** (abas Minhas atividades e Atividades disponíveis), **ACOMPANHAMENTO** e **MEU HISTÓRICO** (suas Ordens já finalizadas ou encerradas, com o tipo P/M/F congelado).

## Minha atividade

Mostra as Ordens que estão com você (e a pilha da sua empresa). Filtre por **status**, **tipo (P/M/F)** ou busca. O selo **SAP** é só informativo; o selo de **tratativa** é o andamento interno. Gestores veem a carteira completa.

## Atividades disponíveis (auto-atribuição)

A aba/item **ATIVIDADES DISPONÍVEIS** só aparece se o despachante ligou a auto-atribuição. A lista traz Ordens disponíveis dos tipos liberados. Marque até 100, clique em assumir e confirme. Ordens que alguém pegou antes de você são recusadas no recibo. Quem assume não gera aviso para ninguém.

## Status da Ordem

| Status | Quando usar |
|---|---|
| Disponível | na pilha, ninguém assumiu |
| Atribuída | com um responsável |
| Em andamento | você começou a tratar |
| Pausa | parada temporária (**causa** e motivo obrigatórios; a causa — ex.: *Problema de comparação no EO* — mede o tempo parado no Painel analítico) |
| Aguardando Parceira | esperando retorno da parceira (motivo obrigatório; o envio de pendência faz isso automaticamente) |
| Depósito Bloqueado / Liberado | situação do depósito (bloqueado exige motivo) |
| Finalizado | você concluiu; falta o SAP encerrar |
| Aguardando | finalizada antes da hora (meta futura); espera a meta chegar |
| Encerrada / Cancelada | definidos pelo SAP, não por você |

Troque o status pelo botão de status da linha. Finalizado e Aguardando só podem voltar para Em andamento, com motivo.

## Finalizar

Pode finalizar quem é o responsável (ou gestor), com a Ordem em Atribuída, Em andamento, Pausa ou Depósito Liberado.

- **P e M**: a Ordem vira **Finalizado**. Ela só fica **Encerrada** quando o SAP mostrar ENTE/ENCE.
- **F (Meta Futura)**: só é possível se o despachante permitiu. Nesse caso a Ordem vai para **Aguardando** e, quando deixar de ser meta futura (rotina diária das 06:00), passa sozinha para **Finalizado**. Sem a permissão, a tela explica o bloqueio.

## Outras ações e lote

Na linha: assumir, iniciar, aguardar e devolver à pilha (devolver exige motivo). Em lote: marque as Ordens, escolha a ação, clique em **Ver prévia** e depois em **Confirmar**. O recibo lista cada Ordem processada ou recusada. Gestores também têm atribuir, transferir e prioridade.

## Gestão da Obra

Clique na Nota para abrir a obra. Ali você vê dados da obra e Ordens com status, e pode:

- **Conversar** no chat da obra, com anexos. Escolha **Interno** (só equipe) ou **Com parceira** (a parceira também vê).
- **Enviar pendência à parceira**: escolha categoria e subcategoria, empresa, se bloqueia a Ordem e quais Ordens; descreva o problema.
- **Validar, devolver ou resolver** a resposta da parceira.
- **Pedir prioridade** para a obra, com motivo. Só pode haver um pedido pendente por obra; o despachante decide.
- **Mudar status** e **finalizar** uma Ordem ou a obra toda (só as Ordens sob sua responsabilidade).

Você recebe aviso (sino e toast) quando uma Ordem é atribuída a você, a parceira responde, chega mensagem ou o pedido de prioridade é decidido.
