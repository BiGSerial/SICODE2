# Manual do usuário SICODE — Levantamento (Versão Usuário de Serviço)

> **Para quem é:** quem **faz o levantamento** das notas e OVs da atividade **Levantamento**: recebe a nota, preenche o resultado, anexa os arquivos e encerra.
> **O que você aprende:** achar suas notas, iniciar o formulário, informar postes, conclusão e arquivos, tratar "não executado (NE)", pausar, transferir e encerrar, e consultar viabilidade e histórico.
> **Existem duas versões deste manual:** Despacho (quem distribui as notas) e Usuário de Serviço (este).

---

## 1. Visão geral: o caminho de uma nota

![Caminho de uma nota de Levantamento para o usuário de serviço: Despacho, Atividade, Formulário e Meu histórico, com a pausa como laço](img/fluxo-servico-levantamento.svg)

*Fluxo da nota — cada seta é uma ação. A pausa mantém a nota com você; só o encerramento não tem volta.*

1. O **despacho** atribui a nota a você (ou você **busca na Qualidade**, ver seção 3). Em Levantamento **não há lista para assumir sozinho**: o trabalho chega até você.
2. A nota aparece em **Atividade Levantamento**, a sua produção.
3. Você clica em **Iniciar** e preenche o **formulário**.
4. Ao terminar, clica em **Encerrar**. Para parar no meio, use **Pausar**.
5. As notas encerradas ficam em **Meu histórico**.

**Onde fica:** menu **Atividades** (topo) → **Levantamento** (lado Serviço). Na lateral esquerda aparecem:

| Item do menu | Para que serve |
|---|---|
| **Atividade Levantamento** | Suas notas atribuídas: iniciar, transferir, ver detalhes. O número vermelho mostra quantas estão com você |
| **Em viabilidade** | Projetos seus enviados para viabilidade |
| **Meu histórico** | O que você já concluiu |

---

## 2. Atividade Levantamento: sua produção

![Atividade Levantamento, com os elementos numerados](img/levantamento-servico-01-atividade.png)

*Figura 1 — Minha produção em levantamento.*

### 2.1 Ferramentas e botões

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | **Buscar nota ou material** | Digite parte do texto e a lista filtra. |
| **2** | **Buscar na Qualidade** | Traz obras da fila da Qualidade para a sua produção (ver seção 3). |
| **3** | **Exportar Excel** | Exporta a lista em segundo plano; o SICODE avisa quando estiver pronta. |
| **4** | **Produção / Transferências** | Alterna entre as suas notas de trabalho e as transferências (ver seção 5). |
| **5** | **Iniciar** | Abre o formulário do levantamento (ver seção 4). |
| **6** | **Transferir** | Pede para passar a nota a outro usuário (ver seção 5). |

### 2.2 Entendendo as colunas

| Coluna | O que é |
|---|---|
| **Nota** | Número da nota/OV. Podem aparecer **Prioridade** (clique para ver o motivo), **Aguardando despacho** (a nota foi transferida e espera o despacho da DD) e o selo da **Qualidade**. |
| **DD** | Número da DD vinculada à nota, ou traço. |
| **Rubrica / Município / Grupo 2 / Descrição** | Tipo da nota, cidade, grupo e descrição do serviço. |
| **Em atribuição** | Dias desde que a nota foi atribuída a você. **Verde** até 5 dias, **âmbar** até 8, **vermelho** acima. |
| **Prazo real** | Criação da nota + 30 dias, e dias corridos desde a criação. **Verde** até 20 dias, **âmbar** até 30, **vermelho** acima. |
| **Status** | **Atribuído**, **Em andamento**, **Em pausa** etc. Clique para ver o histórico do status. |
| **Ações** | **Iniciar** e **Transferir**; nas atividades da Qualidade, **Ver detalhes** (somente leitura). |

> **Atividades da Qualidade.** Quando a nota veio da Qualidade, ela é finalizada pelo **formulário da Qualidade**; aqui você só consulta (**Ver detalhes**). Se a atividade estiver em análise da Qualidade, o SICODE avisa "**Aguardando Qualidade**" e mostra a situação.

### 2.3 Só uma nota por vez

Se você sair do formulário sem encerrar nem pausar, ao voltar o SICODE mostra o aviso **"Nota ainda em atividade"**: para iniciar outra nota, a atual precisa ser **encerrada ou pausada**. Clique em **OK** e o formulário da nota em andamento abre sozinho.

![Aviso: nota ainda em atividade](img/pre-analise-08-aviso-nota-em-atividade.png)

*Figura 2 — Aviso ao voltar com uma nota em andamento.*

Se você já tiver atingido o limite de pausas do serviço, ao iniciar uma nota o SICODE pergunta "**Limite de pausa atingido** — Ao iniciar esta nota, não será possível colocá-la em espera. Deseja continuar?".

---

## 3. Buscar na Qualidade

![Janela Obras disponíveis na Qualidade](img/levantamento-servico-02-qualidade.png)

*Figura 3 — Obras disponíveis na Qualidade.*

O botão **Buscar na Qualidade** permite assumir obras da **fila de despacho N1** da Qualidade, só as que você quiser executar:

1. Clique em **Buscar na Qualidade**.
2. Em **Notas ou pedidos**, cole as notas (uma por linha, ou separadas por vírgula ou ponto e vírgula). A busca em massa aceita **até 2.000 itens**.
3. Clique em **Buscar na fila**. O resultado mostra, para cada item, **Material**, **Empresa** e **Situação**: **Disponível** ou **Bloqueada** (itens já atribuídos ficam bloqueados) e a contagem de disponíveis.
4. Marque as obras disponíveis e clique em **Importar selecionadas**. Sem nenhuma marcada, o SICODE avisa "**Nenhuma obra selecionada**".
5. Ao assumir, a obra **sai da fila N1** e entra na sua produção **com todos os registros de Qualidade**. O SICODE confirma com "**Obras atribuídas**".

---

## 4. O formulário de levantamento

Ao clicar em **Iniciar**, o formulário abre numa janela sobre a tela. O SICODE muda o status da nota para **Em andamento** e registra que você a iniciou. Você pode fechar e voltar depois.

![Formulário de levantamento](img/levantamento-servico-05-formulario.png)

*Figura 4 — Formulário de levantamento. O nome do cliente está desfocado nesta imagem.*

### 4.1 Seção 1 — Informações da nota

Dados só para leitura: **Nota/OV**, **Cliente**, **Município**, **MMGD** (micro e minigeração distribuída; aparece em vermelho), **Tipo** (rubrica), **Data** e **Pedido**. Confirme que é a nota certa.

### 4.2 Seção 2 — Resultado do levantamento

Os campos marcados com **\*** são obrigatórios para encerrar.

| Campo | O que informar |
|---|---|
| **Postes** | Quantidade de postes levantados, de 0 a 500. |
| **Depende Órgão Externo** | **Sim**, **Não** ou **Não sei**. |
| **Haverá Interferência em Vegetação** | **Sim** ou **Não**. |
| **Conclusão** | O resultado do levantamento: *10 - Em contato com cliente*, *20 - Depende de órgão externo*, *21 - Retornado para análise*, *28 - Enviado ao desenho/orçamento*, *50 - Execução de obras custo empresa* ou *70 - Orçamento prévio*. |
| **Não Executado (NE)?** | **Sim** ou **Não** (ver abaixo). |
| **Cadastro** | Caixa **Cadastro**. Ao marcar, aparece **Postes Cadastro** (obrigatório, de 0 a 500). |

**Quando a nota não foi executada (NE = Sim).** Aparecem **Motivo** e **Causa**, ambos obrigatórios, e o campo **Informações adicionais** também passa a ser obrigatório:

| Motivo | Causas disponíveis |
|---|---|
| Cliente não localizado | — |
| Pedido gerado errado | Ausência de motores · Declaração de carga · Remoção poste padrão · Cliente deseja apenas alteração de carga no medidor |
| Ponto de entrega não executado ou adequado | — |
| Somente liberar para ligação | Análise de carga · Rejeição anterior indevida |
| Verificar disponibilidade de concentrador secundário | — |
| Cliente sem unidade consumidora | — |

Trocar a resposta de NE, ou o Motivo, limpa a causa escolhida: escolha-a de novo.

![Formulário com Não Executado (NE) = Sim, com motivo e causa](img/levantamento-servico-06-formulario-ne.png)

*Figura 5 — NE = Sim: o formulário pede Motivo, Causa e as Informações adicionais.*

![Formulário com Cadastro marcado](img/levantamento-servico-07-formulario-cadastro.png)

*Figura 6 — Cadastro marcado: aparece Postes Cadastro.*

### 4.3 Seção 3 — Arquivos e informações

1. Em **Tipo de envio** (obrigatório), escolha o tipo do arquivo: *ADS (Atestado de Serviço)*, *ASBUILT (Projeto Conforme Construído)*, *CROQUI (Projeto a mão ou anotações)*, *EVIDÊNCIA (Evidência de Conclusão de Obra)*, *FICHA VIAB TÉCNICA*, *IMAGEM*, *LISTA (Clientes BT0, etc.)*, *PROJETO (Projeto EO, CAD… sem anotação a mão)* ou *OUTROS*. Enquanto não escolher, o envio fica desabilitado ("Selecione o tipo de envio para habilitar o upload").
2. Clique em **Selecionar arquivos** e escolha o que enviar. São aceitos imagens (JPG, PNG, TIF, WEBP, SVG…), PDF, arquivos Office (DOC, XLS, PPT…) e CAD (DWG, DXF, DGN, RVT…), com limite de **30 MB por arquivo** e **100 MB por envio**. O contador **na fila** mostra quantos estão aguardando.
3. Se o arquivo parecer de outra nota, o SICODE avisa "**O arquivo parece divergente da nota/OV trabalhada**". Confira antes de seguir.
4. Em **Informações adicionais** escreva o que for útil (obrigatório quando NE = Sim). O ícone de copiar ao lado do título copia o texto.

### 4.4 Painel "Próximo passo" e botões

![Painel Próximo passo e botões do formulário](img/levantamento-servico-08-proximo-passo.png)

*Figura 7 — Próximo passo: o que falta para encerrar e os botões Pausar, Salvar e Encerrar.*

O painel no rodapé do formulário diz **o que falta** para encerrar (por exemplo, "Interferência em vegetação — Informe se haverá interferência em vegetação") e mostra avisos como **Sem arquivos** ("Anexe os arquivos do levantamento antes de encerrar"). Enquanto algo faltar, o botão **Encerrar** fica **desabilitado**; passe o mouse sobre ele para ver o motivo.

| Botão | O que faz |
|---|---|
| **Salvar** | Guarda o que você preencheu e mantém a nota em andamento. |
| **Pausar** | Guarda o formulário e interrompe o trabalho. Pede o **motivo** (obrigatório). |
| **Encerrar** | Conclui o levantamento. Só habilita com tudo preenchido e os arquivos anexados. |

**Pausar.** Abre **Pausar nota**, com a nota, a data e o contador **Paradas** (por exemplo, "0 / 100": quantas notas você já pausou e o limite). Escreva o motivo e confirme em **PAUSAR**; **CANCELAR** volta sem pausar. Se o limite já foi atingido, o SICODE avisa "**Limite atingido**: não é possível interromper esta nota".

![Janela de pausa](img/levantamento-servico-09-pausa.png)

*Figura 8 — Janela "Pausar nota".*

**Encerrar, passo a passo:**

1. Preencha a seção 2 e anexe os arquivos da seção 3.
2. Confira o painel **Próximo passo**: sem pendências, o **Encerrar** habilita.
3. Clique em **Encerrar**. O SICODE valida: sem **Conclusão** avisa "*Conclusão não definida*"; em NE, confere Motivo, Causa e Informações adicionais.
4. Leia o aviso **"Encerramento de serviço"**. Se **Postes** estiver vazio ou for 0, o aviso muda para "**Encerramento de serviço sem informação de poste**: você está prestes a encerrar com nenhum poste envolvido".
5. Ao confirmar, você declara que **seguiu todos os procedimentos em relação às transações no SAP**. Clique em **Sim, Continue!** (ou **Não, Cancele** para desistir).
6. O SICODE confirma "**Encerrado com sucesso**: Nota/OV encerrada com sucesso."

> ⚠ **Encerrar não pode ser desfeito.** Se for apenas parar, use **Pausar**.

---

## 5. Transferir uma nota

![Janela Transferência de titularidade](img/levantamento-servico-03-transferir.png)

*Figura 9 — Transferência de titularidade.*

Use **Transferir** (botão **6** da Figura 1) para passar a nota a outro usuário. É um **pedido**: o despacho o confirma na tela de **Transferência**.

1. Clique em **Transferir**. A janela mostra "**Transferência de titularidade — Produção** *(nota)*" e avisa que **a titularidade e os tempos da produção serão creditados ao novo titular**.
2. Escolha a **Empresa** (ou deixe "Todas as empresas habilitadas") e, se quiser, use **Buscar usuário**.
3. Em **Novo titular**, escolha a pessoa (só aparecem usuários habilitados nesta atividade).
4. Escreva o **Motivo** (obrigatório).
5. Clique em **Solicitar Transferência**. **Fechar** sai sem pedir.

Enquanto o despacho não confirma, a nota fica com o aviso **Aguardando despacho**. A aba **Transferências** da Atividade mostra as notas que estão em transferência.

Atividades que vieram da **Qualidade** não podem ser transferidas por aqui: o SICODE avisa "**Transferência bloqueada**: atividades da Qualidade só podem ser redirecionadas pelo N1".

---

## 6. Em viabilidade

![Histórico de viabilidade](img/levantamento-servico-10-viabilidade.png)

*Figura 10 — Em viabilidade (sem projetos no momento).*

Lista os **seus projetos que foram enviados para viabilidade**. Busque por texto e filtre por **Período**. As colunas são **Note**, **Files**, **Rubrica**, **Município**, **Levantado em**, **Enviado Viabilidade**, **Contratante**, **Empreiteira** e **Status**. Sem projetos, aparece "Nenhum projeto seu em viabilidade".

---

## 7. Meu histórico

![Histórico de atividades de Levantamento](img/levantamento-servico-11-historico.png)

*Figura 11 — Meu histórico.*

Consulta das atividades que você concluiu. Use **Buscar nota ou descrição**, **Nome do arquivo**, a quantidade por página, o **Período** (mês de conclusão) ou **Data de referência** (*Conclusão*, *Início* ou *Despacho*) com **Data inicial / Data final**, e **Limpar datas** para recomeçar. A tabela traz **Note**, **Files**, **Rubrica**, **Município**, **Grupo**, **Descrição**, **Iniciado**, **Concluído**, **Tempo**, **Parado** e **Resultado**; cada linha traz também o botão **Revisar**. A **Visão administrativa** serve para gestores consultarem o histórico de outro usuário.

---

## 8. Glossário

| Termo | O que é |
|---|---|
| **Nota / OV** | Número do serviço no SAP (nota) ou da ordem de venda (OV). |
| **DD** | Número que vincula a nota ao despacho do levantamento. |
| **NE** | Não executado: quando o levantamento não pôde ser feito; exige motivo, causa e informações adicionais. |
| **Cadastro** | Caixa do formulário que, ao ser marcada, pede a quantidade de **Postes Cadastro**. |
| **MMGD** | Micro e minigeração distribuída. |
| **Qualidade / N1** | Fila de obras da Qualidade, de onde você pode importar notas para a sua produção. |
| **Viabilidade** | Etapa para a qual o projeto levantado pode ser enviado. |

---

## 9. Dúvidas frequentes

**Não vejo nenhuma nota.** Em Levantamento a nota chega por **atribuição do despacho** ou pela **Qualidade**. Fale com o despachante ou use **Buscar na Qualidade**.

**O botão Encerrar está desabilitado.** Veja o painel **Próximo passo** e passe o mouse sobre o botão: falta algum campo obrigatório (Postes, Órgão externo, Vegetação, Conclusão, NE) ou os arquivos.

**Não consigo anexar o arquivo.** Escolha antes o **Tipo de envio** e confira o formato e o tamanho (30 MB por arquivo, 100 MB por envio).

**A nota não foi executada.** Marque **Não Executado (NE) = Sim**, escolha **Motivo** e **Causa** e explique em **Informações adicionais**.

**Fechei o formulário sem querer.** Volte à Atividade: o SICODE avisa "Nota ainda em atividade" e reabre a nota. Use **Salvar** com frequência.

**Preciso passar a nota a outro colega.** Use **Transferir** e peça a confirmação ao despacho.

---

## Resumo em 30 segundos

1. A nota chega pelo **despacho** (ou por **Buscar na Qualidade**) e aparece em **Atividade Levantamento**.
2. **Iniciar** → preencha **Postes**, **Órgão Externo**, **Vegetação**, **Conclusão** e **NE** → anexe os **arquivos** → **Salvar**.
3. Vai parar? **Pausar** (com motivo). Terminou? **Encerrar** → **Sim, Continue!**
4. Consulte o que fez em **Meu histórico**.

---

## Controle de versões

| Versão | Data | Descrição | Autor |
|---|---|---|---|
| 0.1 | 11/11/2026 | Primeira versão: Atividade, Buscar na Qualidade, formulário de levantamento, transferência, viabilidade e histórico. | Will Oliveira |
