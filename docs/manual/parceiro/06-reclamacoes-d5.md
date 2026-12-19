## 8. Reclamações

### 8.1 Para que serve

Quando um cliente reclama de uma obra, a EDP abre uma **reclamação** e cria uma **medida** (ação corretiva) para a parceira executar. Cada medida vira uma **atividade (Job)**, com prazo (**SLA**). Esta área mostra **as reclamações destinadas a você**.

**Onde fica:** menu lateral → **Reclamações**.

| Item do menu | Para que serve |
|---|---|
| **Aguardando resolução** | Reclamações destinadas ao seu usuário, ainda abertas |
| **Meu histórico** | Reclamações que você já concluiu |

### 8.2 Aguardando resolução

![Reclamações do parceiro, com busca, registros por página e botões](img/parceiro-recl-01-lista.png)

*Figura 33 — Reclamações aguardando resolução.*

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | **Buscar** e **Registros por página** | Procure por nota, cidade ou texto do job; escolha 10, 25, 50 ou 100 linhas. |
| **2** | **Exportar em tela** | Baixa o que está na tela. |
| **3** | **Limpar** | Desfaz a busca. |

**Colunas:** **Prioridade** · **Reclamação** · **Tipo** · **Nota ref.** · **Município** · **SLA do job** (prazo da atividade) · **Descrição do job** · **Status** · **Ações**. Sem demandas, aparece "*Nenhuma demanda destinada a você com os filtros atuais*".

### 8.3 Atender uma reclamação — passo a passo

1. Clique na ação da linha para abrir a **medida**. O topo mostra o **Job** e a **Medida**, o **responsável**, o **despachante**, o **status** e a **prioridade**.
2. Leia, nesta ordem: **Dados da reclamação** (número, tipo, município, abertura, conclusão desejada), **Resumo da reclamação**, **Instruções desta atividade**, **Cronograma da medida** e **Código / causa**.
3. Clique em **Iniciar atividade** para registrar o início do atendimento. **A partir daí o SLA da atividade passa a ser contado.**
4. Execute a medida. Em **Obras/Notas associadas à medida**, use **Associar notas** para vincular as notas atendidas.
5. Se a medida **exige anexos**, o quadro avisa quantos arquivos já foram anexados. **Anexe pelo menos um arquivo antes de encerrar.**
6. Escreva o **parecer técnico final / motivo do encerramento** e clique em **Encerrar atividade**.

> ⚠ O encerramento registra o Job como concluído, mas **o SLA continua sendo contado** para fins de análise. Encerre assim que terminar.

### 8.4 Meu histórico

![Histórico de reclamações concluídas pelo usuário](img/parceiro-recl-02-historico.png)

*Figura 34 — Meu histórico de reclamações.*

Lista as reclamações que **você** concluiu. Use **Buscar por nota / observação**, **Mês de encerramento** ou **Data início** e **Data fim**, e **Limpar** para recomeçar. Sem registros, aparece "*Nenhum registro encontrado para os filtros informados*".

### 8.5 Dúvidas de reclamações

**Não aparece nenhuma reclamação.** As demandas são **atribuídas a um usuário**. Peça ao despachante da EDP para atribuir.

**Encerrei e o SLA continua.** É o esperado: o SLA mede o tempo de atendimento mesmo depois do encerramento.

---

## 9. Notas D5

### 9.1 Para que serve

**D5** é uma nota de reparo/serviço complementar que a EDP **despacha** para a empresa parceira executar e **concluir**. Podem ser **metas atuais** ou **passivos** (D5 antigas, importadas da base de passivos em aberto). Na tela você conclui cada D5 informando quem fez e anexando as evidências.

**Onde fica:** menu lateral → **Notas D5**.

| Item do menu | Para que serve |
|---|---|
| **Aguardando resolução** | D5 despachadas para sua empresa, ainda não concluídas (número vermelho = quantas) |
| **Notas rejeitadas** | D5 devolvidas para correção |
| **Meu histórico** | D5 que a empresa já concluiu e em que etapa da medição estão |

### 9.2 Aguardando resolução

![Lista de D5 em espera de execução](img/parceiro-d5-01-lista.png)

*Figura 35 — D5 em espera de execução.*

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | **Exportar Excel** | Baixa a lista filtrada. |
| **2** | Aba **Metas atuais** | Só as D5 do ciclo corrente. |
| **3** | Aba **Passivos** | Só as D5 antigas (passivos). A aba **Tudo** junta as duas. |
| **4** | Filtro **Empresa** (e **Período**) | Escolha a empresa/filial e as datas de despacho. |
| **5** | Coluna **PEP** | Código do projeto (parcialmente oculto nas imagens). |
| **6** | Coluna **Codificação** | Tipo do reparo (ex.: *002_REPARO*). |
| **7** | **Concluir** | Abre a janela de conclusão da D5. |

A coluna **Despachada** mostra a data e há quantos dias (em vermelho quando atrasada). O campo de busca aceita nota, ordem, **PEP** ou local, e o botão ao lado permite a **busca em massa**.

### 9.3 Concluir uma D5 — passo a passo

1. Clique em **Concluir** na linha da D5.

![Janela de conclusão da D5](img/parceiro-d5-02-concluir.png)

*Figura 36 — Conclusão da D5.*

2. Confira **Dados da D5**: local de instalação, conjunto, PEP, empresa, motivo, codificação, escopo encerrado e detalhes. Em D5 de passivo, o botão **Editar** deixa ajustar os detalhes.
3. Em **Evidências anexadas** há três abas: **da empreiteira**, **da fiscalização** e **sem origem identificada**. Para anexar, arraste os arquivos para **Adicionar evidências da empreiteira** ou clique na área. Limite: **40 MB por arquivo, até 40 arquivos e 90 MB por lote**.
4. No quadro **Concluir D5**, preencha o **Responsável pela informação** (obrigatório) e as **Observações**.
5. Clique em **Encerrar**. O SICODE registra a **data e a hora** da conclusão e vincula as evidências à D5. **Cancelar** fecha sem concluir.

> ⚠ Conclua só depois de executar o reparo e anexar as evidências: a fiscalização usa essas fotos para aprovar.

### 9.4 Notas rejeitadas

Mostra as D5 que a fiscalização **devolveu para correção**, no mesmo formato da lista anterior. Abra com **Concluir**, ajuste o que foi pedido, anexe novas evidências e **Encerrar** de novo.

![Lista de D5 rejeitadas](img/parceiro-d5-03-rejeitadas.png)

*Figura 37 — D5 rejeitadas.*

### 9.5 Meu histórico

![Histórico de D5 concluídas](img/parceiro-d5-04-historico.png)

*Figura 38 — Histórico de D5.*

Lista as D5 **concluídas**, com **Despachada**, **Concluída** e a **Situação** (por exemplo *Aguardando fiscalização*). **Ver D5** abre o resumo com os dados, o vínculo com o informe e o **histórico de produções** (fiscalização, pagamento etc.).

![Detalhes de uma D5 concluída](img/parceiro-d5-05-ver.png)

*Figura 39 — Detalhes da D5 e histórico.*

### 9.6 Dúvidas de D5

**Não consigo concluir.** Preencha o **Responsável pela informação**; é obrigatório.

**A D5 voltou rejeitada.** Veja o motivo na fiscalização, corrija e conclua de novo em **Notas rejeitadas**.

**O que são passivos?** D5 antigas importadas da base de passivos em aberto. Elas têm os mesmos passos das metas atuais.

---
