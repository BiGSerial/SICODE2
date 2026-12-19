# Manual do usuário SICODE — Publicação (Versão Usuário de Serviço)

> **Para quem é:** quem **faz a publicação** dos informes da atividade **Publicação**: recebe a nota, confere os dados, informa o resultado, anexa os arquivos e encerra.
> **O que você aprende:** achar suas notas, iniciar o formulário, preencher a resolução, anexar arquivos, esperar, pausar, transferir e encerrar.
> **Existem duas versões deste manual:** Despacho (quem distribui os informes) e Usuário de Serviço (este).

---

## 1. Visão geral: o caminho de uma nota

![Caminho de uma nota de Publicação para o usuário de serviço: Despacho, Acompanhamento, Formulário e Meu histórico, com Esperar e Pausar como desvios](img/fluxo-servico-publicacao.svg)

*Fluxo — cada seta é uma ação. Esperar e pausar mantêm a nota com você; só o encerramento não tem volta.*

1. O **despacho** atribui o informe a você. Em Publicação **não há lista para assumir sozinho**: o trabalho chega até você.
2. A nota aparece no **Acompanhamento**, a sua fila de trabalho.
3. Você clica em **Iniciar** (o ícone de "play" da linha) e preenche o **formulário**.
4. Ao terminar, escolhe o **Resultado** e clica em **Encerrar**. Para parar no meio, use **Esperar** ou **Pausar**.
5. As notas encerradas ficam em **Meu histórico**.

**Onde fica:** menu **Atividades** (topo) → **Publicação** (lado Serviço). Na lateral esquerda aparecem:

| Item do menu | Para que serve |
|---|---|
| **Acompanhamento** | Suas notas atribuídas: iniciar, transferir, devolver informe. O número vermelho mostra quantas estão com você |
| **Meu histórico** | O que você já concluiu |

---

## 2. O Acompanhamento: sua fila de trabalho

![Acompanhamento de publicação, com os elementos numerados](img/publicacao-servico-01-acompanhamento.png)

*Figura 1 — Acompanhamento de publicação.*

### 2.1 Ferramentas e botões

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | **Por página** | Quantas linhas mostrar: 25, 50, 100, 250 ou 500. |
| **2** | **Buscar** | Procura por texto. O botão ao lado faz busca em massa. |
| **3** | **Nota / OV / Ambos** | Filtra o tipo. |
| **4** | **Rubrica / Região / Regional / Município** | Filtros em menu. O botão vermelho ao lado limpa os filtros. |
| **5** | **Produção / Publicados em espera / Transferências** | Abas: suas notas de trabalho, as que você deixou em espera e as transferências. |
| **6** | **Iniciar** (▶) | Abre o formulário da publicação (ver seção 3). |
| **7** | **Transferir** | Pede para passar a nota a outro usuário (ver seção 4). |
| **8** | **Devolver informe** | Devolve o informe. |

Os ícones de ação ficam no fim da linha; passe o mouse para ver o nome de cada um ("Iniciar", "Transferir", "Devolver Informe").

### 2.2 Entendendo as colunas

| Coluna | O que é |
|---|---|
| **Note** | Número da nota/OV. O ícone ao lado copia o número. Notas **expressas** mostram o aviso "Nota expressa". |
| **Files** | Pasta com os arquivos da nota (por exemplo, as planilhas do informe). |
| **Ordens** | Número(s) da ordem. |
| **Escopo** | **Geral**, **Ligação** ou **Publicável**, conforme o informe. |
| **Qtd Equipamentos** | Quantidade de equipamentos da nota. |
| **Empreiteira / Município / Descrição** | Empresa executora, cidade e descrição do serviço. |
| **Dias atribuído** | Há quantos dias a nota está com você. |
| **Na pilha** | Há quantos dias a nota está na pilha. |
| **Dt vencimento** | Data de vencimento. A célula fica colorida conforme o prazo; traços (---) indicam que não há data. |
| **Status** | **Atribuído**, **Em andamento**, **Em pausa** etc. Quando o informe foi rejeitado, aparece **Informe em revisão**. |

### 2.3 Só uma nota por vez

Se você sair do formulário sem encerrar nem pausar, ao voltar o SICODE mostra o aviso **"Nota ainda em atividade"**: para iniciar outra nota, a atual precisa ser **encerrada ou pausada**. Clique em **OK**: o formulário da nota em andamento abre sozinho.

![Aviso: nota ainda em atividade](img/publicacao-servico-02-aviso-em-atividade.png)

*Figura 2 — Aviso ao voltar com uma nota em andamento.*

Depois de usar **Esperar**, o SICODE pode impedir o início de outras notas até que você retome a que ficou em espera, na aba **Publicados em espera**.

---

## 3. O formulário de publicação

Ao clicar em **Iniciar**, o formulário abre numa janela sobre a tela. O SICODE muda o status da nota para **Em andamento** e registra que você a iniciou. Você pode fechar e voltar depois.

![Formulário de publicação](img/publicacao-servico-03-formulario.png)

*Figura 3 — Formulário de publicação. Nomes de pessoas estão desfocados nesta imagem.*

### 3.1 Informações e detalhamento

O alto do formulário mostra "**Publicação — *(nota)***" e "Encerramento e acompanhamento da publicação". Os cartões são para conferência:

| Bloco | Campos |
|---|---|
| **Resumo do registro** | **Nota/OV**, **Rubrica**, **Município**, **Escopo** (por exemplo, **Geral** ou **Publicável**) e **Mudança no projeto** (Sim/Não). |
| **Detalhamento** | **Ordem**, **Data informada**, **Data no SICODE**, **Equipe WPA** e **Responsável execução**. |

> **Notas só de ramal (ligação).** Quando a nota tem apenas o formulário de ramal e não o de obra, o formulário avisa "**Favor não confirmar a 20 no SAP**", e o encerramento é **parcial**.

### 3.2 Resolução

| Campo | O que informar |
|---|---|
| **Qtd Ativos** | Quantidade de ativos publicada. Se ficar zero, o SICODE avisa na hora de encerrar (ver 3.4). |
| **Resultado** | *Liberar para ligação*, *Obra cancelada*, *Obra informada indevidamente* ou *Obra publicada (solicitação)*. |
| **Observação** | Texto livre para contextualizar a publicação. |

![Resultado escolhido no formulário](img/publicacao-servico-04-resultado.png)

*Figura 4 — Resultado escolhido.*

### 3.3 Arquivos

1. Em **Tipo de envio** (obrigatório), escolha o tipo do arquivo: *Pré-comparação*, *Imagem*, *Projeto (Projeto EO, CAD… sem anotação a mão)* ou *Outros*. Enquanto não escolher, o envio fica desabilitado ("Selecione o tipo de envio para habilitar o upload").
2. Clique em **Selecionar arquivos**. São aceitos imagens (JPG, PNG, TIF, WEBP, SVG…), PDF, arquivos Office (DOC, XLS, PPT…) e CAD (DWG, DXF, DGN, RVT…), com limite de **30 MB por arquivo** e **100 MB por envio**. O contador **na fila** mostra quantos estão aguardando.

### 3.4 Botões do rodapé

| Botão | O que faz |
|---|---|
| **Salvar** | Guarda o que você preencheu e mantém a nota em andamento. Confirma com "Salvo com sucesso". |
| **Esperar** | Guarda o formulário, **fecha** e deixa a nota na aba **Publicados em espera**, sem pedir motivo. |
| **Pausar** | Interrompe o trabalho e pede o **motivo** (obrigatório). |
| **Encerrar** | Conclui a publicação. |

**Pausar.** Abre **Pausar nota**, com a nota, a data e o contador **Paradas** (por exemplo, "0 / 100": quantas notas você já pausou e o limite). Escreva o motivo e confirme em **PAUSAR**; **CANCELAR** volta sem pausar.

![Janela de pausa](img/publicacao-servico-06-pausa.png)

*Figura 5 — Janela "Pausar nota".*

**Encerrar, passo a passo:**

1. Confira os dados, escolha o **Resultado**, informe **Qtd Ativos** e anexe os arquivos.
2. Clique em **Encerrar**.
3. Leia o aviso **"Encerramento de serviço"**. Se **Qtd Ativos** estiver zero, ele traz um alerta: "**Atenção:** sua produção consta como **ZERO**. Este aviso é exibido mesmo que sua produção seja definida realmente como 0. Se não for seu caso, verifique novamente as informações inseridas."
4. Ao confirmar, você declara que **seguiu todos os procedimentos em relação às transações no SAP**. Clique em **Sim, Continue!** (ou **Não, Cancele** para desistir: o SICODE responde "Cancelado! Ação Cancelada." e a nota continua em andamento).
5. Se faltar algum dado obrigatório, o SICODE mostra **"Erros de validação"** com a lista do que falta; corrija e encerre de novo.
6. O SICODE confirma "**Encerrado com sucesso**: Nota/OV encerrada com sucesso."

![Confirmação de encerramento](img/publicacao-servico-05-encerrar.png)

*Figura 6 — Confirmação de encerramento (com o alerta de produção zero).*

> ⚠ **Encerrar não pode ser desfeito.** Se for apenas parar, use **Esperar** ou **Pausar**.

---

## 4. Transferir e devolver

- **Transferir** (ícone do meio): pede para passar a nota a outro usuário. É um pedido; o despacho o confirma. Atividades em transferência aparecem na aba **Transferências**.
- **Devolver informe** (ícone vermelho): devolve o informe.

Em algumas notas esses ícones não aparecem: nesse caso a ação não está disponível no momento.

---

## 5. Meu histórico

Consulta das publicações que você concluiu. Busque por texto e filtre por **Rubrica** (**Aplicar Filtro** / **Limpar Filtro**). Sem registros, aparece "Você não tem registro de tarefas para Publicação".

---

## 6. Glossário

| Termo | O que é |
|---|---|
| **Nota / OV** | Número do serviço no SAP (nota) ou da ordem de venda (OV). |
| **Informe** | Relatório da obra a publicar. |
| **Escopo** | Parte da obra: **Geral**, **Ligação** ou **Publicável**. |
| **Ramal** | Informe de ligação; notas só de ramal têm encerramento parcial. |
| **Qtd Ativos** | Quantidade de ativos publicada. |
| **Equipe WPA** | Equipe indicada no informe, exibida no detalhamento. |
| **Pilha** | Fila da empresa, ainda sem pessoa. |

---

## 7. Dúvidas frequentes

**Não vejo nenhuma nota.** Em Publicação a nota chega por **atribuição do despacho**. Fale com o despachante.

**Não consigo anexar o arquivo.** Escolha antes o **Tipo de envio** e confira o formato e o tamanho (30 MB por arquivo, 100 MB por envio).

**Fechei o formulário sem querer.** Volte ao Acompanhamento: o SICODE avisa "Nota ainda em atividade" e reabre a nota. Use **Salvar** com frequência.

**Preciso trocar de nota antes de terminar.** Use **Esperar** (sem motivo) ou **Pausar** (com motivo) na nota atual.

**O SICODE disse "produção ZERO".** Confira **Qtd Ativos**. Se zero for o correto, pode seguir.

**O informe aparece como "Informe em revisão".** O informe foi rejeitado e está em revisão; aguarde o retorno.

---

## Resumo em 30 segundos

1. A nota chega pelo **despacho** e aparece em **Acompanhamento**.
2. **Iniciar** (▶) → confira os dados → informe **Qtd Ativos** e **Resultado** → anexe os **arquivos** → **Salvar**.
3. Vai parar? **Esperar** (sem motivo) ou **Pausar** (com motivo). Terminou? **Encerrar** → **Sim, Continue!**
4. Consulte o que fez em **Meu histórico**.

---

## Controle de versões

| Versão | Data | Descrição | Autor |
|---|---|---|---|
| 0.1 | 11/11/2026 | Primeira versão: Acompanhamento, formulário de publicação, transferência/devolução e histórico. | Will Oliveira |
