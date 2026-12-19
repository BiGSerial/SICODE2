# Manual do usuário SICODE — Medição/Pagamento (Versão Despachante Contratado)

> **Para quem é:** quem trabalha numa **empresa contratada (parceira)** e distribui, dentro da própria empresa, as notas e OVs de **Pagamento** que a EDP despachou para ela.
> **O que você aprende:** achar as notas da sua empresa, atribuí-las às pessoas certas, acompanhar o andamento e saber o que fica por conta do despachante da EDP.
> **Existem três versões deste manual:** Despachante, Usuário de Serviço e Despachante Contratado (este).

---

## 1. Visão geral: o caminho de uma nota

![Caminho de uma nota de Pagamento para o despachante contratado: Pilha da empresa, Atribuída, Em execução e Finalizada](img/fluxo-despacho-contratado.svg)

*Fluxo da nota — a EDP despacha para a pilha da sua empresa; você atribui a uma pessoa da empresa; a pessoa mede e encerra.*

1. O despachante da **EDP** envia a nota para a **pilha da sua empresa**.
2. Você abre a **Lista para Pagamento** e **atribui** a nota a uma pessoa da sua empresa.
3. A pessoa **inicia** a medição, preenche o formulário e **encerra**. Esse trabalho está descrito no manual da Versão Usuário de Serviço.
4. Você acompanha tudo no **Controle de Pagamento**.

**O que é diferente para o contratado.** O SICODE aplica uma regra própria ao usuário de contrato:

- você só atribui **individualmente**, para uma pessoa. **Não existe envio para a pilha**: se tentar, o SICODE avisa "*Usuário com contrato deve atribuir a atividade, não enviar para pilha.*";
- você só enxerga e atribui as notas **da sua empresa**. Quem está cadastrado na **matriz** enxerga também as **filiais**;
- algumas correções (como **desatribuir**) ficam com o despachante da EDP (ver seção 5).

**Onde fica:** menu **Atividades** (topo) → **Pagamento** (lado Despacho). Os itens **Lista para Pagamento** e **Controle de Pagamento** abrem automaticamente a versão da parceira.

---

## 2. A Lista para Pagamento da sua empresa

A tela mostra as "**Notas e OVs da sua empresa prontas para atribuição**". Marque as linhas, escolha o responsável e acompanhe os prazos pela cor.

### 2.1 Ferramentas da tela

| Elemento | O que faz |
|---|---|
| **Buscar nota ou ordem** | Digite parte do número e a lista filtra sozinha. |
| Botão de lista | **Busca em massa**: cole várias notas ou ordens de uma vez. |
| **Nota / OV / Ambos** | Mostra só notas, só OVs ou os dois. |
| **Só livres** | Mostra só o que ainda não foi atribuído a ninguém. |
| **Somente D5** | Mostra só as notas que têm D5. |
| **Filtros** | Os filtros da lista. Cada filtro ativo vira uma etiqueta com **×**. |
| **Exportar Excel** | Gera a planilha em segundo plano; o SICODE avisa por notificação quando estiver pronta. |
| **Limpar tudo** | Aparece quando há filtro ativo. |

**Busca em massa.** Cole as notas ou ordens (uma por linha ou separadas por espaço, vírgula ou ponto e vírgula). **Buscar em qualquer status** ignora o filtro de status da lista, mas continua respeitando as regras de contrato e de acesso. **Aplicar busca** filtra; **Limpar** apaga o texto; **Cancelar** sai.

### 2.2 Cores das linhas

| Cor | Situação | O que significa |
|---|---|---|
| Branca | **Livre** | Sem atividade aberta; pode ser atribuída. |
| Azul | **Com usuário** | Atribuída a uma pessoa e em andamento; o nome aparece no lugar do botão. |
| Âmbar | **Na pilha** | Na pilha da empresa, ainda sem pessoa. |
| Verde | **Concluída** | Concluída há menos de 24 horas, aguardando o SAP. |
| Vermelha | **SAP pendente** | Concluída há 24 horas ou mais sem o SAP atualizar, ou informe rejeitado. |

### 2.3 Entendendo as colunas

| Coluna | O que é |
|---|---|
| **Tipo** | **Final** ou **Parcial**; no final, o escopo do informe. |
| **Nota** | Número da nota/OV, com selo **D5** quando houver. Abaixo, **Informe #** e **Parcial #**. |
| **Ordem** | Número(s) da ordem no SAP. |
| **MOA aberto** | Valor em aberto da medição. Na versão da parceira, esta coluna substitui o "Valor ADS" da lista do despachante da EDP. O rodapé soma a página. |
| **Operações 30 · 40 · 50** | Situação, no SAP, das operações 0030, 0040 e 0050 de cada ordem (por exemplo, **LIB**, **CONF**). |
| **Centro** | Centro da ordem. |
| **Empresa** | Empresa do informe. |
| **Final OP20** | Data real de fim da operação 0020. |
| **Saldo PEP** | Saldo disponível do PEP da ordem. |
| **Informe** | Número do informe. |
| **ADS** | Data de entrega da ADS. Verde até 14 dias, âmbar até 20 dias, vermelho acima. |
| **Fiscalizado** | Data da fiscalização (na parcial, a fiscalização + 5 dias: verde com 5 dias ou mais, âmbar abaixo disso, vermelho vencido). |
| **Vencimento** | Prazo de medição. Verde acima de 15 dias restantes, âmbar até 15, vermelho vencido. |
| **Ação** | **Atribuir**, ou o nome de quem está com a nota. |

---

## 3. Atribuir notas

### 3.1 Uma nota

1. Na linha da nota, clique em **Atribuir**.
2. Abre a janela de atribuição. Para o contratado, o destino é sempre **Individual**.
3. Escolha o **Usuário** da sua empresa (use **Buscar usuário** para achar pelo nome).
4. Confira o **Escopo** dos itens e clique em **Despachar**. **Cancelar** fecha sem fazer nada.

### 3.2 Várias notas de uma vez

1. Marque as caixinhas das linhas (ou a do cabeçalho, para a página inteira).
2. Na **barra de seleção** que aparece na parte de baixo da tela, clique em **Atribuir selecionadas** (ou **Exportar selecionadas**).
3. Escolha o usuário e clique em **Despachar**. O SICODE informa o resultado de cada nota.

Linhas que não podem ser atribuídas (por exemplo, as que já estão com alguém) ficam com a caixinha desabilitada.

---

## 4. O Controle de Pagamento da sua empresa

O Controle mostra **o que já foi despachado**: quem está com cada nota, há quantos dias e como está o prazo. Aqui **não se despacha**: só se acompanha e se corrige. Para atribuir, use **Ir para a Lista para Pagamento**.

### 4.1 Painel de status e filtros

- **Cartões de status:** **Em controle** (total), **Não atribuído**, **Atribuído**, **Em pausa** e **Finalizado**. Clique num cartão para ligar ou desligar aquele status no filtro.
- **Buscar** por nota, ordem ou rubrica; o botão ao lado faz busca em massa.
- **Nota / OV / Ambos** e **Prazo da medição**: **Todos**, **No prazo**, **Vencendo** ou **Vencido**.
- **Filtros** do controle e **Exportar Excel** (em segundo plano, com aviso por notificação).

### 4.2 Entendendo as colunas

| Coluna | O que é |
|---|---|
| **Tipo / Nota / Ordem / Valor ADS** | Como na Lista. Na nota podem aparecer **Prioridade** (clique para ver o motivo) e **ADS tácita** (**Entregue** ou **Não entregue**). |
| **Empresa do informe** | Empresa do informe. |
| **Rubrica / Município** | Tipo da nota e cidade. |
| **Empresa** e **Usuário** | Em colunas separadas: a empresa e a pessoa que está com a nota. |
| **Informe** | Número do informe. |
| **Despachado** | Quando foi despachado e há quantos dias. |
| **Atribuído** | Quando foi atribuído à pessoa e há quantos dias. |
| **Prazo medição** | Prazo para medir. Verde: mais de 4 dias para vencer. Âmbar: até o vencimento. Vermelho: vencido. |
| **Status** | **Não atribuído**, **Atribuído**, **Em andamento**, **Em pausa** ou **Finalizado**. Clique para ver o histórico de status. |

> Nesta versão do Controle **não aparece a coluna Saldo PEP**, que existe no Controle do despachante da EDP.

### 4.3 Ações da linha (menu ⋮)

| Ação | Quando aparece | O que faz |
|---|---|---|
| **Atribuir** | Nota **Não atribuída** | Abre a janela de atribuição. |
| **Editar** | Sempre | Abre a janela com os dados atuais e o novo destino (empresa e usuário). |
| **Re-atribuir** | Nota **Finalizada** | Reabre a nota para a mesma pessoa continuar. |
| **Priorizar / Remover prioridade** | Conforme o caso | Marca ou desmarca a prioridade; ao priorizar, o **motivo** é obrigatório. |
| **Remover despacho** | Conforme o caso | Apaga o despacho: use só com certeza. |

---

## 5. O que fica com o despachante da EDP

Algumas ações não estão disponíveis para o usuário de contrato, e o SICODE as bloqueia mesmo que o botão apareça:

- **Desatribuir**, individualmente ou em massa. Se uma nota foi atribuída à pessoa errada, peça ao despachante da EDP para desatribuir, ou use **Editar** para escolher outro destino.
- **Enviar para a pilha** da empresa (a pilha é alimentada pela EDP).

Os grupos **Cancelamento** e **Encerramento** do menu são consultas e fluxos do despachante da EDP e do usuário de serviço.

---

## 6. Glossário

| Termo | O que é |
|---|---|
| **Nota / OV** | Número do serviço no SAP (nota) ou da ordem de venda (OV). |
| **Informe** | Relatório da obra. Pode ser **parcial** ou **final**. |
| **D5** | Nota de correção (reparo) ligada ao informe. |
| **Pilha** | Fila da empresa: notas despachadas para a empresa, ainda sem pessoa. |
| **MOA aberto** | Valor em aberto da medição. |
| **Prazo de medição** | Prazo para medir. Na parcial conta da aprovação do engenheiro; no final, da entrega da ADS. A regra vem da região. |
| **PEP** | Elemento de custo da ordem; o **Saldo PEP** é o saldo disponível. |

---

## 7. Dúvidas frequentes

**Não vejo as notas de uma filial.** Você enxerga as filiais só se estiver cadastrado na **matriz**. Fale com a administração do SICODE.

**Não consigo enviar a nota para a pilha.** Para o usuário de contrato isso não existe: atribua direto a uma pessoa da empresa.

**Atribuí para a pessoa errada.** Peça ao despachante da EDP para desatribuir, ou use **Editar** no Controle e escolha outro destino.

**A nota não aparece na Lista.** Ela pode já estar atribuída (veja no **Controle**). Use a **busca em massa** com **Buscar em qualquer status**.

**A planilha demorou.** O Excel é gerado em segundo plano: o SICODE avisa por notificação quando estiver pronto.

---

## Resumo em 30 segundos

1. **Lista para Pagamento** → ache a nota da sua empresa → **Atribuir** → escolha a pessoa → **Despachar**.
2. A pessoa mede e encerra (veja a Versão Usuário de Serviço).
3. **Controle de Pagamento** → acompanhe pelos cartões de status e pelo prazo.
4. Para desatribuir, fale com o despachante da EDP.

---

## Controle de versões

| Versão | Data | Descrição | Autor |
|---|---|---|---|
| 0.1 | 10/11/2026 | Primeira versão, escrita a partir do funcionamento das telas. Ainda sem capturas de tela (as telas da parceira só abrem para usuário de contrato com permissão em Pagamento). | Will Oliveira |
