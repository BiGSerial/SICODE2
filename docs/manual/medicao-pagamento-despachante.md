# Manual do usuário SICODE — Medição/Pagamento (Versão Despachante)

> **Para quem é:** quem despacha (distribui) as notas e OVs da atividade **Pagamento**, a medição das obras.
> **O que você aprende:** achar uma nota pronta, atribuí-la a uma empresa ou a uma pessoa, acompanhar o que foi despachado, corrigir um despacho e consultar D5, cancelamentos e a caixa do Encerramento.
> **Existem três versões deste manual:** Despachante (este), Usuário de Serviço (quem mede) e Despachante Contratado (parceira).

---

## 1. Visão geral: o caminho de uma nota

![Caminho de uma nota de Pagamento para o despachante: Lista, Atribuída, Em execução e Finalizada, com Desatribuir e Re-atribuir como voltas](img/fluxo-despacho-pagamento.svg)

*Fluxo da nota — em preto, o que acontece no dia a dia; em laranja, as correções que só o despachante faz no Controle.*

1. A nota chega à **Lista para Pagamento** quando está pronta para ser medida.
2. Você **atribui** a nota: para a **pilha** de uma empresa (alguém da empresa assume) ou **direto para uma pessoa**.
3. O usuário de serviço **inicia** a medição, preenche o formulário e **encerra**. Esse trabalho é descrito no manual da Versão Usuário de Serviço.
4. Você acompanha tudo no **Controle de Pagamento** e, quando precisar, **desatribui**, **re-atribui**, **transfere** ou **prioriza**.

**Onde fica:** menu **Atividades** (topo) → **Pagamento** (lado Despacho). Na lateral esquerda aparecem:

| Item do menu | Para que serve |
|---|---|
| **Lista para Pagamento** | Ver as notas prontas e atribuí-las |
| **Controle de Pagamento** | Acompanhar o que já foi despachado e corrigir |
| **Transferência de Pagamento** | Mover notas entre empresas e pessoas, em lote |
| **Aguardando D5** | Notas D5 à espera de criação e seu andamento |
| **Cancelamento** | Fila, categorias e histórico dos pedidos de cancelamento |
| **Encerramento** | Caixa de consulta das ordens que o Encerramento enviou para Medição |

Abaixo do menu há o painel **Ocupação**: mostra quantas pessoas estão no grupo, quem está online e a carga de cada uma (quantidade de notas e de OVs). Use-o para escolher para quem despachar sem sobrecarregar ninguém.

---

## 2. A Lista para Pagamento

![Lista para pagamento, com os elementos numerados](img/despacho-01-lista.png)

*Figura 1 — Lista para Pagamento.*

### 2.1 Ferramentas da tela

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | **Buscar nota ou ordem** | Digite parte do número e a lista filtra sozinha. |
| **2** | Botão de lista | **Busca em massa**: cole várias notas ou ordens de uma vez (ver 2.4). |
| **3** | **Nota / OV / Ambos** | Mostra só notas, só OVs ou os dois. |
| **4** | **Só livres** | Esconde o que já tem dono e mostra só o que ninguém assumiu. |
| **5** | **Somente D5** | Mostra só as notas que têm D5. |
| **6** | **Filtros** | **Empreiteira**, **Rubrica**, **Região**, **Regional** e **Município**. Marque uma ou mais opções; cada filtro ativo vira uma etiqueta com **×**. |
| **7** | **Legenda** | Explica as cores das linhas (ver 2.2). |
| **8** | **Exportar Excel** | Gera a planilha da lista (ver 4.6). |
| **9** | Caixa do cabeçalho | Marca todas as linhas da página para atribuir em lote. |
| **10** | **Atribuir** | Abre a janela de atribuição daquela nota (ver seção 3). |

Quando há algum filtro ativo, aparece **Limpar tudo**. Os filtros ficam gravados no endereço da página: copie o endereço do navegador para mandar a mesma visão a um colega.

### 2.2 O que significam as cores das linhas

![Legenda das cores da linha](img/despacho-02-legenda.png)

*Figura 2 — Legenda aberta (botão 7 da Figura 1).*

| Cor | Situação | O que significa |
|---|---|---|
| Branca | **Livre** | Sem atividade aberta; pode ser atribuída. |
| Azul | **Com usuário** | Atribuída a um usuário e em andamento. O nome aparece no lugar do botão. |
| Âmbar | **Na pilha** | Está na pilha da empresa, ainda sem usuário. |
| Verde | **Concluída** | Concluída há menos de 24 horas, aguardando o SAP atualizar. |
| Vermelha | **SAP pendente** | Concluída há 24 horas ou mais e o SAP não atualizou, ou o informe foi rejeitado. |

### 2.3 Entendendo as colunas

| Coluna | O que é |
|---|---|
| **Tipo** | **Final** (informe final) ou **Parcial** (informe parcial). Abaixo, o escopo do informe final (por exemplo, **Rede**). |
| **Nota** | Número da nota/OV. Quando a nota tem D5, o número vem dentro de um selo **D5**. Abaixo podem aparecer **Informe #**, **Parcial #** e avisos (informe cancelado, demanda jurídica). Clique no número para copiá-lo. |
| **Ordem** | Número(s) da ordem no SAP. |
| **Valor ADS** | Valor do informe (ou da parcial). O rodapé soma o valor da página. |
| **Operações 30 · 40 · 50** | Situação, no SAP, das operações 0030, 0040 e 0050 de cada ordem (siglas como **LIB** e **CONF**). Passe o mouse para ver o texto. |
| **Centro** | Centro da ordem. |
| **Empresa** | Empresa do informe e município. |
| **Final OP20** | Data real de fim da operação 0020, confirmada no SAP. |
| **Saldo PEP** | Saldo disponível do PEP da ordem. **Dê um duplo clique** no valor para consultar o PEP. Verde é saldo positivo; vermelho, negativo. |
| **ADS** | Data de entrega da ADS e há quantos dias. |
| **Fiscalizado** | Data da fiscalização (na parcial, a fiscalização + 5 dias). |
| **Vencimento** | Prazo de medição e quantos dias faltam ou venceram. |
| **Ação** | **Atribuir**, ou o nome de quem está com a nota. |

### 2.4 Buscar várias notas de uma vez

![Janela Buscar em massa](img/despacho-03-busca-massa.png)

*Figura 3 — Busca em massa.*

1. Clique no botão **2** da Figura 1.
2. Cole as notas ou ordens, uma por linha, ou separadas por espaço, vírgula ou ponto e vírgula.
3. Se precisar achar notas que **já saíram da lista**, ligue **Buscar em qualquer status**. O SICODE avisa que o filtro de status será ignorado; as regras de contrato e de acesso continuam valendo.
4. Clique em **Aplicar busca**. **Limpar** apaga o texto; **Cancelar** sai sem buscar.

### 2.5 Como ler os prazos

As datas ganham cor conforme o prazo. Passe o mouse sobre a data para ver a explicação.

| Coluna | Verde | Âmbar | Vermelho |
|---|---|---|---|
| **ADS** (há quantos dias foi entregue) | até 14 dias | até 20 dias | acima de 20 dias |
| **Vencimento** (prazo de medição) | acima de 15 dias restantes | até 15 dias restantes | vencido |

Na D5 de **2º ciclo** (retorno para liberar a carta) não há prazo de medição: a coluna mostra um traço e a nota não entra nos filtros de prazo.

---

## 3. Atribuir (despachar) notas

### 3.1 Uma nota

1. Na linha da nota, clique em **Atribuir**.
2. Abre a janela **Despachar Pagamento**. No alto aparece quantas notas estão selecionadas.
3. Escolha o **Destino**:
   - **Pilha:** a nota vai para a pilha de uma empresa, e alguém da empresa a assume.
   - **Individual:** a nota vai direto para uma pessoa.
4. Escolha a **Empresa**.
5. No destino **Individual**, escolha o **Usuário** (use **Buscar usuário** para achar pelo nome). O campo de usuário só abre depois de escolher a empresa.
6. Confira **Itens para despacho**: número, descrição, informe (**P** indica parcial) e **Escopo**.
7. Clique em **Despachar**. **Cancelar** fecha a janela sem fazer nada.

![Janela Despachar, destino Pilha](img/despacho-04-atribuir-pilha.png)

*Figura 4 — Destino Pilha: só a empresa precisa ser escolhida.*

![Janela Despachar, destino Individual](img/despacho-05-atribuir-individual.png)

*Figura 5 — Destino Individual: escolha a empresa, depois a pessoa.*

> A janela avisa "**Esta atividade não utiliza DD no despacho**": em Pagamento não há campo de DD.

O **Escopo** mostra o que será medido: **Geral**, quando o informe tem um só escopo. Quando a nota tem mais de um escopo disponível, a janela pede para escolher **Rede**, **Ligação** ou **Ambos**.

### 3.2 Várias notas de uma vez

1. Marque as caixinhas das linhas (ou a do cabeçalho, para a página inteira).
2. Na **barra de seleção** que aparece na parte de baixo da tela, clique em **Atribuir selecionadas** (ou **Exportar selecionadas**).
3. A janela **Despachar Pagamento** abre com todas as notas na lista de itens. Escolha o destino e a empresa como na seção anterior e clique em **Despachar**.

Linhas que não podem ser despachadas (por exemplo, as que já estão com alguém) ficam com a caixinha desabilitada.

---

## 4. O Controle de Pagamento

![Controle de pagamento, com os elementos numerados](img/despacho-06-controle.png)

*Figura 6 — Controle de Pagamento.*

O Controle mostra **o que já foi despachado**: quem está com cada nota, há quantos dias e como está o prazo. Aqui **não se despacha**: só se acompanha e se corrige. Para despachar, use **Ir para a Lista para Pagamento**.

### 4.1 O painel de status

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | **Cartões de status** | **Em controle** (total), **Não atribuído**, **Atribuído**, **Em pausa** e **Finalizado**. Clique num cartão para ligar ou desligar aquele status no filtro. |
| **2** | **Buscar** | Procura por nota, ordem ou rubrica. O botão ao lado faz busca em massa. |
| **3** | **Prazo da medição** | **Todos**, **No prazo**, **Vencendo** ou **Vencido**. |
| **4** | **Filtros** | **Empresa**, **Usuário**, **Status**, **Rubrica**, **Região**, **Regional** e **Município**. |
| **5** | **Ações em massa** | Ações sobre as linhas marcadas (ver 4.5). |
| **6** | **Exportar Excel** | Gera a planilha (ver 4.6). |
| **7** | Menu da linha (⋮) | Ações daquela nota (ver 4.4). |
| **8** | **Status** | Situação da produção. Clique para ver o histórico de status. |

### 4.2 Entendendo as colunas

| Coluna | O que é |
|---|---|
| **Tipo / Nota / Ordem / Valor ADS** | Como na Lista. Na nota podem aparecer **Prioridade** (clique para ver o motivo) e **ADS tácita** (**Entregue** ou **Não entregue**). |
| **Empresa do informe** | Empresa do informe. |
| **Rubrica / Município** | Tipo da nota e cidade. |
| **Responsável** | Pessoa com a nota e a empresa dela. |
| **Saldo PEP** | Como na Lista (duplo clique consulta o PEP). |
| **ADS** | Data de entrega da ADS e dias. |
| **Despachado** | Quando você despachou e há quantos dias. |
| **Atribuído** | Quando a nota foi atribuída à pessoa e há quantos dias. |
| **Prazo medição** | Prazo para medir, com a cor do prazo. |
| **Status** | **Não atribuído**, **Atribuído**, **Em andamento**, **Em pausa** ou **Finalizado**. |

### 4.3 Entendendo os status

| Status | Significado |
|---|---|
| **Não atribuído** | Despachada, mas ninguém assumiu ainda. |
| **Atribuído** | Está com uma pessoa, que ainda não começou ou continua. |
| **Em andamento** | A pessoa está com o formulário aberto. |
| **Em pausa** | A pessoa pausou, com motivo. |
| **Finalizado** | A medição foi encerrada. |

### 4.4 Ações da linha (menu ⋮)

![Menu da linha](img/despacho-07-menu-linha.png)

*Figura 7 — Menu da linha. As opções mudam conforme o status da nota.*

| Ação | Quando aparece | O que faz |
|---|---|---|
| **Atribuir** | Nota **Não atribuída** | Abre a janela de atribuição. |
| **Desatribuir** | Nota que não está finalizada | Tira a nota da pessoa e a **devolve para a Lista para Pagamento**. |
| **Editar** | Sempre | Abre a janela de transferência e de nova atribuição (ver abaixo). |
| **Re-atribuir** | Nota **Finalizada** | Reabre a nota para a mesma pessoa continuar. |
| **Priorizar / Remover prioridade** | Conforme o caso | Marca ou desmarca a nota como prioritária. |
| **Remover despacho** | Conforme o caso | Apaga o despacho (use com cuidado). |

**Desatribuir.** Abre a confirmação "Você está prestes a desatribuir a produção para *(nome)*". **Sim, Remova!** executa; **Não, Cancele** desiste. A nota volta ao status **Não atribuído**.

![Confirmação de desatribuição](img/despacho-09-desatribuir.png)

*Figura 8 — Confirmar desatribuição.*

**Re-atribuir.** Pergunta "Você deseja reatribuir a Nota/OV *(número)* para *(nome)*?". **Sim, Re-atribua!** reabre; **Não, Cancele** desiste.

![Confirmação de re-atribuição](img/despacho-10-reatribuir.png)

*Figura 9 — Confirmar re-atribuição.*

**Editar.** A janela mostra os **dados atuais** da nota (município, rubrica, grupo, descrição, data de atribuição, usuário e empresa atuais) e o **novo destino**. Escolha a **Empresa** e o **Usuário** e use:

- **Transferir:** passa a produção para o novo destino. O SICODE avisa que **o usuário original perde a produção que tiver realizado**. Confirme em **Sim, Transferir!**
- **Nova atribuição:** cria uma **nova produção** da mesma nota para o destino escolhido. Confirme em **Sim, Criar!**
- **Retorno interno:** caixa para marcar quando o despacho é um retorno interno (RI).
- **Cancelar:** fecha sem alterar.

Tanto para transferir quanto para criar uma nova atribuição é obrigatório escolher empresa **e** usuário.

![Janela Editar](img/despacho-11-editar.png)

*Figura 10 — Editar: dados atuais e novo destino.*

**Priorizar.** Abre **Definir prioridade**. Descreva de forma clara e objetiva o **motivo** (obrigatório). A informação fica visível só para essa produção enquanto ela estiver ativa, exceto quando a priorização for global; todas as priorizações ficam registradas na nota/OV. Confirme em **Priorizar**; **Fechar** desiste.

![Janela Definir prioridade](img/despacho-12-priorizar.png)

*Figura 11 — Definir prioridade.*

**Remover despacho.** Abre o aviso **REMOVER DESPACHO**: remover de forma inadequada pode **prejudicar a medição do usuário ou da empresa**, e a exclusão também **remove do LOG do BI**. Só confirme (**Sim, Remova!**) se tiver certeza; **Não, Cancele** mantém tudo como está.

![Aviso de remoção de despacho](img/despacho-13-remover-despacho.png)

*Figura 12 — Remover despacho.*

### 4.5 Ações em massa

![Menu Ações em massa](img/despacho-08-acoes-massa.png)

*Figura 13 — Ações em massa (botão 5 da Figura 6).*

Marque as linhas e abra **Ações em massa**:

| Ação | O que faz |
|---|---|
| **Atribuir em massa** | Troca o responsável, mesmo de quem já tem. Não vale para **Finalizado** nem **Em pausa**. |
| **Desatribuir em massa** | Devolve para a Lista para Pagamento. Não vale para **Finalizado** nem **Em pausa**. |
| **Forçar e ignorar a pausa** | Opção para que as ações em massa passem por cima da pausa. |
| **Priorizar em massa** | Um único motivo vale para todas as selecionadas. |
| **Despriorizar em massa** | Remove a prioridade das selecionadas. |

### 4.6 Exportar Excel

**Exportar Excel** gera a planilha com os filtros da tela. A exportação é feita em segundo plano: o SICODE avisa por **notificação** quando o arquivo estiver pronto. Com linhas marcadas, a lista tem também **Exportar selecionadas**.

---

## 5. Transferência de Pagamento

![Transferência de Pagamento](img/despacho-14-transferencia.png)

*Figura 14 — Transferência de Pagamento.*

Esta tela serve para **mover notas de quem está com elas** para outra empresa ou pessoa, em lote. Ela mostra a mesma lista de controle, em formato mais detalhado, com as colunas **Nota**, **MMGD**, **Grp2**, **Rubrica**, **Município**, **Zona**, **Descrição**, **Empresa**, **Usuário**, **Despachado**, **Atribuído**, **Data da nota** e **Status**.

- O painel de status também mostra **Em andamento**.
- O menu da linha oferece **Re-atribuir**, **Desatribuir**, **Priorizar** (ou **Remover prioridade**) e **Remover despacho**, conforme o status.
- Em **Ações em massa**, **Atribuir em massa** define a **empresa e o responsável** das selecionadas de uma vez, mesmo de quem já tem.

> O menu lateral desta tela pode aparecer com mais itens do que nas demais telas de Pagamento. Isso é esperado: ela usa o desenho padrão do Controle.

---

## 6. Aguardando D5

![Aguardando D5](img/despacho-15-aguardando-d5.png)

*Figura 15 — Notas D5 aguardando.*

Lista as **notas D5** que ainda estão sendo atendidas, com o andamento de cada uma:

- **Buscar**, quantidade por página (**25**, **50** ou **100**) e **Mostrar**: **Metas atuais**, **Passivos** ou **Tudo**. Os registros **passivos** aparecem destacados com o selo **Passivo**.
- Filtros **Empreiteira**, **Tipo**, **Município** e **Desejada (de/até)**; clique em **Aplicar**.
- Colunas: **Nota D5 / Nota**, **Empreiteira**, **Motivo**, **Cod**, **Data Despacho**, **Em Atividade** (dias), **Concluído Em**, **Pago Em** e **Fiscalizado Em**. Selos como **EM ANDAMENTO**, **NÃO PAGO** e **NÃO FISCALIZADO** mostram a situação.
- **Editar** (por linha) abre os dados da D5.
- **Criar D5 manualmente** (canto superior direito) cria uma D5 que não veio pelo fluxo normal.

---

## 7. Cancelamento

O grupo **Cancelamento** do menu tem três telas. Os números coloridos ao lado de **Controle de cancelamento** indicam as solicitações **sem executor** (vermelho) e **em andamento** (amarelo).

### 7.1 Controle de cancelamento

![Fila de cancelamentos](img/despacho-16-cancelamento-controle.png)

*Figura 16 — Fila de cancelamentos.*

Acompanha os pedidos de cancelamento e o tempo de execução. Filtre por **status**, **categoria**, **datas**, **Nota**, **Ordem** e **Solicitante**. A tabela mostra **Nota**, **Ordens**, **Categoria**, **Solicitante**, **Executando**, **Status** (por exemplo, **Concluído** ou **Em execução**), **Solicitado em**, **Assumido em**, **Tempo assumido** e **Tempo total**. **Ver** abre o pedido; **Exportar** gera a planilha.

### 7.2 Configuração de categorias

![Categorias de cancelamento](img/despacho-17-cancelamento-categorias.png)

*Figura 17 — Categorias e motivos do cancelamento de pagamento.*

Esta tela cadastra os **motivos** do pedido de cancelamento. Para cada motivo você vê quantos pedidos o usam e pode:

- **Adicionar** um motivo (digite e pressione Enter) ou **Colar várias** de uma vez;
- marcar se o motivo **Exige evidência**;
- **ativar ou desativar** o motivo (chave à direita) sem sair da tela;
- abrir o menu ⋮ do motivo para outras opções.

O motivo é usado nos pedidos de cancelamento dos Serviços, na fila do Despacho e nos relatórios de cancelamento.

### 7.3 Histórico de cancelamento

![Histórico de cancelamentos](img/despacho-18-cancelamento-historico.png)

*Figura 18 — Histórico de cancelamentos.*

Consulta e exporta os pedidos finalizados (**Concluído**, **Rejeitado** ou **Cancelado**). Busque por notas ou ordens (separe por vírgula, espaço ou linha). Cada linha traz **Nota** (atalho para a nota) e **Ver**.

---

## 8. Caixa do Encerramento

![Caixa do Encerramento — Medição](img/despacho-19-caixa-encerramento.png)

*Figura 19 — Caixa do Encerramento (somente consulta).*

Em **Encerramento** há a **Caixa do Encerramento — Medição**: as ordens que o Encerramento está acompanhando e as que enviou para a Medição. É **só visão**: não há nada a responder, e a ordem sai da caixa sozinha quando o status muda.

- A aba **Em acompanhamento** lista as ordens (com contadores por status, como **JAND INVE** e **JAND PPAG**); a aba **Despachos para retorno** lista os retornos.
- Use **Buscar em massa**, o atalho **Todos / P · Passivo / M · Meta atual / F · Meta futura** e os filtros **Status usuário**, **Responsável (Encerramento)** e **Empresa (informe)**.
- Colunas: **Tipo**, **Nota**, **Ordem**, **Obra / Município**, **Informe**, **Valor ADS**, **Prazo de medição**, **Fila de pagamento**, **Status usuário**, **Situação no Encerramento** e **Ver detalhes**.

---

## 9. A nota não aparece para despacho: como investigar

Quando uma nota que deveria estar na **Lista para Pagamento** não aparece, siga este roteiro. Ele diz se a nota está **apta** para ser despachada e, se não está, o que falta.

### 9.1 Passo a passo

1. **Procure a nota na Lista** com a **busca em massa** e **Buscar em qualquer status** (seção 2.4). Se ela aparece com outro status, ela já foi despachada: veja no **Controle**.
2. **Abra a consulta.** No menu **Consultas** (topo), clique em **Notas/OVs** (**1**). Na tela **Buscar Nota / OV**, digite o número no campo **Nota ou OV** (**2**) e clique em **Buscar** (**3**). O SICODE mostra a ficha completa da nota.

![Menu Consultas, item Notas/OVs, e tela Buscar Nota/OV](img/despacho-20-busca-nota.png)

*Figura 20 — Consultas → Notas/OVs: digite o número da nota ou da OV e clique em Buscar.*

3. **Role até o final da ficha** e confira o bloco **Informes finais de obra**. Ele só aparece depois que a ficha termina de carregar; se vir apenas faixas cinzas, aguarde um instante.
4. **Veja se o informe desejado está cancelado ou rejeitado** (seção 9.2). Se estiver, a nota não entra na lista de despacho.
5. **Se o informe está normal, confira as ORDENS dele** (seção 9.3). É nas ordens que está a condição que coloca a nota na lista.

### 9.2 O informe está cancelado ou rejeitado?

No bloco **Informes finais de obra**, cada linha é um informe (**Informe**), com suas **Ordens**, a quantidade de **Rejeições**, a **Última devolução** e o **Status atual**.

![Bloco Informes finais de obra, com os elementos numerados](img/despacho-22-informes-finais.png)

*Figura 21 — Informes finais de obra, no fim da ficha.*

| Nº | Coluna | O que olhar |
|---|---|---|
| **1** | **Informe** | Número do informe (por exemplo, **Final Geral #20259**). É o informe que você procura. |
| **2** | **Ordens** | As ordens do informe. Anote os números: você vai conferi-las na seção 9.3. |
| **3** | **Rejeições** | Quantas vezes o informe foi rejeitado e a data da **Última devolução**. Traço (—) quer dizer que nunca foi rejeitado. |
| **4** | **Status atual** | Em que ponto o informe está (por exemplo, **Fiscalização D5**). |

Sinais de que o informe **não está apto**:

- **Cancelado:** a linha fica em **vermelho** e aparece o selo **Cancelado Sistemicamente**, com a data. Um informe cancelado **não vai para o despacho**. Isso vale para o **informe parcial** cancelado e para o **informe final** cancelado.
- **Rejeitado:** o selo **Informe em Revisão** (laranja, piscando) indica que o informe final foi rejeitado e voltou para a parceira corrigir. No informe parcial, o selo é **REJEITADO**. Enquanto estiver em revisão, ele não entra na lista.

> Quando o informe está cancelado ou rejeitado, **não há nada a fazer no despacho**. Aguarde a correção ou o novo informe.

### 9.3 O informe está normal: confira as ordens

Se o informe não está cancelado nem rejeitado, o motivo está nas **ordens**. Na mesma ficha, acima, cada ordem aparece em um quadro com suas **operações** e o **status** de cada uma, no SAP.

![Quadro de uma ordem, com a situação e as operações 0030, 0040 e 0050](img/despacho-21-ordem-operacoes.png)

*Figura 22 — Ordem e suas operações. O selo 1 mostra a situação da ordem; 2, 3 e 4 são as operações que decidem.*

A ordem só deixa o informe **apto** quando cumpre todas estas condições:

| Nº | Condição | Status aceito |
|---|---|---|
| **1** | **Situação da ordem** (selo no alto do quadro) | **LIB** (liberada). |
| **2** | **Operação 0030** | **CONF** (confirmada). |
| **3** | **Operação 0040** | **CONF**, **CNPA**, **JBFI LIB** ou **LIB**. |
| **4** | **Operação 0050** | **LIB** ou **JBFI LIB**. |

> Em alguns ambientes a operação **0040** não é exigida depois que a **0030** está confirmada. Nesse caso a **0050** pode também estar em **CNPA**. Se a ordem parece certa e a nota não aparece, confirme essa regra com a equipe do SICODE.

**Quando a nota entra e quando sai da lista:**

- **Para entrar**, basta que **uma** das ordens do informe cumpra as condições. Se o informe tem duas ordens e só uma está pronta, a nota já aparece na lista.
- **Para sair**, é preciso que **todas** as ordens tenham sido atendidas, isto é, que **nenhuma** delas continue cumprindo a condição. Enquanto uma ordem ainda estiver pronta no SAP, a nota continua retida e não volta a ser despachada.

### 9.4 Resumo do diagnóstico

| O que você viu | O que significa | O que fazer |
|---|---|---|
| Informe com **Cancelado Sistemicamente** | O informe foi cancelado. | Nada a despachar; aguarde um novo informe. |
| Informe **Em Revisão** ou **REJEITADO** | O informe foi rejeitado. | Aguarde a correção da parceira. |
| Nenhuma ordem **LIB** com a **0030 CONF** e a **0050 LIB** | A condição ainda não foi cumprida no SAP. | Aguarde a atualização do SAP ou acione quem trata a ordem. |
| Ordem apta e nota ausente | A nota já foi despachada ou está retida por outra demanda. | Procure no **Controle** com **Buscar em qualquer status**. |

---

## 10. Glossário


| Termo | O que é |
|---|---|
| **Nota / OV** | Número do serviço no SAP (nota) ou da ordem de venda (OV). |
| **Informe** | Relatório da obra. Pode ser **parcial** (uma etapa) ou **final**. |
| **Escopo** | Parte da obra medida: **Rede**, **Ligação** ou **Geral**/**Ambos**. |
| **D5** | Nota de correção (reparo) ligada ao informe. Enquanto a D5 não é fiscalizada, a carta fica retida. |
| **ADS** | Entrega da ADS do informe; **ADS tácita** é a entrega presumida, marcada como **Entregue** ou **Não entregue**. |
| **Pilha** | Fila da empresa: notas despachadas para a empresa, ainda sem pessoa. |
| **PEP** | Elemento de custo da ordem; o **Saldo PEP** é o saldo disponível. |
| **Prazo de medição** | Prazo, em dias, para medir. Na parcial conta da aprovação do engenheiro; no final, da entrega da ADS. A regra vem da região. |
| **RI** | Retorno interno. |

---

## 11. Dúvidas frequentes

**A nota não aparece na Lista.** Ela pode já estar despachada (veja no **Controle**) ou não estar apta. Use a **busca em massa** com **Buscar em qualquer status** e siga o roteiro da seção 9: **Consultas → Notas/OVs**, informe cancelado ou rejeitado e condições das ordens.

**Atribuí para a pessoa errada.** No **Controle**, use **Desatribuir** (a nota volta à Lista) ou **Editar → Transferir**.

**A pessoa já finalizou e preciso reabrir.** No **Controle**, use **Re-atribuir** na nota **Finalizada**.

**Quero que uma nota seja feita primeiro.** Use **Priorizar** e escreva o motivo.

**Não consigo escolher o usuário.** Escolha antes a **Empresa**: o campo de usuário só abre depois.

**O botão Atribuir não aparece.** A nota já tem dono: o nome da pessoa ou da pilha aparece no lugar do botão.

---

## Resumo em 30 segundos

1. **Lista para Pagamento** → ache a nota → **Atribuir** → escolha **Pilha** ou **Individual**, a **Empresa** (e o usuário) → **Despachar**.
2. **Controle de Pagamento** → acompanhe pelos cartões de status e pelo prazo.
3. Corrija no menu ⋮: **Desatribuir**, **Re-atribuir**, **Editar → Transferir**, **Priorizar**.
4. Consulte **Aguardando D5**, **Cancelamento** e a **Caixa do Encerramento** quando precisar.
5. Nota não aparece? **Consultas → Notas/OVs** → role até **Informes finais de obra** (cancelado ou rejeitado?) → confira as **ordens** (LIB, 0030 CONF, 0040, 0050).

---

## Controle de versões

| Versão | Data | Descrição | Autor |
|---|---|---|---|
| 0.1 | 10/11/2026 | Primeira versão: Lista, atribuição, Controle, Transferência, Aguardando D5, Cancelamento e Caixa do Encerramento. | Will Oliveira |
| 0.2 | 11/11/2026 | Nova seção 9: “A nota não aparece para despacho”, com a consulta Buscar Nota/OV, informe cancelado ou rejeitado e condições das ordens. | Will Oliveira |
