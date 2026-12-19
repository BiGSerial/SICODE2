# Manual do usuário SICODE — Qualidade: Configuração (Versão Gestão)

> **Para quem é:** a **Gestão da Qualidade**, ou seja, gerentes (perfil com a flag **gerente**), administradores e superadministradores.
> **O que você aprende:** cadastrar os **motivos de rejeição**, montar a **equipe N1/N2** de cada empresa, manter o **Checklist EDP** e definir quais Notas chegam ao **Pool** e qual atividade cada ciclo abre.
> **Quem não vê estas telas:** N1, N2 e usuários de serviço. Eles usam o que a Gestão configura aqui, mas não alteram nada.

---

## 1. Visão geral

A Qualidade revisa as obras em **dois ciclos** (1º ciclo: projeto; 2º ciclo: orçamento). Em cada ciclo, o **N1** despacha a obra ao usuário e analisa o que voltou; o **N2** aprova, devolve ao N1 ou encerra. As quatro telas de **Configuração** definem as regras desse trabalho:

| Tela | O que define | Quem usa o resultado |
|---|---|---|
| **Motivos de rejeição** | Os motivos (e os detalhes de cada um) que aparecem ao devolver uma obra | N1 e N2, ao devolver |
| **Checklist EDP** | As perguntas do checklist e a gravidade de cada uma | N1 (preenche) e N2 (revisa) |
| **Equipe N1 / N2** | Quem é N1 e quem é N2 de cada empresa | Todos: cada pessoa só vê as empresas em que está na equipe |
| **Critérios e atividades** | Quais Notas entram no Pool e qual atividade cada ciclo abre na pilha do usuário | Gestão (Pool) e usuários de serviço |

**Onde fica:** menu **Atividades** (topo) → **Qualidade**. Na lateral esquerda, o grupo **Configuração** reúne as quatro telas.

![Tela de Motivos de rejeição, com o menu lateral da Qualidade e o grupo Configuração aberto](img/qualidade-config-motivos.png)

*Figura 1 — Menu da Qualidade (à esquerda) e a tela de Motivos de rejeição.*

**Ordem sugerida para uma configuração nova:**

1. **Critérios e atividades**: escolha a atividade de cada ciclo e cadastre ao menos um critério de entrada. Sem isso o Pool fica vazio.
2. **Equipe N1 / N2**: cadastre ao menos um N1 e um N2 em cada empresa que tem obra na Qualidade.
3. **Motivos de rejeição** e **Checklist EDP**: revise o que já vem cadastrado e ajuste.

Todas as telas seguem o mesmo jeito de trabalhar: o que é liga/desliga muda **direto na linha**, sem botão Salvar; o que tem mais campos abre uma **janela** com **Fechar** e o botão da ação. Uma mensagem no canto da tela confirma cada alteração.

---

## 2. Motivos de rejeição

Os motivos são o que o N1 e o N2 escolhem ao devolver uma obra. São organizados em **dois níveis**: o **motivo** (ex.: *Croqui*) e as **subcategorias** dele (ex.: *Medida incorreta*, *Simbologia incorreta*).

### 2.1 A tela

A tela tem duas colunas: **Motivos** à esquerda e **Subcategorias** à direita. Clique num motivo para ver e cadastrar as subcategorias dele. O motivo escolhido fica destacado.

![Colunas de Motivos e Subcategorias, com o menu de ações aberto numa subcategoria](img/qualidade-config-motivos-menu.png)

*Figura 2 — Motivos (à esquerda), subcategorias do motivo escolhido (à direita) e o menu ⋮ de uma linha.*

Em cada linha:

| Elemento | O que faz |
|---|---|
| **1º ciclo** / **2º ciclo** | Selos clicáveis. Aceso: o motivo aparece naquele ciclo. Clique para ligar ou desligar. Pelo menos um ciclo fica ligado. |
| Chave azul | **Ativo**. Desligado, o motivo some das listas do N1 e do N2, mas continua no histórico das obras já devolvidas. |
| **⋮** | **Editar**, **Subir**, **Descer** (ordem em que o motivo aparece para o N1 e o N2) e **Excluir**. |
| Contagem abaixo do nome | Quantas subcategorias o motivo tem e, se já foi usado, em quantas rejeições. |

O campo **Filtrar por nome ou código**, no alto, filtra as duas colunas.

### 2.2 Cadastrar

- **Um item:** digite o nome no campo **Nome do novo item…** da coluna e tecle **Enter** (ou clique em **Adicionar**). Ele entra ativo e valendo para os dois ciclos.
- **Vários de uma vez:** clique em **Colar várias**, cole um nome por linha (de uma planilha, por exemplo) e clique em **Adicionar todas**. Nomes que já existem são ignorados.
- **Subcategoria:** primeiro clique no motivo, depois cadastre na coluna **Subcategorias**.

### 2.3 Editar

No menu **⋮**, clique em **Editar**. A janela traz o **Nome**, o **Código** (opcional, não pode repetir), a **Descrição** (opcional) e as chaves **Ativo**, **1º ciclo** e **2º ciclo**, cada uma explicando o que faz.

![Janela Editar subcategoria](img/qualidade-config-motivos-editar.png)

*Figura 3 — Edição de uma subcategoria.*

### 2.4 Excluir ou desativar?

**Excluir** só funciona para o que **nunca foi usado** (nenhuma rejeição e nenhuma subcategoria). Se já foi usado, o sistema avisa e não exclui: nesse caso, **desative** pela chave azul. Assim as obras antigas continuam mostrando o motivo certo.

---

## 3. Equipe N1 / N2

Define quem atua na Qualidade **de cada empresa**:

- **N1 (despacha e analisa):** recebe as obras da empresa, despacha aos usuários e analisa o que voltou.
- **N2 (aprova e encerra):** decide o que o N1 enviou: aprova, devolve ao N1 ou encerra a Qualidade.

Uma pessoa pode ser N1, N2 ou os dois, e pode estar em mais de uma empresa. **Cada pessoa só enxerga as obras das empresas em que está na equipe.**

### 3.1 O resumo

Os quatro cartões do alto mostram a situação da equipe e também servem de atalho:

| Cartão | O que mostra | Ao clicar |
|---|---|---|
| **Pessoas na equipe** | Quantas pessoas têm algum papel ligado | Abre a lista de pessoas |
| **Empresas com N1 e N2** | Empresas com a equipe completa | Abre a visão **Por empresa** |
| **Empresas sem N1** | Ninguém despacha as obras dessas empresas (fica amarelo quando há alguma) | Lista só essas empresas |
| **Empresas sem N2** | Ninguém aprova nem encerra as obras dessas empresas (fica vermelho quando há alguma) | Lista só essas empresas |

### 3.2 A lista de pessoas

![Lista de pessoas da equipe com as chaves de N1 e N2 e o menu de ações aberto](img/qualidade-config-equipe-menu.png)

*Figura 4 — Pessoas da equipe: uma linha por pessoa e empresa, com N1 e N2 na própria linha.*

- Há **uma linha por pessoa e empresa**. As colunas **N1** e **N2** têm uma chave: clique para **ligar** ou **desligar** o papel. Vale na hora.
- Desligar os dois papéis **pausa** a pessoa naquela empresa (ela aparece como **Sem papel** e deixa de ver as obras), sem apagar o cadastro. Para ver quem está pausado, use **Sem papel** ou **Todos** nos filtros.
- No menu **⋮**: **Ver só esta empresa** (filtra a lista) e **Remover da equipe** (apaga os vínculos da pessoa naquela empresa; o sistema pede confirmação).
- Ferramentas: **Buscar** (nome, e-mail ou empresa), **Todas as empresas**, **N1 e N2 / Só N1 / Só N2** e **Na equipe / Sem papel / Todos**. Com algum filtro ativo aparece **Limpar filtros**.
- Quando a pessoa é de outra empresa no cadastro de usuários (ex.: um N2 da EDP numa empresa parceira), a linha mostra embaixo do nome da empresa **"Usuário de …"**.

### 3.3 Por empresa

Em **Por empresa** (ou clicando num dos cartões de empresas), a tela mostra a **cobertura**: cada empresa com obra na Qualidade ou com alguém na equipe, quantas obras tem, quantos N1 e N2 ativos e a **Situação** (**Completa**, **Sem N1**, **Sem N2** ou **Sem N1 e sem N2**).

![Cobertura por empresa](img/qualidade-config-equipe-empresas.png)

*Figura 5 — Cobertura por empresa, com os botões Ver equipe e Adicionar.*

Em cada empresa: **Ver equipe** abre a lista de pessoas já filtrada nela; **Adicionar** abre a janela de cadastro com a empresa já escolhida.

### 3.4 Adicionar à equipe

Clique em **Adicionar à equipe** (no alto da tela) ou em **Adicionar** numa empresa. A janela segue três passos:

1. **Empresa:** escolha a empresa.
2. **Pessoas:** aparecem os usuários daquela empresa. Use o filtro para achar pelo nome ou e-mail e **marque uma ou várias pessoas**. Se a pessoa for de outra empresa, ligue **Mostrar usuários de outras empresas**. Quem já tem os dois papéis na empresa não aparece.
3. **Papel:** marque **N1**, **N2** ou os dois.

Clique em **Adicionar à equipe**. Quem já estava na equipe só ganha o papel marcado; nada é desligado nessa janela.

![Janela Adicionar à equipe com duas pessoas e o papel N1 marcados](img/qualidade-config-equipe-adicionar.png)

*Figura 6 — Adicionar à equipe: empresa, pessoas e papel.*

---

## 4. Checklist EDP

É o checklist que o **N1 preenche** e o **N2 revisa** em cada obra. A tela mostra o modelo em uso (nome e versão, no alto) organizado por **seções**.

> **Importante:** mudanças no checklist valem para os **próximos** checklists. Os que já foram abertos guardam uma cópia das perguntas e das gravidades de quando foram criados.

### 4.1 A tela

![Checklist EDP: resumo, filtros e a primeira seção](img/qualidade-config-checklist.png)

*Figura 7 — Checklist EDP: cartões de resumo, ferramentas e os itens de uma seção.*

- **Cartões:** **Itens ativos**, **Graves para o N1**, **Graves para o N2** e **Inativos** (clique para ver só os inativos).
- **Ferramentas:** **Buscar** (código ou pergunta), **Todas as seções** e **Ativos / Inativos / Todos**.
- **Colunas:** **Código**, **Pergunta** (sempre inteira), **Gravidade N1**, **Gravidade N2**, **Ativo** e **Editar**.

Cada item tem **duas gravidades**, porque o N1 e o N2 podem enxergar o mesmo ponto de forma diferente:

| Coluna | Significado |
|---|---|
| **Gravidade N1** | Como o item aparece para o **N1 ao preencher** o checklist |
| **Gravidade N2** | Como o item aparece para o **N2 ao revisar** o checklist |

**Grave** aparece em vermelho; **Atenção**, em amarelo.

### 4.2 Cadastrar e editar itens

- **Novo item:** botão **Novo item** (no alto) ou **Item nesta seção** (no cabeçalho de cada seção, que já deixa a seção escolhida).
- **Editar:** botão **Editar** na linha.

A janela traz **Seção**, **Código** (ex.: EDP-74; não pode repetir dentro do checklist), **Posição** (ordem em que o item aparece), **Pergunta**, **Gravidade para o N1** e **Gravidade para o N2** (escolha **Grave** ou **Atenção**) e a chave **Ativo**.

![Janela de edição de um item do checklist](img/qualidade-config-checklist-editar.png)

*Figura 8 — Edição de um item do Checklist EDP.*

### 4.3 Ativar e desativar

A chave **Ativo** na linha tira ou devolve o item dos próximos checklists, sem precisar abrir a janela. Itens inativos aparecem esmaecidos quando você filtra por **Inativos** ou **Todos**.

---

## 5. Critérios e atividades

Esta tela responde a duas perguntas: **quais Notas chegam ao Pool** (onde a Gestão despacha as obras ao N1) e **qual atividade cada ciclo abre na pilha do usuário**.

![Critérios e atividades com critérios de entrada e saída e as atividades dos dois ciclos](img/qualidade-config-criterios.png)

*Figura 9 — Critérios e atividades: resumo, o caminho da Nota até o Pool e a atividade de cada ciclo.*

Os cartões do alto mostram **Notas no Pool agora**, quantos **Critérios de entrada** e **de saída** existem e se as **Atividades dos ciclos** estão definidas (**2 de 2**; fica amarelo se faltar alguma). O botão **Abrir o Pool** leva direto ao Pool.

### 5.1 Como uma Nota chega ao Pool

A Nota passa por três etapas, mostradas na tela na mesma ordem:

1. **Regras fixas** (sempre valem, não dá para mudar): a Nota é do tipo 1, não foi cancelada integralmente, ainda não teve processo de Qualidade e não tem atividade aberta nas atividades da Qualidade.
2. **Entra se atender a qualquer um destes:** os critérios de **entrada**. Basta atender a **um** deles. **Sem nenhum critério de entrada o Pool fica vazio**, de propósito, para não despachar todas as Notas por engano.
3. **Sai se cair em qualquer um destes:** os critérios de **saída**. Se a Nota cair em **qualquer um**, ela sai do Pool.

Cada critério aparece escrito como uma frase. Exemplo:

> **Entra no Pool se** Status da Nota está em (lista) **21, 27** e Tipo da Nota é exatamente **1**.

### 5.2 Criar um critério

Clique em **Critério de entrada** ou **Critério de saída**. Na janela:

1. **Tipo:** **Entrada** (a Nota entra no Pool) ou **Saída** (a Nota sai do Pool). Já vem marcado conforme o botão que você clicou.
2. **Campo da Nota**, **Condição** e **Valor**. Nas condições de lista (**Está em** / **Não está em**), separe os valores por vírgula; cada valor aparece como um selo embaixo do campo, para conferir.
3. **2ª condição (opcional):** clique em **Adicionar 2ª condição**.
   - Num critério de **entrada**, ela significa **"e também"**: a Nota precisa atender às duas.
   - Num critério de **saída**, ela significa **"ou se"**: a Nota sai se atender a qualquer uma das duas.
   - Para desistir dela, clique em **Tirar 2ª condição**.
4. **Prévia:** antes de salvar, o quadro no pé da janela mostra **quantas Notas o Pool tem hoje e quantas passa a ter** com o critério (em verde, quantas entram; em vermelho, quantas saem). Use a prévia para conferir se o critério faz o que você espera.
5. Clique em **Adicionar critério**.

![Janela Novo critério com a prévia do Pool](img/qualidade-config-criterios-novo.png)

*Figura 10 — Novo critério: com Status da Nota em 10 ou 11, o Pool passaria de 1.055 para 2.778 Notas.*

### 5.3 Editar e remover

Em cada critério: **Editar** abre a mesma janela (com a prévia); a **lixeira** remove o critério depois de confirmar. O Pool é recalculado na hora.

### 5.4 Atividade de cada ciclo

No painel **Atividade de cada ciclo**, escolha a atividade do **1º ciclo** e a do **2º ciclo** (precisam ser diferentes) e clique em **Salvar atividades**. O botão só fica ativo quando há alteração; enquanto não salvar, aparece **Alterações não salvas**.

- **1º ciclo:** a atividade é aberta na pilha do usuário quando o N1 despacha a obra.
- Quando o N2 aprova o 1º ciclo, essa atividade é encerrada e a do **2º ciclo** é aberta para o mesmo usuário e a mesma empresa.
- Ao aprovar o 2º ciclo, a atividade e a Qualidade são encerradas.

---

## 6. Dúvidas frequentes

**O Pool está vazio. O que conferir?**
Se existe ao menos um **critério de entrada** e se as **atividades dos dois ciclos** estão definidas (cartão **2 de 2**). Depois, use a prévia de um critério para ver se ele de fato pega Notas.

**Uma empresa tem obra, mas ninguém do N1 vê.**
Em **Equipe N1 / N2 → Por empresa**, veja se a empresa está **Sem N1**. Se estiver, clique em **Adicionar** nela.

**Uma pessoa saiu da equipe por um tempo. Removo?**
Não é preciso: desligue as chaves de **N1** e **N2**. Ela fica como **Sem papel** e volta quando você religar.

**Mudei uma pergunta do checklist e a obra aberta não mudou.**
É o esperado: checklists já abertos guardam a versão de quando foram criados. A mudança vale para os próximos.

**Não consigo excluir um motivo.**
Ele já foi usado em alguma rejeição ou tem subcategorias. **Desative** pela chave azul.

**Sou N1 ou N2 e não vejo estas telas.**
A Configuração é só da Gestão (gerente, administrador ou superadministrador). Quem também é N1 ou N2 escolhe **Atuar como → Gestão** no painel **Seu perfil**, no pé do menu lateral; as telas de Configuração aparecem só na visão Gestão.

---

## Resumo em 30 segundos

1. **Critérios e atividades:** escolha as atividades dos dois ciclos e crie os critérios de entrada (confira a prévia antes de salvar).
2. **Equipe N1 / N2:** garanta N1 e N2 em cada empresa (**Por empresa** mostra quem está sem). Ligue e desligue papéis direto na linha.
3. **Motivos de rejeição:** cadastre com Enter, ligue os ciclos nos selos, desative em vez de excluir o que já foi usado.
4. **Checklist EDP:** edite pergunta e gravidade (N1 ao preencher, N2 ao revisar). Vale para os próximos checklists.

---

## Controle de versões

| Versão | Data | Descrição | Autor |
|---|---|---|---|
| 0.1 | 09/12/2026 | Primeira versão: Motivos de rejeição, Equipe N1 / N2, Checklist EDP e Critérios e atividades. | Will Oliveira |
