# Manual do usuário SICODE — Levantamento (Versão Despacho)

> **Para quem é:** quem despacha (distribui) as notas e OVs da atividade **Levantamento**, o levantamento de campo dos projetos.
> **O que você aprende:** achar uma nota pronta, atribuí-la com a **DD**, acompanhar o que foi despachado, corrigir um despacho, tratar transferências e **retornos internos (RI)**.
> **Existem duas versões deste manual:** Despacho (este) e Usuário de Serviço (quem faz o levantamento).

---

## 1. Visão geral: o caminho de uma nota

![Caminho de uma nota de Levantamento para o despacho: Lista, Atribuída, Em levantamento e Encerrada, com Desatribuir, Retornar e Transferência como desvios](img/fluxo-despacho-levantamento.svg)

*Fluxo da nota — em preto, o dia a dia; em laranja, as correções que o despacho faz no Controle.*

1. A nota chega à **Lista para Levantamento** quando está pronta para ser levantada.
2. Você **atribui** a nota, informando a **DD**: para a **pilha** de uma empresa ou **direto para uma pessoa**.
3. O usuário de serviço **inicia** o levantamento, preenche o formulário e **encerra** (veja o manual da Versão Usuário de Serviço).
4. Você acompanha tudo no **Controle de Levantamento** e corrige quando preciso. Notas que **voltam** de outras etapas aparecem no **Retorno interno (RI)**; pedidos de **transferência** feitos pelos usuários chegam à **Transferência**.

**Onde fica:** menu **Atividades** (topo) → **Levantamento** (lado Despacho). Na lateral esquerda aparecem:

| Item do menu | Para que serve |
|---|---|
| **Painel de Levantamento** | Indicadores da atividade |
| **Lista para Levantamento** | Ver as notas prontas e atribuí-las |
| **Controle de Levantamento** | Acompanhar o que já foi despachado e corrigir |
| **Transferência de Levantamento** | Tratar os pedidos de transferência feitos pelos usuários |
| **Retorno interno (RI) de Levantamento** | Atribuir as notas que voltaram de outras etapas. Os números coloridos mostram quantos retornos estão sem atribuição (vermelho) e em andamento (amarelo) |

Abaixo do menu há o painel **Ocupação**: mostra quantas pessoas estão no grupo, quem está online e a carga de cada uma (notas e OVs). Use-o para escolher para quem despachar sem sobrecarregar ninguém.

---

## 2. A Lista para Levantamento

![Lista para levantamento, com os elementos numerados](img/levantamento-despacho-01-lista.png)

*Figura 1 — Lista para Levantamento.*

### 2.1 Ferramentas da tela

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | **Buscar nota, pedido ou material** | Digite parte do texto e a lista filtra sozinha. |
| **2** | Botão de lista | **Busca em massa**: cole várias notas de uma vez (ver 2.4). |
| **3** | **Nota / OV / Ambos** | Mostra só notas, só OVs ou os dois. |
| **4** | **Só livres** | Esconde o que já tem dono. |
| **5** | **Filtros** | **Rubrica**, **Região**, **Regional** e **Município**. Cada filtro ativo vira uma etiqueta com **×**. |
| **6** | **Legenda** | Explica as cores das linhas (ver 2.2). |
| **7** | **Associar DD** | Vincula DDs a notas em lote (ver seção 3). |
| **8** | **Exportar Excel** | Gera a planilha da lista. |
| **9** | Caixa do cabeçalho | Marca todas as linhas da página. |
| **10** | **Atribuir** | Abre a janela de atribuição daquela nota (ver seção 4). |

Com algum filtro ativo aparece **Limpar tudo**. Os filtros ficam gravados no endereço da página.

### 2.2 O que significam as cores das linhas

![Legenda das cores da linha](img/levantamento-despacho-02-legenda.png)

*Figura 2 — Legenda aberta (botão 6 da Figura 1).*

| Cor | Situação | O que significa |
|---|---|---|
| Branca | **Livre** | Sem atividade aberta; pode ser atribuída. |
| Azul | **Com usuário** | Atribuída a um usuário e em andamento. |
| Âmbar | **Na pilha** | Na pilha da empresa, ainda sem usuário. |
| Verde | **Concluída** | Concluída há menos de 24 horas, aguardando o SAP. |
| Vermelha | **SAP pendente** | Concluída há 24 horas ou mais sem o SAP atualizar, ou informe rejeitado. |

### 2.3 Entendendo as colunas

| Coluna | O que é |
|---|---|
| **Nota** | Número da nota/OV. Podem aparecer selos: **Expressa** (nota expressa, prazo de execução de 45 dias), **MMGD** (micro e minigeração distribuída) e avisos de demanda jurídica. |
| **DD** | Número da DD vinculada à nota, ou traço quando ainda não há. |
| **Criada em** | Data de criação da nota. |
| **Pedido** | Número ou tipo do pedido. |
| **Rubrica** | Tipo da nota. |
| **Município** | Cidade. Quando falta o município na nota, aparece **Editar** para informá-lo. |
| **Grp1 / Grp2 / Grp4 / Grp5** | Grupos da nota (por exemplo, "Aéreo - Secund. BT"). |
| **Levantamentos** | Quantas vezes (**1x**, **2x**…) a nota já passou por este serviço, com a última pessoa que a encerrou. |
| **Status** | Código do status da nota no SAP. |
| **Prazo real** | Data de vencimento, já descontados os status que não contam prazo. **Verde:** 10 dias ou mais para vencer. **Âmbar:** de 6 a 9 dias. **Vermelho:** menos de 6 dias ou vencido. |
| **Situação** | Selo do prazo (por exemplo, **Em prazo**). |
| **Ação** | **Atribuir**, ou o nome de quem está com a nota. |

### 2.4 Buscar várias notas de uma vez

![Janela Buscar em massa](img/levantamento-despacho-03-busca-massa.png)

*Figura 3 — Busca em massa.*

1. Clique no botão **2** da Figura 1.
2. Cole as notas (uma por linha, ou separadas por espaço, vírgula ou ponto e vírgula).
3. Para achar notas que **já saíram da lista**, ligue **Buscar em qualquer status**. O SICODE avisa que o filtro de status será ignorado; as regras de contrato e de acesso continuam valendo.
4. Clique em **Aplicar busca**. **Limpar** apaga o texto; **Cancelar** sai.

---

## 3. Associar DD

A **DD** é exigida para despachar um Levantamento. Quando a nota ainda não tem DD, você pode vinculá-la antes ou na hora de atribuir.

![Janela Associar DD](img/levantamento-despacho-06-associar-dd.png)

*Figura 4 — Associar DD em lote.*

1. Clique em **Associar DD** (botão **7** da Figura 1).
2. Escreva, **uma associação por linha**, o número da **Nota/OV** e o número da **DD**, só com números. Pode separar por espaço, TAB, ponto e vírgula ou vírgula. Exemplos: `4001123232 14034330`, `4001123232;14034330`, `4001123232,14034330`.
3. Clique em **Associar DD**. **Limpar** apaga o texto; **Cancelar** sai.

> ⚠ **A associação informada aqui é soberana.** Se a DD já estiver em outra Nota/OV, o SICODE **move** a DD para a Nota/OV que você informou. Se já estiver na própria Nota/OV, o vínculo é mantido.

---

## 4. Atribuir (despachar) notas

### 4.1 Uma nota

1. Na linha da nota, clique em **Atribuir**.
2. Abre a janela **Despachar Levantamento**, com a quantidade de notas selecionadas.
3. Escolha o **Destino**:
   - **Pilha:** a nota vai para a pilha de uma empresa, e alguém da empresa a assume.
   - **Individual:** a nota vai direto para uma pessoa.
4. Escolha a **Empresa**. No destino **Individual**, escolha também o **Usuário** (o campo só abre depois de escolher a empresa).
5. Em **Itens para despacho**, informe a **DD** de cada nota. A janela avisa "**Informe a DD exigida para esta atividade**".
6. Clique em **Despachar**. **Cancelar** fecha sem fazer nada.

![Janela Despachar, destino Pilha](img/levantamento-despacho-04-atribuir-pilha.png)

*Figura 5 — Destino Pilha: escolha a empresa e informe a DD.*

![Janela Despachar, destino Individual](img/levantamento-despacho-05-atribuir-individual.png)

*Figura 6 — Destino Individual: escolha a empresa e a pessoa.*

### 4.2 Várias notas de uma vez

1. Marque as caixinhas das linhas (ou a do cabeçalho).
2. Na **barra de seleção** que aparece na parte de baixo da tela, clique em **Atribuir selecionadas** (ou **Exportar selecionadas**).
3. A janela abre com todas as notas na lista de itens. Informe a DD de cada uma, escolha o destino e a empresa, e clique em **Despachar**.

---

## 5. O Controle de Levantamento

![Controle de levantamento, com os elementos numerados](img/levantamento-despacho-07-controle.png)

*Figura 7 — Controle de Levantamento.*

O Controle mostra **o que já foi despachado**: quem está com cada nota, há quantos dias e como está o prazo. Aqui **não se despacha**: só se acompanha e se corrige. Para despachar, use **Ir para a Lista para Levantamento**.

### 5.1 O painel e os filtros

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | **Cartões de status** | **Em controle** (total), **Atribuído** e **Em pausa**. Clique num cartão para ligar ou desligar o status no filtro. |
| **2** | **Buscar** | Procura por nota, ordem, rubrica ou usuário. |
| **3** | **Filtros** | **Usuário**, **Status**, **Região**, **Regional** e **Município**. |
| **4** | **DD em massa** | Associa DDs a várias notas do controle (ver 5.4). |
| **5** | **Exportar Excel** | Gera a planilha. |
| **6** | Menu da linha (⋮) | Ações daquela nota (ver 5.3). |
| **7** | **Status** | Situação da produção. Clique para ver o histórico. |

### 5.2 Entendendo as colunas e as cores

| Coluna | O que é |
|---|---|
| **Despachante** | Quem despachou e a empresa dele. |
| **Nota** | Número da nota. Pode ter **Prioridade** (clique para ver o motivo) e o selo **RI** (retorno interno; clique para ver). |
| **DD** | Número da DD, ou **Sem DD**. |
| **Rubrica / Município / Grupo 2** | Tipo da nota, cidade e grupo. |
| **Usuário** | Pessoa que está com a nota e a empresa dela. |
| **Com o usuário** | Dias desde que a nota está com a pessoa. |
| **Prazo real** | Criação da nota + 30 dias, e dias corridos desde a criação. **Verde** até 20 dias, **âmbar** até 30, **vermelho** acima. |
| **Despachada** | Data do despacho e dias corridos desde então. **Verde** até 21 dias, **âmbar** até 30, **vermelho** acima. |
| **Atribuída** | Data em que foi atribuída à pessoa e dias corridos desde então. **Verde** até 7 dias, **âmbar** até 9, **vermelho** acima. |
| **Status** | **Atribuído**, **Em pausa** etc. |

### 5.3 Ações da linha (menu ⋮)

![Menu da linha](img/levantamento-despacho-08-menu-linha.png)

*Figura 8 — Menu da linha. As opções mudam conforme a nota.*

| Ação | O que faz |
|---|---|
| **Priorizar** / **Remover prioridade** | Marca ou desmarca a nota como prioritária. Ao priorizar, o **motivo** é obrigatório. |
| **Ver prioridade** | Mostra o motivo da prioridade (só em notas prioritárias). |
| **Ver Retorno Interno** | Mostra os dados do retorno interno (só em notas de RI). |
| **Atribuir** | Em nota sem usuário, abre a janela de atribuição. |
| **Desatribuir** | Tira a nota da pessoa. |
| **Retornar** | Reabre uma atividade **já finalizada** e a devolve ao usuário, com status **Atribuído**. |
| **Editar** | Abre a janela de transferência e de nova atribuição. |
| **Remover atividade** | Apaga a atividade. Use com cuidado. |
| **Remover transferência** | Cancela um pedido de transferência pendente. |

**Desatribuir.** Pergunta "Deseja realmente desatribuir o usuário *(nome)* de *(nota)*?". **Sim, Desatribuir** executa; **Não, Cancele** desiste.

![Confirmação de desatribuição](img/levantamento-despacho-09-desatribuir.png)

*Figura 9 — Confirmar desatribuição.*

**Remover atividade.** Avisa que, ao remover, você estará **removendo a produção** e que ela será **removida do log do BI**. Só confirme (**Sim, Remova**) com certeza; **Não, Cancele** mantém tudo.

![Confirmação de remoção de atividade](img/levantamento-despacho-10-remover-atividade.png)

*Figura 10 — Remover atividade.*

**Editar.** Mostra os **dados atuais** (município, rubrica, grupo, descrição, data de atribuição, usuário e empresa atuais) e o **novo destino**. Escolha **Empresa** e **Usuário** e use **Transferir** (passa a produção para o novo destino; **o usuário original perde a produção que tiver realizado**) ou **Nova atribuição** (cria uma nova produção da mesma nota para o destino). A caixa **Retorno interno** marca o despacho como retorno interno. **Cancelar** fecha sem alterar.

![Janela Editar](img/levantamento-despacho-11-editar.png)

*Figura 11 — Editar: dados atuais e novo destino.*

**Priorizar.** Abre **Definir prioridade**: descreva o **motivo** (obrigatório). A informação fica visível só para essa produção enquanto ela estiver ativa, exceto se a prioridade for global; todas as priorizações ficam registradas na nota.

![Janela Definir prioridade](img/levantamento-despacho-13-priorizar.png)

*Figura 12 — Definir prioridade.*

**Retornar.** Pergunta "Deseja retornar *(nota)* para *(nome)*?". Com **Sim, Retorne**, a atividade finalizada volta ao usuário (status **Atribuído**) para ser refeita.

**Remover transferência.** Pergunta "Deseja cancelar transferência de *(nota)*?"; **Sim, Cancelar** cancela o pedido e **Não, Abortar** desiste.

### 5.4 DD em massa

![Associação de DD em massa](img/levantamento-despacho-15-dd-massa.png)

*Figura 13 — DD em massa no Controle.*

O botão **DD em massa** abre a **Associação de DD em Massa para Levantamento**. Use como na seção 3 e clique em **Associar em Massa**.

---

## 6. Transferência de Levantamento

![Transferência de Levantamento](img/levantamento-despacho-16-transferencia.png)

*Figura 14 — Transferência de Levantamento (sem pedidos no momento).*

Quando um usuário **pede para transferir** uma nota, o pedido chega aqui, em **Aguardando liberação de transferência**. Você pode escolher quantos registros ver por página (**25**, **50**, **100**, **250** ou **500**). Sem pedidos, aparece "Sem solicitações de transferência em Levantamento".

Cada linha mostra **Serviço**, **Nota**, **Região**, **Município**, **Para** (quem vai receber), **Motivo**, **Status**, **Data da transferência** e **Nova DD**.

- **Confirmar transferência:** o SICODE pergunta como tratar a DD: **manter o mesmo número de DD**, **usar a DD informada** em *Nova DD* ou **transferir sem DD**. Se a DD informada já estiver ligada a outra nota (já atribuída a alguém ou ainda não despachada), aparece **Erro de associação** e a transferência não segue.
- **Cancelar transferência:** pergunta "Você deseja cancelar a transferência da Nota…?" e encerra o pedido.
- **Despachar:** escolha **Empresa** e **Usuário** do destino.
- **Relacionar DD em massa:** informe, uma por linha, "número da nota, espaço, número da DD".

---

## 7. Retorno interno (RI)

![Retorno interno de levantamento](img/levantamento-despacho-17-ri.png)

*Figura 15 — Retorno interno de levantamento.*

Aqui ficam os **retornos internos (RI) aguardando atribuição**: notas que voltaram de outra etapa para serem refeitas. Marque as linhas para **atribuir em massa** ou use o botão de cada linha.

- Filtre pela **origem** do retorno: **Todas**, **Contratação**, **Análise de Projeto**, **Viabilidade**, **Órgão Externo** ou **Sem atribuição**; e por **Rubrica**, **Região**, **Regional** e **Município**.
- Colunas: **Nota** (com o selo **RI**), **Origem** (a etapa de onde voltou e quem enviou), **Arquivos** (pasta com os arquivos), **Local** (município e rubrica), **Material** (descrição e grupo), **Categoria** (o que fazer, por exemplo *Alterar projeto* ou *Refazer levantamento*), **Enviado** (data e hora), **Em atividade** (há quanto tempo), **Status**, **Responsável** e **Ação**.
- O botão **Atribuir** aparece nos retornos **Aguardando Atribuição**; nos já atribuídos aparece **Trocar**, para mudar o responsável.
- **Legenda** e **Exportar Excel** funcionam como nas outras telas.

![Atribuir retorno interno](img/levantamento-despacho-18-ri-atribuir.png)

*Figura 16 — Atribuir um retorno interno.*

---

## 8. Glossário

| Termo | O que é |
|---|---|
| **Nota / OV** | Número do serviço no SAP (nota) ou da ordem de venda (OV). |
| **DD** | Número que vincula a nota ao despacho do levantamento; é exigido para despachar. |
| **Pilha** | Fila da empresa: notas despachadas para a empresa, ainda sem pessoa. |
| **RI** | Retorno interno: nota que voltou de outra etapa para ser refeita. |
| **Expressa** | Nota com prazo de execução de 45 dias. |
| **MMGD** | Micro e minigeração distribuída. |
| **Prazo real** | Prazo de vencimento, já descontados os status que não contam. |

---

## 9. Dúvidas frequentes

**A nota não aparece na Lista.** Ela pode já estar despachada (veja no **Controle**) ou ter saído da lista. Use a **busca em massa** com **Buscar em qualquer status**.

**O SICODE pede a DD.** Em Levantamento a DD é exigida. Informe na janela de atribuição ou use **Associar DD** antes.

**A DD estava em outra nota.** A associação é soberana: a DD foi movida para a nota informada. Confira as duas notas.

**Atribuí para a pessoa errada.** No **Controle**, use **Desatribuir** ou **Editar → Transferir**.

**Quero que uma nota seja feita primeiro.** Use **Priorizar** e escreva o motivo.

**Não consigo escolher o usuário.** Escolha antes a **Empresa**.

---

## Resumo em 30 segundos

1. **Lista para Levantamento** → ache a nota → **Atribuir** → escolha **Pilha** ou **Individual**, a **Empresa**, informe a **DD** → **Despachar**.
2. **Controle de Levantamento** → acompanhe pelos cartões e pelas cores dos prazos.
3. Corrija no menu ⋮: **Desatribuir**, **Retornar**, **Editar**, **Priorizar**.
4. Trate **Transferência** e **Retorno interno (RI)** quando houver pedidos.

---

## Controle de versões

| Versão | Data | Descrição | Autor |
|---|---|---|---|
| 0.1 | 11/11/2026 | Primeira versão: Lista, Associar DD, atribuição, Controle, Transferência e Retorno interno. O Painel de Levantamento ainda não está descrito. | Will Oliveira |
