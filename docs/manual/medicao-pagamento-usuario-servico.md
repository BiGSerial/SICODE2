# Manual do usuário SICODE — Medição/Pagamento (Versão Usuário de Serviço)

> **Para quem é:** quem **faz a medição** das notas e OVs da atividade **Pagamento**: assume a nota, preenche o formulário e encerra.
> **O que você aprende:** achar e assumir uma nota, trabalhar no formulário (D5 e resultado), pausar ou esperar, encerrar, e usar D5 pendentes, histórico, cancelamento e descancelamento.
> **Existem três versões deste manual:** Despachante, Usuário de Serviço (este) e Despachante Contratado.

---

## 1. Visão geral: o caminho de uma nota

![Caminho de uma nota de Pagamento para o usuário de serviço: Lista, Acompanhamento, Formulário e Meu histórico, com Esperar e Pausar como desvios](img/fluxo-servico-pagamento.svg)

*Fluxo da nota — cada seta é uma ação sua. Esperar e pausar mantêm a nota com você; só o encerramento não tem volta.*

1. Na **Lista de Pagamento**, você escolhe uma nota livre e clica em **Assumir**. A nota passa a ser sua.
2. Ela aparece no **Acompanhamento**, a sua fila de trabalho.
3. Você clica em **Iniciar** e preenche o **formulário de pagamento**.
4. Ao terminar, escolhe o **Resultado** e clica em **ENCERRAR**. Para parar no meio, use **ESPERAR** ou **PAUSAR**.
5. As notas encerradas ficam em **Meu histórico**.

Às vezes uma nota chega a você já **atribuída por um despachante**: nesse caso ela já está no Acompanhamento e você começa no passo 3.

**Onde fica:** menu **Atividades** (topo) → **Pagamento** (lado Serviço). Na lateral esquerda aparecem:

| Item do menu | Para que serve |
|---|---|
| **Lista de Pagamento** | Ver as notas livres e assumir |
| **Acompanhamento** | Sua fila: iniciar, transferir, devolver informe. O número vermelho mostra quantas notas estão com você |
| **Meu histórico** | O que você já concluiu |
| **D5 pendentes** | D5 que ainda precisam ser criadas ou associadas |
| **Cancelamento** | Lista, em andamento e histórico dos pedidos de cancelamento |
| **Descancelamento** | Lista, em andamento e histórico dos pedidos de descancelamento |
| **Encerramento** | Caixa de consulta das ordens que o Encerramento enviou para Medição |

---

## 2. A Lista de Pagamento: achar e assumir notas

![Lista de Pagamento, com os elementos numerados](img/servico-01-lista.png)

*Figura 1 — Lista de Pagamento.*

### 2.1 Ferramentas da tela

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | **Buscar nota ou ordem** | Digite parte do número e a lista filtra sozinha. |
| **2** | Botão de lista | **Busca em massa**: cole várias notas ou ordens de uma vez. |
| **3** | **Nota / OV / Ambos** | Mostra só notas, só OVs ou os dois. |
| **4** | **Todos / No prazo / Vencendo / Vencidos** | Filtra pelo prazo de medição. |
| **5** | **Só livres** | Esconde o que já tem dono. |
| **6** | **Somente D5** | Mostra só as notas que têm D5. |
| **7** | **Filtros** | **Empreiteira**, **Rubrica**, **Região**, **Regional** e **Município**. |
| **8** | **Legenda** | Explica as cores das linhas. |
| **9** | **Exportar Excel** | Gera a planilha da lista. |
| **10** | **Assumir** | Torna a nota sua (ver 2.3). |

Com algum filtro ativo aparece **Limpar tudo**. Os filtros ficam gravados no endereço da página.

### 2.2 Cores das linhas e colunas

| Cor | Situação | O que significa |
|---|---|---|
| Branca | **Livre** | Sem atividade aberta; pode ser assumida. |
| Azul | **Com usuário** | Já está com alguém; o nome aparece no lugar do botão. |
| Âmbar | **Na pilha** | Está na pilha da empresa, ainda sem usuário. |
| Verde | **Concluída** | Concluída há menos de 24 horas, aguardando o SAP. |
| Vermelha | **SAP pendente** | Concluída há 24 horas ou mais sem o SAP atualizar, ou informe rejeitado. |

As colunas são as mesmas do Acompanhamento e estão explicadas na seção 3.2. O rodapé da lista soma o **Valor ADS** da página.

### 2.3 Assumir uma nota

1. Clique em **Assumir** na linha.
2. Abre o aviso **Assumir tarefa**: "Você deseja atribuir a NOTA/OV *(PARCIAL, quando for o caso)* para *(seu nome)*?". A nota ficará no Acompanhamento como sua tarefa, e **nesta lista a atribuição é sempre para você**.
3. Clique em **Sim, assumir** (ou **Não, Cancele!** para desistir). O aviso pode levar alguns segundos para aparecer.
4. Aparece "*(número)* foi atribuído a você com sucesso."

![Aviso Assumir tarefa](img/servico-02-assumir.png)

*Figura 2 — Confirmação de "Assumir tarefa".*

**Várias notas:** marque as caixinhas das linhas e use **Assumir selecionadas**, na barra que aparece na parte de baixo da tela. A janela de atribuição abre com as notas e o destino já fixo em você; o SICODE informa o resultado de cada nota.

**Se der erro** ("OOOOPS! NOTA/OV JÁ ATRIBUÍDA"): outra pessoa pegou a nota antes de você. A mensagem explica o motivo.

---

## 3. O Acompanhamento: sua fila de trabalho

![Acompanhamento de pagamento, com elementos numerados](img/servico-03-acompanhamento.png)

*Figura 3 — Acompanhamento.*

Aqui ficam **somente as notas que estão com você**, com as de prioridade primeiro e, depois, as mais antigas.

### 3.1 Ferramentas e botões

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | **Buscar nota ou material** | O botão ao lado faz busca em lote. |
| **2** | **Nota / OV / Ambos** | Filtra o tipo. |
| **3** | **Vencidos** | Mostra só o que já passou do prazo de medição. |
| **4** | **Vencendo** | Mostra o que está perto de vencer. |
| **5** | **Filtros** | Empreiteira, Rubrica, Região, Regional e Município. |
| **6** | **Produção / Transferências** | Alterna entre as suas notas de trabalho e as transferidas. |
| **7** | **Exportar D5** | Exporta as D5 da sua fila. |
| **8** | **Exportar Excel** | Exporta a lista. |
| **9** | **Iniciar** | Abre o formulário de pagamento da nota. |
| **10** | **Transferir** (⇄) | Passa a nota para outro usuário. |
| **11** | **Devolver informe** | Devolve o informe parcial para a empreiteira (só em notas parciais). |

O botão vermelho **Finalizar** aparece quando o informe foi **cancelado**: ele finaliza a atividade por cancelamento e registra na análise quem cancelou e quando.

Se a linha mostrar **Bloqueada**, a nota não pode ser iniciada agora.

> **Prazo de medição.** O prazo conta em dias úteis: na **parcial**, da aprovação do engenheiro; no **final**, da entrega da ADS. A regra vem da região. A coluna fica vermelha quando vence.

### 3.2 Entendendo as colunas

| Coluna | O que é |
|---|---|
| **Tipo** | **Parcial** ou **Final**. |
| **Nota** | Número da nota/OV; com D5, vem dentro de um selo **D5**. Dê um **duplo clique** para ver os detalhes do informe. Podem aparecer **Prioridade** e **ADS tácita** (**Entregue** ou **Não entregue**). |
| **Arquivos** | Pasta com os arquivos da nota. |
| **Ordem** | Número(s) da ordem no SAP. |
| **Valor ADS** | Valor do informe (ou da parcial). |
| **Operações 30 · 40 · 50** | Situação das operações 0030, 0040 e 0050 de cada ordem no SAP (por exemplo, **LIB** e **CONF**). |
| **Empresa** | Empresa do informe. |
| **Saldo PEP** | Saldo disponível do PEP da ordem. |
| **Município** | Cidade da obra. |
| **Execução** | Data de execução informada no informe. |
| **ADS** | Data de entrega da ADS e há quantos dias. |
| **Prazo medição** | Quando vence e quantos dias faltam (ou passaram). |
| **Status** | **Atribuído**, **Em andamento**, **Em pausa** etc. Clique para ver o histórico do status. |

### 3.3 Quando você já tem uma nota em andamento

Só se trabalha **uma nota por vez**. Se você sair do formulário sem encerrar, esperar ou pausar, ao voltar ao Acompanhamento aparece o aviso **"Nota ainda em atividade"**:

![Aviso: nota ainda em atividade](img/pre-analise-08-aviso-nota-em-atividade.png)

*Figura 4 — Aviso ao voltar com uma nota em andamento.*

Para iniciar outra nota, a atual precisa ser **encerrada ou pausada**. Clique em **OK**: o formulário da nota em andamento abre sozinho, para você continuar de onde parou.

---

## 4. O formulário de pagamento

Ao clicar em **Iniciar**, o formulário abre numa janela sobre a tela. O SICODE muda o status da nota para **Em andamento** e registra que você a iniciou. Você pode fechar e voltar depois: o que foi salvo fica guardado.

![Formulário de pagamento](img/servico-04-formulario.png)

*Figura 5 — Formulário de pagamento (nota final com D5 já processada). Nomes de pessoas e empresas estão desfocados.*

### 4.1 O que o formulário mostra

**Cabeçalho.** Tipo da atividade (**Pagamento**), número da **Nota/OV**, o **Escopo** (por exemplo, **Geral**), município e rubrica.

**Dados da nota.** **Ordens**, **Data informada**, **Escopo medido**, **Data SICODE** e **Responsável Execução**. São dados para conferência.

**D5 • Informações.** O que aparece aqui depende da nota:

| Situação da nota | O que você vê |
|---|---|
| **A nota já tem D5 processada** | "Esta nota já possui D5 registrada." com **Nota D5**, **Motivo**, **Código**, **Local de instalação**, **Empresa**, **Usuário**, datas (criada, despachada, concluída), **Status**, **Observações**, **Arquivos Evidências** (com **Baixar**) e o **Histórico de Produção** de todas as etapas. |
| **A D5 existe, mas ainda não foi fiscalizada** | O alerta **"Atenção: Conferência Obrigatória das Informações D5"** e os campos para conferir: **Número da D5**, **Empresa**, **Motivo D5**, **Codificação**, **Local de Instalação**, **Conjunto**, **Elemento PEP** e **Descrição**. |
| **O fiscal encerrou sem solicitar D5** | O bloco **Criar D5** (ver 4.2). |

> ⚠ **Atenção:** o alerta de conferência pede que, antes de encerrar, você verifique se o **número da D5** está correto, se a **empresa** corresponde à execução, os dados de **localização e conjunto** e a **descrição**. **Depois de encerrar, não é possível retornar nem alterar essas informações.**

### 4.2 Criar uma D5

Se o fiscal encerrou a atividade sem solicitar a D5, você pode criá-la pelo próprio formulário:

1. Clique em **Criar D5**. (**Cancelar criação** desiste.)
2. Em **Fiscal que encerrou a atividade**, escolha o fiscal (há a opção "Nenhum", quando não houve fiscal na atividade anterior). O SICODE mostra quando cada fiscal encerrou.
3. Clique em **Próximo** e preencha **Número da D5**, **Empresa**, **Motivo**, **Codificação**, **Local de instalação**, **Conjunto**, **PEP**, **Observações da D5** e, se quiser, **Anexar arquivos na D5**. Os arquivos ficam visíveis internamente, só nessa D5.
4. A D5 **só é cadastrada quando você encerrar**. Confira tudo antes: depois do encerramento não é possível alterar. Ela segue para a empreiteira como no 1º ciclo.

Se faltar algum dado, o SICODE avisa **"Dados da D5 incompletos"** e lista o que falta.

### 4.3 Parâmetros de encerramento

![Resultado escolhido e botões do formulário](img/servico-05-resultado-encerrar.png)

*Figura 6 — Resultado escolhido, observação e botões. Com o resultado escolhido, o ENCERRAR fica habilitado.*

1. **Resultado** (obrigatório): *Liberação de carta*, *Pagamento parcial*, *Pagamento total com retenção de carta* ou *Pagamento total*. Sem resultado, o SICODE mostra "Selecione um resultado para encerrar." e o botão **ENCERRAR** fica desabilitado.
2. **Escopo a encerrar** (só quando a nota tem mais de um escopo): marque ao menos um. Sem isso, "Selecione ao menos um escopo."
3. **Observação:** campo livre para contextualizar a medição, a liberação de D5 ou outras observações. O ícone ao lado do título copia o texto. Quando a medição cria a D5, a observação também explica que ela será criada e despachada para a empreiteira.
4. O painel **Próximo passo**, no rodapé, diz o que falta: por exemplo, "Resultado — Selecione o resultado da medição."

### 4.4 Botões do rodapé

| Botão | O que faz |
|---|---|
| **SALVAR** | Guarda o que você preencheu e mantém a nota em andamento. |
| **ESPERAR** | Guarda o formulário, **fecha** e deixa a nota na sua fila com status **Iniciada**. Não pede motivo. |
| **PAUSAR** | Interrompe o trabalho. Pede o **motivo** (obrigatório). A nota fica **Em pausa**. |
| **ENCERRAR** | Conclui a medição. Só habilita com o resultado escolhido. |

**Pausar.** Abre a janela **Pausar nota**, com a nota, a data e o contador **Paradas** (por exemplo, "0 / 100": quantas notas você já pausou e o limite). Escreva o motivo e confirme em **PAUSAR**; **CANCELAR** volta sem pausar.

![Janela de pausa](img/servico-06-pausa.png)

*Figura 7 — Janela "Pausar nota".*

**Encerrar, passo a passo:**

1. Confira os dados e, se houver, a D5.
2. Escolha o **Resultado** (e o **Escopo a encerrar**, se pedido).
3. Clique em **ENCERRAR**.
4. Leia o aviso **"Encerramento de serviço"** (ou **"Encerramento de serviço parcial"**, nas notas parciais). Ao confirmar, você declara que **seguiu todos os procedimentos em relação às transações no SAP**.
5. Clique em **Sim, Continue!** Para desistir, clique em **Não, Cancele**: o SICODE responde "Cancelado! Ação Cancelada." e a nota continua em andamento.

> ⚠ **Encerrar não pode ser desfeito.** Se for apenas parar, use **ESPERAR** ou **PAUSAR**.

---

## 5. D5 pendentes

![D5 pendentes para criação](img/servico-07-d5-pendentes.png)

*Figura 8 — D5 pendentes para criação.*

Lista as D5 que ainda precisam ser criadas ou associadas à nota. Use **Pesquisa** (quantidade por página e **Buscar**) e os **Filtros adicionais** (**Empreiteira**, **Tipo**, **Município** e **Despacho de/até**), depois **Aplicar**. Colunas: **Nota**, **Empresa**, **Local**, **Conjunto**, **PEP**, **Codificação**, **Motivo**, **Descrição**, **Despacho** e **Nota D5** (mostra **SEM D5** quando ainda não existe). **Editar**, em cada linha, abre os dados. **Exportar** gera a planilha.

**Associar D5 em massa.** O botão **Associar D5** abre uma janela para vincular várias D5 de uma vez:

![Associar D5 em massa](img/servico-08-associar-d5.png)

*Figura 9 — Associar D5 em massa.*

1. Cole as linhas na ordem **Nota ou Ordem**, **Nota D5** e **Nº do informe** (o informe é obrigatório quando a nota tiver mais de uma D5; use as colunas Nota, Nota D5 e Informe da exportação). Pode separar por espaço, vírgula, ponto e vírgula ou quebra de linha.
2. Clique em **Processar**. O **Resumo do processamento** mostra **Prontas**, **Divergentes**, **Sem solicitação** e **Ignoradas**. Notas já despachadas aparecem como **DESPACHADA** e não são alteradas.
3. Revise e clique em **Confirmar alterações**. **Cancelar** fecha sem alterar.

---

## 6. Meu histórico

![Histórico de atividades de Pagamento](img/servico-09-historico.png)

*Figura 10 — Meu histórico.*

Consulta das produções que você concluiu. Busque por texto, filtre por **Rubrica** (**Aplicar Filtro** / **Limpar Filtro**). Colunas: **Note**, **Rubrica**, **Município**, **Grupo**, **Descrição**, **Iniciado**, **Concluído**, **Tempo parado** e **Resultado** (por exemplo, **Pagamento parcial** ou **Pagamento total**).

---

## 7. Cancelamento

O grupo **Cancelamento** é para quem **executa** os pedidos de cancelamento de uma nota. Os pedidos são abertos por outras pessoas e chegam a você pela lista.

### 7.1 Lista para cancelamento

![Lista para cancelamento](img/servico-10-cancelamento-fila.png)

*Figura 11 — Lista para cancelamento.*

Mostra as solicitações **disponíveis para assumir**, com **Nota**, **Ordens**, **Escopo** (por exemplo, **Nota inteira**), **Categoria**, **Solicitante** e **Solicitado em**. Clique em **Assumir** na linha, ou marque várias e use **Assumir selecionadas**. Há **Consulta em massa** (cole notas ou ordens) e **Exportar**.

### 7.2 Em andamento

![Cancelamentos em andamento](img/servico-11-cancelamento-andamento.png)

*Figura 12 — Em andamento.*

As solicitações **atribuídas a você**. Use **Consulta em massa**, o filtro de escopo (**Todos os escopos**, **Nota inteira**, **Ordens específicas**, **Somente informe(s)**) e as ações **Exportar lista**, **Encerrar em massa**, **Reabrir em massa** e **Revisar em lote**. O **encerramento em lote** só é permitido para solicitações **do mesmo escopo** (Nota inteira ou Informe). A tabela traz **Nota**, **Ordens**, **Escopo**, **Categoria**, **Status**, **Aprovação Eng.** e **Assumido em**. Quando não há nada, aparece "Nenhuma solicitação atribuída."

### 7.3 Histórico

![Histórico de cancelamentos](img/servico-12-cancelamento-historico.png)

*Figura 13 — Histórico de cancelamentos.*

As solicitações encerradas, com visão **Tudo**, **Minha hierarquia** ou **Linha de sucessão** e filtro por **Solicitante** (segure **Ctrl** para escolher mais de um). Colunas: **Nota**, **Ordens**, **Solicitante**, **Executor**, **Categoria**, **Status**, **Encerrado em** e **Tempo**. **Exportar** gera a planilha.

---

## 8. Descancelamento

O grupo **Descancelamento** funciona como o de cancelamento, para os pedidos de **desfazer** um cancelamento.

![Lista para descancelamento](img/servico-13-descancelamento-fila.png)

*Figura 14 — Lista para descancelamento.*

- **Lista para descancelamento:** solicitações disponíveis para assumir (**Nota/OV**, **Ordens**, **Escopo**, **Solicitante**, **Solicitado em**). Há **Buscar**. Sem pedidos, aparece "Nenhuma solicitação disponível."
- **Em andamento:** as solicitações que você assumiu (**Assumido em**). Sem pedidos, "Nenhuma solicitação em andamento."
- **Histórico de descancelamento:** solicitações **concluídas ou rejeitadas**, com busca e **Data inicial / Data final**. Colunas: **Nota/OV**, **Ordens**, **Escopo**, **Status**, **Solicitante**, **Finalizado por** e **Finalizado em**.

---

## 9. Caixa do Encerramento

No grupo **Encerramento** há a **Caixa do Encerramento — Medição**: as ordens que o Encerramento está acompanhando e as que enviou para a Medição. É **só consulta**: não há nada a responder, e a ordem sai da caixa sozinha quando o status muda.

---

## 10. Glossário

| Termo | O que é |
|---|---|
| **Nota / OV** | Número do serviço no SAP (nota) ou da ordem de venda (OV). |
| **Informe** | Relatório da obra. Pode ser **parcial** ou **final**. |
| **Escopo** | Parte da obra medida: **Rede**, **Ligação** ou **Geral**/**Ambos**. |
| **D5** | Nota de correção (reparo) ligada ao informe. Enquanto a D5 não é fiscalizada, a carta fica retida. |
| **ADS** | Entrega da ADS do informe; **ADS tácita** é a entrega presumida. |
| **Prazo de medição** | Prazo, em dias úteis, para medir. Parcial: da aprovação do engenheiro. Final: da entrega da ADS. A regra vem da região. |
| **PEP** | Elemento de custo da ordem; o **Saldo PEP** é o saldo disponível. |
| **Pilha** | Fila da empresa, ainda sem pessoa. |

---

## 11. Dúvidas frequentes

**Não encontro uma nota.** Clique em **Limpar tudo**. Ela pode estar com outra pessoa (veja a cor da linha) ou já ter sido concluída.

**O botão Assumir não aparece.** A nota já tem dono. O nome aparece no lugar do botão.

**O botão ENCERRAR está desabilitado.** Escolha o **Resultado** (e o **Escopo a encerrar**, se pedido). O painel **Próximo passo** mostra o que falta.

**Fechei o formulário sem querer.** Volte ao Acompanhamento. O SICODE avisa "Nota ainda em atividade" e reabre a nota. O que você salvou foi mantido; use **SALVAR** com frequência.

**Preciso trocar de nota antes de terminar.** Use **ESPERAR** (sem motivo) ou **PAUSAR** (com motivo) na nota atual.

**Assumi a nota errada.** Use **Transferir** (⇄) no Acompanhamento ou fale com o despachante, que pode desatribuir.

**Não consigo iniciar a nota (Bloqueada).** A nota está bloqueada neste momento. Fale com o despachante.

---

## Resumo em 30 segundos

1. **Lista de Pagamento** → **Assumir** → **Sim, assumir**.
2. **Acompanhamento** → **Iniciar**.
3. No formulário, confira a D5, escolha o **Resultado** e **SALVE**.
4. Vai parar? **ESPERAR** (sem motivo) ou **PAUSAR** (com motivo). Terminou? **ENCERRAR** → **Sim, Continue!**
5. Consulte o que fez em **Meu histórico**.

---

## Controle de versões

| Versão | Data | Descrição | Autor |
|---|---|---|---|
| 0.1 | 10/11/2026 | Primeira versão: Lista, Acompanhamento, formulário de pagamento, D5 pendentes, histórico, cancelamento e descancelamento. | Will Oliveira |
