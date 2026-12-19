# Manual do usuário SICODE — Pré-análise e Análise

> **Para quem é:** quem vai trabalhar notas e OVs no SICODE pela primeira vez.
> **O que você aprende:** achar uma nota na lista, assumir, preencher o formulário, pausar e encerrar.
> **Tempo de leitura:** cerca de 10 minutos.

A **Pré-análise** e a **Análise** funcionam do mesmo jeito: as telas são as mesmas e o caminho é o mesmo. A diferença está no **formulário** (o que você preenche ao trabalhar a nota). As diferenças estão reunidas na [seção 6](#6-pré-análise-x-análise-o-que-muda).

---

## 1. Visão geral: o caminho de uma nota

![Caminho de uma nota: Lista, Acompanhamento, Formulário e Meu histórico, com a pausa como laço e o encerramento sem volta](img/fluxo-nota.svg)

*Fluxo da nota — cada seta é uma ação sua. A pausa é um status da sua fila; só o encerramento não tem volta.*

1. Na **Lista**, você escolhe uma nota livre e clica em **Assumir**. A nota passa a ser sua e ninguém mais pode pegá-la.
2. Ela aparece no **Acompanhamento** (a sua fila de trabalho).
3. Você clica em **Iniciar** e preenche o **formulário**.
4. Ao terminar, clica em **Encerrar**. Se precisar parar no meio, clica em **Pausar**.
5. Notas encerradas ficam no **Meu histórico**.

**Onde fica:** menu **Atividades** (topo) → **Pré-análise** ou **Análise**. Na lateral esquerda aparecem as quatro telas:

| Item do menu | Para que serve |
|---|---|
| **Lista de Pré-análise / Lista de Análise** | Ver as notas disponíveis e assumir |
| **Acompanhamento** | Sua fila: iniciar, retomar, pausar, transferir. O número vermelho mostra quantas notas estão com você |
| **Lista de espera** | Notas em espera da atividade |
| **Meu histórico** | O que você já concluiu |

---

## 2. A Lista: achar e assumir notas

![Lista para pré-análise, com os elementos numerados](img/pre-analise-01-lista.png)

*Figura 1 — Lista para pré-análise.*

### 2.1 Ferramentas da tela

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | **Buscar nota** | Digite parte do número da nota e a lista filtra sozinha (espere meio segundo). |
| **2** | Botão de lista (☰) | **Busca em massa**: abre uma janela para você colar várias notas de uma vez (ver 2.3). |
| **3** | **Só livres** | Esconde o que já tem dono e mostra apenas as notas que ninguém assumiu. Clique de novo para desligar. |
| **4** | **Somente MMGD** | Mostra só notas de micro e minigeração distribuída. *(Existe só na Pré-análise.)* |
| **5** | **Rubrica** | Filtra pelo tipo da nota (Mercado, Remoção etc.). Marque uma ou mais opções (ver 2.4). |
| **6** | **Legenda** | Explica o que cada cor de linha significa (ver 2.2). |
| **7** | Caixa de seleção do cabeçalho | Marca **todas** as notas do filtro de uma vez (ver 2.5). |
| **8** | **Assumir** | Torna a nota sua (ver 2.6). |

Quando você usa algum filtro, aparece o botão **Limpar tudo**. Use-o para voltar à lista completa.

Os filtros ficam gravados no endereço da página. Se quiser mandar para um colega a mesma visão, copie o endereço do navegador.

### 2.2 O que significam as cores das linhas

![Legenda das cores da linha](img/pre-analise-02-legenda.png)

*Figura 2 — Legenda aberta (botão 6 da Figura 1).*

| Cor | Significado |
|---|---|
| Branca | **Livre.** Sem atividade aberta; pode ser assumida. |
| Azul | **Com usuário.** Já foi atribuída a alguém e está em andamento. O nome da pessoa aparece no lugar do botão Assumir. |
| Amarela | **Na pilha.** Está na pilha da empresa, ainda sem usuário. |
| Verde | **Concluída.** Terminada há menos de 24 horas; aguardando atualização do SAP. |
| Vermelha | **SAP pendente.** Concluída há 24 horas ou mais e o SAP não foi atualizado, ou o informe foi rejeitado. |

> **Dica:** você só consegue assumir linhas **brancas**. Se o botão **Assumir** não aparece, olhe o nome no lugar dele: é quem está com a nota.

### 2.3 Buscar várias notas de uma vez

![Janela Buscar várias notas](img/pre-analise-04-busca-varias-notas.png)

*Figura 3 — Busca em massa.*

1. Clique no botão **2** da Figura 1.
2. Cole as notas, uma por linha, ou separadas por espaço, vírgula ou ponto e vírgula. O número do **pedido** também vale.
3. Clique em **Aplicar busca**. A lista mostra só essas notas.
4. **Limpar** apaga o texto; **Fechar** sai sem buscar.

### 2.4 Filtrar por Rubrica

![Filtro de rubrica aberto](img/pre-analise-03-filtro-rubrica.png)

*Figura 4 — Menu de filtro.*

Clique em **Rubrica**, marque as opções que quer ver e feche o menu: a lista atualiza uma vez só, ao fechar. Cada filtro ativo aparece como uma etiqueta abaixo da barra, com um **×** para remover.

### 2.5 Entendendo as colunas

| Coluna | O que é |
|---|---|
| **Nota** | Número da Nota/OV. |
| **MMGD** | Selo quando a nota é de micro/minigeração distribuída. *(Pré-análise)* |
| **Criada em** | Data em que a nota foi criada. |
| **Retorno** | Quantas vezes a nota **voltou com inconsistência** nesta atividade. "—" = nunca voltou. *(Pré-análise)* |
| **Pedido** | Número ou tipo do pedido. |
| **Rubrica** | Tipo da nota. |
| **Município** | Cidade da instalação. |
| **Grp1 / Descrição** | Grupo e descrição. *Só aparecem para perfis de gestão.* |
| **Grp2** | Segundo grupo (por exemplo, "Aéreo - Secund. BT"). |
| **Status** | Código de status da nota no SAP. |
| **Data do status** | Quando a nota entrou nesse status. |
| **Prazo real** | Data de vencimento e quantos dias faltam. |
| **Situação** | Selo "Em prazo" ou aviso quando o prazo estiver vencendo/vencido. |

O rodapé mostra quantos registros existem e deixa escolher quantos aparecem por página.

### 2.6 Assumir uma nota

**Uma nota:**

1. Clique em **Assumir** na linha.
2. Leia o aviso: *"Você deseja atribuir a NOTA/OV para você?"* A nota vai para o seu Acompanhamento e nenhum outro usuário poderá assumi-la.
3. Clique em **Sim, Atribua!** (ou **Não, Cancele!** para desistir).
4. Aparece "*foi atribuído a você com sucesso*".

**Várias notas de uma vez:**

1. Marque as caixinhas das linhas (ou a caixinha do cabeçalho, para marcar tudo do filtro).
2. Aparece uma **barra de seleção** na parte de baixo da tela. Clique em **Assumir selecionadas**.
3. Confirme. No final, o sistema informa quantas deram certo e quais falharam e por quê.

**Se der erro** ("OOOOPS! NOTA/OV TRATADA OU EM TRATAMENTO"): outra pessoa já pegou a nota ou ela foi concluída há menos de 24 horas. A mensagem diz quem está com ela. Se achar que é engano, **fale com seu gestor** para atribuir manualmente.

---

## 3. O Acompanhamento: sua fila de trabalho

![Acompanhamento de pré-análise, com elementos numerados](img/pre-analise-05-acompanhamento.png)

*Figura 5 — Acompanhamento.*

Aqui ficam **somente as notas que estão com você**, com as de prioridade primeiro e, depois, as mais antigas.

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | Buscar | Procura por nota, pedido ou material. O botão ao lado faz busca em lote. |
| **2** | **Ver fila de** | Por padrão, "Minha fila". Perfis de gestão podem consultar a fila de outro usuário. |
| **3** | Filtros | Rubrica, Município. |
| **4** | **Produção / Transferências** | Alterna entre suas notas de trabalho e as notas transferidas. |
| **5** | **Status** | Em que pé está a nota: *Em Pausa*, *Em andamento* etc. Clique para ver o histórico desse status. |
| **6** | Botão de ação | **Iniciar** (nota nova), **Continuar** (já em andamento) ou **Retomar** (estava pausada). Abre o formulário. |
| **7** | Transferir (⇄) | Passa a nota para outro usuário. |

Se a linha mostrar **Bloqueada**, a nota não pode ser iniciada agora.

**Prazos em vermelho:** as colunas *Atribuído* e *Prazo real* ficam em vermelho quando a nota está atrasada. Na Figura 5, por exemplo, "81 dias vencidos".

### 3.1 Quando você já tem uma nota em andamento

Só se trabalha **uma nota por vez**. Se você sair do formulário sem encerrar nem pausar, ao voltar ao Acompanhamento o SICODE mostra o aviso **"Nota ainda em atividade"**:

![Aviso: nota ainda em atividade](img/pre-analise-08-aviso-nota-em-atividade.png)

*Figura 6 — Aviso ao voltar com uma nota em andamento.*

O aviso explica que, para iniciar uma nova Nota/OV, a atual precisa ser **encerrada ou pausada**, e lembra que existe um limite de notas interrompidas. Clique em **OK**: o formulário da nota em andamento abre sozinho, para você continuar de onde parou.

---

## 4. O Formulário: trabalhando a nota

Ao clicar em **Iniciar / Continuar / Retomar**, o formulário abre numa janela sobre a tela. Neste momento o SICODE:

- muda o status da nota para **Em andamento**;
- registra no histórico da nota que **você iniciou**;
- se a nota estava pausada, desconta o tempo parado.

> Você pode fechar e voltar depois: o que foi salvo fica guardado. A janela mostra, no alto, a atividade (por exemplo, "Pré-análise") e, no rodapé, os botões **SALVAR**, **PAUSAR** e **ENCERRAR**.

### 4.1 Formulário da Pré-análise

O formulário vai aparecendo conforme você preenche. Ao abrir, só aparecem os dados da nota e o campo **Tipo de Serviço**:

![Formulário da Pré-análise ao abrir](img/pre-analise-09-formulario-inicio.png)

*Figura 7 — Formulário da Pré-análise ao abrir. O nome do cliente está desfocado nesta imagem.*

Depois de escolher o tipo de serviço, o restante é liberado. Siga a ordem abaixo.

**Passo 1 — Confira a nota ("Informações da Nota").** São dados só para leitura: Nota/OV, Cliente, Município, Tipo (rubrica), Data e Pedido. Confirme que é a nota certa.

**Passo 2 — Escolha o "Tipo de Serviço".** É obrigatório e libera o restante do formulário:

| Opção | Grupo |
|---|---|
| Alteração de Carga, Ligação Existente, Ligação Nova, Ligação Provisória, Remoção de Rede | **RR** |
| Iluminação Pública | **IP** |
| Extensão de Rede | **ER** |

**Passo 3 — Se for Extensão de Rede, preencha "Informação do Comprador":** Comprador (já vem com o nome do cliente), Endereço, Matrícula, Área e Documento Analisado.

**Passo 4 — "Informação de Análise":** Número de Instalação, Número do Medidor (ou instalação vizinha), Alimentador, Latitude e Longitude.

A Figura 8 mostra os passos 1 a 4 para **Extensão de Rede**:

![Formulário da Pré-análise para Extensão de Rede: nota, comprador e análise](img/pre-analise-10a-formulario-extensao-dados.png)

*Figura 8 — Dados da nota, informação do comprador e informação de análise (Extensão de Rede). Dados do cliente desfocados.*

**Passo 5 — "Parâmetros de Encerramento".** A tela mostra três etapas numeradas:

1. **Classificação**
   - **Restrições:** escolha o que impede ou condiciona o atendimento (Documentação, Autorização de passagem, Desistência, Duplicidade, Meio ambiente, FUNAI etc.). Se não houver, deixe **SEM RESTRIÇÃO**.
   - **Motivo:** aparece depois de escolher a restrição, com opções específicas dela (por exemplo, em *Documentação*: falta CCIR, IPTU, CAR…). Em alguns casos, como *Meio ambiente* na Figura 9, o sistema não pede motivo.
   - Alguns motivos pedem um dado a mais: **Município** (motivo "Outros", quando a nota não traz município) ou **Reserva** (motivos IEMA e ICMBIO).
   - Com restrição e motivo escolhidos, aparece o botão **Gerar Carta**: ele monta a carta ao cliente já com os seus dados.
2. **Resultado e parecer**
   - **Conclusão:** o resultado da pré-análise. Opções: *ISR - LIBERADO, ENVIADO A CAMPO, ENVIADO AO DESENHO/ORÇAMENTO, ENVIADO CARTA AO CLIENTE, ENVIADO RESPOSTA EMPRESA, ENVIADO PARA CONSTRUÇÃO, ARQUIVADO*. *(A lista pode ser ajustada pela administração.)*
   - **Informações:** texto do parecer. O SICODE **preenche sozinho** um modelo ao escolher a Conclusão (para ER e RR) com os dados que você digitou. Revise e complete o telefone. O ícone de copiar ao lado do título copia o texto.
   - **Carta:** aparece depois de **Gerar Carta**; também tem ícone de copiar.
3. **Confirmação:** os botões do rodapé (4.3).

> ⚠️ **Atenção:** ao escolher ou trocar a **Conclusão**, o campo **Informações** é **reescrito** com o modelo. Escolha a Conclusão **antes** de editar o texto, para não perder o que digitou.

A Figura 9 mostra o restante do formulário (parâmetros de encerramento e botões):

![Parâmetros de encerramento e botões da Pré-análise](img/pre-analise-10b-formulario-extensao-parametros.png)

*Figura 9 — Parâmetros de encerramento e botões. Na Conclusão e nas Informações já aparecem valores salvos desta nota de teste.*

### 4.2 Formulário da Análise

![Formulário da Análise](img/analise-01-formulario.png)

*Figura 10 — Formulário da Análise. Aqui não há "Tipo de Serviço": todos os campos aparecem de uma vez.*

Mesma ideia, com estes campos:

- **Informações da Nota** (leitura) e **Informação de Análise:** Número de Instalação, Número do Medidor, Patrimônio (ESTF), Latitude UTM e Longitude UTM.
- **Informação de Carga:** Carregamento Inicial e Final (%), Queda, Queda Máx e Queda Cliente (%) e Número de Vãos.
- **Parâmetros de Encerramento:** Restrições, Motivo, Município (aqui é uma lista de cidades), Reserva e **Gerar Carta**, como na Pré-análise; mais **MMGD?** (SIM/NÃO, **obrigatório** para encerrar) e **Art.90 (45 dias)?** (SIM/NÃO; o ícone ⓘ ao lado abre uma explicação da regra).
- **Conclusão:** *ISR - LIBERADO, ENVIADO A CAMPO, ENVIADO AO DESENHO, ENVIADO CARTA AO CLIENTE, ENVIADO RESPOSTA EMPRESA, ENVIADO PARA O STATUS 21*. **Informações** e **Carta** são textos livres.

### 4.3 Botões do rodapé

| Botão | O que faz |
|---|---|
| **SALVAR** | Guarda o que você preencheu e mantém a nota em andamento. Use sempre que for sair. |
| **PAUSAR** | Interrompe o trabalho. O sistema pede o **motivo da pausa** (obrigatório). A nota volta ao Acompanhamento como *Em Pausa*, e o tempo parado é registrado separadamente. Há um limite de 50 notas pausadas ao mesmo tempo por pessoa; ao chegar nele, o sistema avisa. |
| **ENCERRAR** | Conclui a nota. |

Ao clicar em **PAUSAR**, abre a janela abaixo. Ela mostra a nota, a data e o contador **Paradas** (por exemplo, "0 / 50": quantas notas você já pausou e o limite). Escreva o motivo e confirme em **PAUSAR**; **CANCELAR** volta ao formulário sem pausar.

![Janela de pausa](img/pre-analise-11-pausa.png)

*Figura 11 — Janela "Pausar". O motivo é obrigatório (campo com asterisco vermelho).*

**Como encerrar, passo a passo:**

1. Escolha a **Conclusão** (sem ela o sistema avisa "*Conclusão não definida*").
2. (Análise) Informe **MMGD** (sem isso o sistema avisa "*Informação obrigatória*").
3. Clique em **ENCERRAR**.
4. Leia o aviso *"Encerramento de serviço"* (Figura 12). Ao confirmar, você declara que **seguiu todos os procedimentos no SAP**.
5. Clique em **Sim, Continue!** Para desistir, clique em **Não, Cancele**: o SICODE responde "Cancelado! Ação Cancelada." e a nota continua em andamento.

![Aviso de encerramento](img/pre-analise-12-aviso-encerramento.png)

*Figura 12 — Confirmação de encerramento.*

> ⚠️ **Encerrar não pode ser desfeito.** Confira tudo antes. Se for apenas parar, use **PAUSAR**.

Depois de encerrar, a nota sai do seu Acompanhamento e vai para o histórico.

---

## 5. Outras telas

### 5.1 Lista de espera

![Lista de espera](img/pre-analise-06-lista-espera.png)

*Figura 13 — Lista de espera (sem notas no momento).*

Mostra as notas em espera para a atividade, com uma caixa de busca. Quando não há nenhuma, aparece a mensagem "**Sem notas em espera**".

### 5.2 Meu histórico

![Meu histórico](img/pre-analise-07-historico.png)

*Figura 14 — Histórico de atividades.*

Consulta das notas que você já concluiu. Use **Pesquisa** (nota, descrição ou nome do arquivo), **Período** (mês de conclusão ou datas inicial/final) e **Limpar datas** para recomeçar. O quadro **Visão administrativa** serve para gestores consultarem o histórico de outro usuário.

---

## 6. Pré-análise x Análise: o que muda

| | Pré-análise | Análise |
|---|---|---|
| **Lista** | Tem a coluna **MMGD**, a coluna **Retorno** e o botão **Somente MMGD** | Não tem esses três; também busca por **grupo**, além da nota |
| **Tipo de Serviço** | Obrigatório, define o texto do parecer (ER/RR/IP) | Não existe |
| **Dados do comprador** | Para Extensão de Rede | Não existe |
| **Informação de Carga** | Não aparece | Carregamento, quedas, vãos |
| **MMGD? / Art.90** | Não pede | MMGD obrigatório; Art.90 também aparece (SIM/NÃO) |
| **Parecer automático** | Sim (ER e RR) | Não; texto livre |
| **Conclusões** | Inclui *ENVIADO AO DESENHO/ORÇAMENTO, PARA CONSTRUÇÃO e ARQUIVADO* | Inclui *ENVIADO AO DESENHO e PARA O STATUS 21* |

---

## 7. Dúvidas frequentes

**Não encontro uma nota.** Clique em **Limpar tudo**. Ela pode estar com outro usuário (veja a cor da linha) ou já ter sido concluída.

**O botão Assumir não aparece.** A nota já tem dono. O nome dele aparece no lugar do botão.

**Assumi a nota errada.** Peça ao gestor, ou use **Transferir** (⇄) no Acompanhamento para passá-la a outro usuário.

**Fechei o formulário sem querer.** Volte ao Acompanhamento e clique em **Continuar** ou **Retomar**. O que você salvou foi mantido; o que não foi salvo pode ser perdido. Use **SALVAR** com frequência.

**"Conclusão inválida".** A opção escolhida não está liberada na configuração atual. Escolha outra da lista ou fale com a administração.

**"Dados atualizados há 1 mês" no topo da lista.** É a data da última carga de dados do SAP. Se estiver muito antiga, avise o suporte.

---

## Resumo em 30 segundos

1. **Lista** → ache a nota → **Assumir** → confirme.
2. **Acompanhamento** → **Iniciar**.
3. Preencha o formulário → **SALVAR**.
4. Pare no meio? **PAUSAR** (com motivo). Terminou? Escolha a **Conclusão** → **ENCERRAR** → confirme.
5. Consulte o que fez em **Meu histórico**.

---

## Controle de versões

| Versão | Data | Descrição | Autor |
|---|---|---|---|
| 0.1 | 10/11/2026 | Rascunho: Pré-análise (lista, acompanhamento, formulário, histórico) e comparação com a Análise. | Will Oliveira |
| 0.2 | 10/11/2026 | Inclusão do sumário; telas dos formulários da Pré-análise e da Análise, da pausa, do encerramento e do aviso de nota em andamento; "SICODE" no título. | Will Oliveira |
