# Manual do usuário SICODE — Publicação (Versão Despacho)

> **Para quem é:** quem despacha (distribui) os informes da atividade **Publicação**, a publicação das obras concluídas.
> **O que você aprende:** achar um informe liberado, atribuí-lo a uma empresa ou a uma pessoa, acompanhar o que foi despachado e corrigir um despacho.
> **Existem duas versões deste manual:** Despacho (este) e Usuário de Serviço (quem publica).

---

## 1. Visão geral: o caminho de uma nota

![Caminho de um informe de Publicação para o despacho: Lista, Atribuída, Em publicação e Finalizada, com Desatribuir e Retornar como voltas](img/fluxo-despacho-publicacao.svg)

*Fluxo — em preto, o dia a dia; em laranja, as correções que o despacho faz no Controle.*

1. O informe chega à **Lista para Publicação** quando está **liberado para publicação**. Em Publicação, o que se despacha é o **informe** (uma nota pode ter mais de um).
2. Você **atribui**: para a **pilha** de uma empresa ou **direto para uma pessoa**, e confirma o despacho.
3. O usuário de serviço **inicia** a publicação, preenche o formulário e **encerra** (veja o manual da Versão Usuário de Serviço).
4. Você acompanha tudo no **Controle de Publicação** e corrige quando preciso.

**Onde fica:** menu **Atividades** (topo) → **Publicação** (lado Despacho). Na lateral esquerda aparecem:

| Item do menu | Para que serve |
|---|---|
| **Lista para Publicação** | Ver os informes liberados e atribuí-los |
| **Controle de Publicação** | Acompanhar o que já foi despachado e corrigir |
| **Informes de obra** | Abre a consulta de informes de obra, fora do escopo deste manual |

Abaixo do menu há o painel **Ocupação**: mostra quantas pessoas estão no grupo, quem está online e a carga de cada uma (notas e OVs). Use-o para escolher para quem despachar sem sobrecarregar ninguém.

---

## 2. A Lista para Publicação

![Lista para publicação, com os elementos numerados](img/publicacao-despacho-01-lista.png)

*Figura 1 — Lista para Publicação.*

A lista mostra "**Notas e OVs com informe liberado para publicação**". O rodapé do título informa quantos registros há e que o informe é "**publicável por OP20 liberada**".

### 2.1 Ferramentas da tela

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | **Buscar nota, material ou pedido** | Digite parte do texto e a lista filtra sozinha. |
| **2** | Botão de lista | **Busca em massa**: cole várias notas de uma vez (ver 2.4). |
| **3** | **Nota / OV / Ambos** | Mostra só notas, só OVs ou os dois. |
| **4** | **Só livres** | Esconde o que já tem dono. |
| **5** | **Filtros** | **Empreiteira**, **Rubrica**, **Região**, **Regional** e **Município**. Cada filtro ativo vira uma etiqueta com **×**. |
| **6** | **Legenda** | Explica as cores das linhas (ver 2.2). |
| **7** | **Exportar Excel** | Gera a planilha da lista. |
| **8** | Caixa do cabeçalho | Marca todas as linhas da página. |
| **9** | **Atribuir** | Abre a janela de atribuição daquele informe (ver seção 3). |

Com algum filtro ativo aparece **Limpar tudo**. Os filtros ficam gravados no endereço da página.

### 2.2 O que significam as cores das linhas

![Legenda das cores da linha](img/publicacao-despacho-02-legenda.png)

*Figura 2 — Legenda aberta (botão 6 da Figura 1).*

| Cor | Situação | O que significa |
|---|---|---|
| Branca | **Livre** | Sem atividade aberta; pode ser atribuída. |
| Azul | **Com usuário** | Atribuída a um usuário e em andamento; o nome aparece no lugar do botão. |
| Âmbar | **Na pilha** | Na pilha da empresa, ainda sem usuário. |
| Verde | **Concluída** | Concluída há menos de 24 horas, aguardando o SAP. |
| Vermelha | **SAP pendente** | Concluída há 24 horas ou mais sem o SAP atualizar, ou informe rejeitado. |

### 2.3 Entendendo as colunas

| Coluna | O que é |
|---|---|
| **Nota** | Número da nota/OV, com o número do **Informe #** embaixo. Podem aparecer os selos **Expressa** (prazo de execução de 45 dias), **Só SMC** (há informe de digitação, mas ainda não há informe final) e avisos de demanda jurídica. |
| **Inf. digitação** | Informe de digitação (SMC), ou traço. |
| **Rubrica / Material / Pedido** | Tipo da nota, descrição do material e pedido. |
| **Empresa / Município** | Empresa executora e cidade. |
| **Execução** | Data de execução da obra. |
| **Informe** | Data e hora do informe e há quantos dias (por exemplo, "50 dia(s)"). |
| **Status** | Código do status da nota no SAP, e o centro quando houver. |
| **Vencimento** | Prazo. **Verde** acima de 15 dias, **âmbar** até 15 dias, **vermelho** vencido. |
| **Ação** | **Atribuir**, ou o nome de quem está com o informe. |

### 2.4 Buscar várias notas de uma vez

![Janela Buscar em massa](img/publicacao-despacho-03-busca-massa.png)

*Figura 3 — Busca em massa.*

1. Clique no botão **2** da Figura 1.
2. Cole as notas ou ordens (uma por linha, ou separadas por espaço, vírgula ou ponto e vírgula).
3. Para achar informes que **já saíram da lista**, ligue **Buscar em qualquer status**.
4. Clique em **Aplicar busca**. **Limpar** apaga o texto; **Cancelar** sai.

---

## 3. Atribuir (despachar) informes

### 3.1 Um informe

1. Na linha do informe, clique em **Atribuir**.
2. Abre a janela **Despachar Publicação**, com a quantidade de informes selecionados.
3. Escolha o **Destino**:
   - **Pilha:** o informe vai para a pilha de uma empresa, e alguém da empresa o assume.
   - **Individual:** o informe vai direto para uma pessoa.
4. Escolha a **Empresa**. No destino **Individual**, escolha também o **Usuário** (use **Buscar usuário** para achar pelo nome; o campo só abre depois de escolher a empresa).
5. Confira **Itens para despacho**: nota, descrição, número do informe (a letra **F** indica informe final) e **Escopo**. A janela avisa "**Esta atividade não utiliza DD no despacho**": em Publicação não há campo de DD.
6. Clique em **Despachar**. **Cancelar** fecha sem fazer nada.
7. O SICODE pede uma **última confirmação**: "Você está prestes a despachar *N* informe(s) para *(pessoa)* da *(empresa)*. Revise os itens abaixo e clique em Confirmar despacho." Clique em **Confirmar despacho**, ou em **Voltar** para corrigir.

![Janela Despachar, destino Pilha](img/publicacao-despacho-04-atribuir-pilha.png)

*Figura 4 — Destino Pilha: escolha a empresa.*

![Janela Despachar, destino Individual](img/publicacao-despacho-05-atribuir-individual.png)

*Figura 5 — Destino Individual: escolha a empresa e a pessoa.*

![Confirmar despacho](img/publicacao-despacho-06-confirmar-despacho.png)

*Figura 6 — Confirmar despacho.*

### 3.2 Vários informes de uma vez

1. Marque as caixinhas das linhas (ou a do cabeçalho).
2. Na **barra de seleção** que aparece na parte de baixo da tela, clique em **Atribuir selecionadas** (ou **Exportar selecionadas**).
3. A janela abre com todos os informes na lista de itens. Escolha o destino e a empresa e confirme como na seção anterior.

---

## 4. O Controle de Publicação

![Controle de publicação, com os elementos numerados](img/publicacao-despacho-07-controle.png)

*Figura 7 — Controle de Publicação.*

O Controle mostra **o que já foi despachado**: quem está com cada nota, há quantos dias e como está o prazo. Aqui **não se despacha**: só se acompanha e se corrige. Para despachar, use **Ir para a Lista para Publicação**.

### 4.1 O painel e os filtros

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | **Cartões de status** | **Em controle** (total), **Não atribuído**, **Atribuído**, **Em pausa** e **Finalizado**. Clique num cartão para ligar ou desligar o status no filtro. |
| **2** | **Buscar** | Procura por nota, material ou rubrica. O botão ao lado faz busca em massa. |
| **3** | **Filtros** | **Empreiteira**, **Usuário**, **Status**, **Rubrica**, **Região**, **Regional** e **Município**; mais **Nota / OV / Ambos**. |
| **4** | **Ações em massa** | Ações sobre as linhas marcadas (ver 4.4). |
| **5** | **Exportar Excel** | Gera a planilha. |
| **6** | Menu da linha (⋮) | Ações daquele informe (ver 4.3). |
| **7** | **Status** | Situação da produção. Clique para ver o histórico. |

### 4.2 Entendendo as colunas

| Coluna | O que é |
|---|---|
| **Nota** | Número da nota. Pode ter **Prioridade** (clique para ver o motivo), o selo **RI** (retorno interno), **Só SMC** e **Informe em revisão** ("o informe foi rejeitado e está em revisão"). |
| **Inf. digitação / Ordem** | Informe de digitação e número(s) da ordem. |
| **Rubrica / Material / Município / Empresa** | Tipo da nota, material, cidade e empresa. |
| **Responsável** | Pessoa que está com o informe. |
| **Despachado** | Quando foi despachado e há quantos dias. |
| **Atribuído** | Quando foi atribuído à pessoa e há quantos dias. |
| **Vencimento** | Prazo de vencimento e quantos dias vencidos. |
| **Status** | **Atribuído**, **Rejeitado**, **Em pausa** ou **Finalizado**. |

### 4.3 Ações da linha (menu ⋮)

![Menu da linha](img/publicacao-despacho-09-menu-linha.png)

*Figura 8 — Menu da linha. As opções mudam conforme o informe.*

| Ação | O que faz |
|---|---|
| **Priorizar** / **Remover prioridade** | Marca ou desmarca como prioritário. Ao priorizar, o **motivo** é obrigatório. |
| **Ver prioridade** | Mostra o motivo, quem priorizou e quando. |
| **Ver Retorno Interno** | Mostra os dados do retorno interno (só em RI). |
| **Atribuir** | Em informe sem usuário, abre a janela de atribuição. |
| **Desatribuir** | Tira o informe da pessoa e o devolve à Lista. |
| **Retornar** | Reabre uma atividade **já finalizada** e a devolve ao usuário. |
| **Editar** | Abre a janela de transferência e de nova atribuição. |
| **Remover atividade** | Apaga a atividade. Use com cuidado. |
| **Remover transferência** | Cancela um pedido de transferência pendente. |

**Desatribuir.** Pergunta "Deseja realmente desatribuir o usuário *(nome)* de *(nota)*?". **Sim, Desatribuir** executa; **Não, Cancele** desiste.

![Confirmação de desatribuição](img/publicacao-despacho-10-desatribuir.png)

*Figura 9 — Confirmar desatribuição.*

**Editar.** Mostra os **dados atuais** (município, rubrica, grupo, descrição, data de atribuição, usuário e empresa atuais) e o **novo destino**. Escolha **Empresa** e **Usuário** e use **Transferir** (passa a produção para o novo destino; **o usuário original perde a produção que tiver realizado**) ou **Nova atribuição** (cria uma nova produção da mesma nota para o destino). A caixa **Retorno interno** marca o despacho como retorno interno. **Cancelar** fecha sem alterar.

![Janela Editar](img/publicacao-despacho-11-editar.png)

*Figura 10 — Editar: dados atuais e novo destino.*

**Priorizar.** Abre **Definir prioridade**: descreva o **motivo** (obrigatório). A informação fica visível só para essa produção enquanto ela estiver ativa, exceto se a prioridade for global; todas as priorizações ficam registradas na nota.

![Janela Definir prioridade](img/publicacao-despacho-13-priorizar.png)

*Figura 11 — Definir prioridade.*

**Ver prioridade.** Mostra o **motivo da prioridade**, quem a definiu e a data e hora.

![Motivo da prioridade](img/publicacao-despacho-14-ver-prioridade.png)

*Figura 12 — Motivo da prioridade.*

**Retornar.** Pergunta "Deseja retornar *(nota)* para *(nome)*?". Com **Sim, Retorne**, a atividade finalizada volta ao usuário para ser refeita.

![Confirmação de retorno](img/publicacao-despacho-15-retornar.png)

*Figura 13 — Retornar atividade.*

**Remover atividade.** Avisa que, ao remover, você estará **removendo a produção** e que ela será **removida do log do BI**. Só confirme (**Sim, Remova**) com certeza.

![Confirmação de remoção de atividade](img/publicacao-despacho-12-remover-atividade.png)

*Figura 14 — Remover atividade.*

### 4.4 Ações em massa

![Menu Ações em massa](img/publicacao-despacho-08-acoes-massa.png)

*Figura 15 — Ações em massa (botão 4 da Figura 7).*

Marque as linhas e abra **Ações em massa**:

| Ação | O que faz |
|---|---|
| **Atribuir em massa** | Troca o responsável, mesmo de quem já tem. Não vale para **Finalizado** nem **Em pausa**. |
| **Desatribuir em massa** | Devolve para a Lista para Publicação. Não vale para **Finalizado** nem **Em pausa**. |
| **Forçar e ignorar a pausa** | Opção para que as ações em massa passem por cima da pausa. |
| **Priorizar em massa** | Um único motivo vale para todas as selecionadas. |
| **Despriorizar em massa** | Remove a prioridade das selecionadas. |

### 4.5 Exportar Excel

**Exportar Excel** gera a planilha com os filtros da tela, em segundo plano; o SICODE avisa por **notificação** quando estiver pronta.

---

## 5. Glossário

| Termo | O que é |
|---|---|
| **Nota / OV** | Número do serviço no SAP (nota) ou da ordem de venda (OV). |
| **Informe** | Relatório da obra; é a unidade que se despacha em Publicação. A letra **F** indica informe final. |
| **OP20** | Operação 0020 da ordem no SAP; o informe fica publicável quando ela é liberada. |
| **SMC / Inf. digitação** | Informe de digitação; **Só SMC** indica que há esse informe, mas ainda não o final. |
| **Expressa** | Nota com prazo de execução de 45 dias. |
| **Pilha** | Fila da empresa: informes despachados para a empresa, ainda sem pessoa. |
| **RI** | Retorno interno: nota que voltou de outra etapa para ser refeita. |

---

## 6. Dúvidas frequentes

**O informe não aparece na Lista.** Ele pode já estar despachado (veja no **Controle**) ou ainda não estar liberado. Use a **busca em massa** com **Buscar em qualquer status**.

**Atribuí para a pessoa errada.** No **Controle**, use **Desatribuir** ou **Editar → Transferir**.

**A pessoa já finalizou e preciso reabrir.** No **Controle**, use **Retornar** na linha **Finalizado**.

**Quero que uma nota seja feita primeiro.** Use **Priorizar** e escreva o motivo.

**Não consigo escolher o usuário.** Escolha antes a **Empresa**.

**Cliquei em Despachar e nada mudou.** Falta a **última confirmação**: clique em **Confirmar despacho**.

---

## Resumo em 30 segundos

1. **Lista para Publicação** → ache o informe → **Atribuir** → **Pilha** ou **Individual**, **Empresa** (e usuário) → **Despachar** → **Confirmar despacho**.
2. **Controle de Publicação** → acompanhe pelos cartões de status e pelo vencimento.
3. Corrija no menu ⋮: **Desatribuir**, **Retornar**, **Editar**, **Priorizar**.

---

## Controle de versões

| Versão | Data | Descrição | Autor |
|---|---|---|---|
| 0.1 | 11/11/2026 | Primeira versão: Lista, atribuição, Controle e ações. A tela "Informes de obra" não está descrita. | Will Oliveira |
