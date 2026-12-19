## 11. Administração de usuários (administrador da parceira)

### 11.1 Para que serve

O **administrador da parceira** cuida dos acessos da **própria empresa**: cria usuários, define o que cada um pode fazer, redefine senhas, transfere entre empresas/filiais e **retira o acesso** de quem saiu. Nada é apagado: o histórico fica.

**Onde fica:** menu lateral → **Administração** (só aparece para usuários administradores).

| Item do menu | Para que serve |
|---|---|
| **Usuários** | Lista, cadastro, edição e importação de usuários da empresa |
| **Auditoria** | Registro de quem fez o quê na administração |

> O administrador só enxerga e altera **usuários da sua empresa e filiais**. Ele não pode **desativar o próprio acesso** nem **remover o próprio perfil de administrador**.

### 11.2 A lista de usuários

![Lista de usuários da parceira, com contadores, abas, filtros e tabela](img/parceiro-adm-01-lista.png)

*Figura 1 — Usuários da empresa.*

| Nº | Elemento | O que faz |
|---|---|---|
| **1** | **Novo usuário** | Abre o cadastro de um usuário (11.3). |
| **2** | **Importar planilha** / **Modelo de planilha** | Cadastra vários de uma vez (11.6). |
| **3** | Contadores | **Usuários ativos** · **Online agora** · **Nunca acessaram** · **Administradores** · **Desativados**. Clique em um contador para filtrar a lista. |
| **4** | Abas **Com acesso** e **Sem acesso** | *Com acesso* lista os ativos; *Sem acesso* lista os desativados (para reativar). |
| **5** | **Buscar por nome ou e-mail** | Procura na lista. |
| **6** | Filtros **Empresa · Perfil · Conexão** | Empresa/filial; Perfil (administradores); Conexão (online agora ou nunca acessaram). |
| **7** | Colunas | **Usuário** (nome e e-mail) · **Empresa** · **Perfil** · **Conexão** · **Último acesso** · **Ações**. |

### 11.3 Cadastrar um usuário

1. Clique em **Novo usuário**.

![Formulário de cadastro de usuário](img/parceiro-adm-02-novo.png)

*Figura 2 — Cadastro de usuário.*

2. Preencha:

| Campo | O que informar |
|---|---|
| **Nome** | Nome completo. |
| **E-mail** | O e-mail de acesso. Não pode repetir o de outro usuário. |
| **Empresa/filial do usuário** | A empresa principal do usuário. As filiais que ele enxerga são escolhidas no quadro **Filiais visíveis**. |
| **Filiais visíveis** | Marque as filiais cujas obras o usuário poderá ver. Sem filial cadastrada, aparece "*Nenhuma filial cadastrada para esta empresa*". |

3. Clique em **Salvar**. O SICODE cria o usuário com uma **senha temporária** (informada na mensagem de confirmação) e abre a tela de edição.
4. **Avise a pessoa.** No **primeiro acesso** o SICODE pede para ela criar uma senha nova.

### 11.4 Editar usuário e permissões

Na lista, abra **Editar**. A tela mostra o nome, o e-mail e se o usuário é administrador.

![Edição de usuário, com permissões individuais por grupo](img/parceiro-adm-03-editar.png)

*Figura 3 — Edição e permissões individuais.*

A seção **Permissões individuais** tem um interruptor por **grupo** e uma lista de ações dentro do grupo. Os interruptores só aparecem para quem pode gerenciar permissões. As permissões possíveis são:

| Grupo | O que o usuário pode fazer quando liberado |
|---|---|
| **Portal** | Ver o painel **Principal**; **Buscar notas** |
| **Viabilidade** | Listar pendentes; ver histórico; tratativas; tácitas; **responder**; **devolver**; exportar; visualizar arquivos |
| **Informes de conclusão** | Informar conclusão; ver rejeitados; **reinformar**; entregar ADS; solicitações de ADS; obras concluídas; equipamentos; responder; exportar |
| **Informes parciais** | Informar parcialmente; listar; visualizar; exportar |
| **Reclamações** | Aguardando resolução; visualizar; histórico; responder |
| **Notas D5** | Aguardando resolução; rejeitadas; histórico; visualizar; finalizar; exportar |
| **Encerramento** | Listar pendências; **responder**; histórico; visualizar arquivos; **liberar depósito bloqueado** |
| **Administração** | Acessar a administração; ver, criar, editar e desativar usuários; vincular filiais; importar; exportar o modelo; gerenciar exceções; ver a auditoria |

> A empresa só pode liberar ao usuário o que a **EDP liberou para ela**. Uma permissão individual pode **retirar** ou **restaurar** uma permissão dentro desse limite, mas nunca acrescentar o que a empresa não tem.

Em **Editar** também estão:

- **Redefinir senha:** a senha volta para a temporária e, no próximo acesso, a pessoa cria uma nova.
- **Desativar usuário:** o usuário perde o acesso imediatamente (veja 11.5).

### 11.5 Ações em um ou vários usuários

No menu **⋮** da linha (um usuário) ou marcando **Selecionar** em vários (barra de ações em massa), você pode:

![Barra de ações em massa com usuários selecionados](img/parceiro-adm-04-massa.png)

*Figura 4 — Ações em massa.*

| Ação | O que acontece |
|---|---|
| **Redefinir senha(s)** | A senha volta para a temporária; no próximo acesso a pessoa cria uma nova. **Avise-a depois de confirmar.** |
| **Tornar administrador** | A pessoa passa a gerenciar usuários e permissões da empresa. Conceda só a quem precisa. |
| **Remover administrador** | A pessoa continua acessando o sistema, mas deixa de gerenciar usuários. |
| **Transferir de empresa** | O usuário passa a pertencer à **empresa de destino** escolhida e enxerga os dados dela. |
| **Desativar acesso** | A pessoa **perde o acesso na hora**. Nada é apagado: o histórico é mantido e dá para reativar. |
| **Reativar acesso** (aba *Sem acesso*) | A pessoa volta a entrar com a **senha que já tinha**. Se não lembrar, use **Redefinir senha**. |

Toda ação pede **confirmação** e é registrada na **Auditoria**.

![Usuários sem acesso (desativados)](img/parceiro-adm-06-sem-acesso.png)

*Figura 5 — Aba Sem acesso.*

### 11.6 Importar usuários por planilha

Para cadastrar muita gente de uma vez:

1. Clique em **Modelo de planilha** e baixe o arquivo.
2. Preencha **uma linha por pessoa**, com **Nome**, **E-mail** e **Filial**.
3. Clique em **Importar planilha**, escolha o arquivo em **Planilha preenchida** e clique em **Pré-visualizar**.

![Janela de importação de usuários](img/parceiro-adm-05-importar.png)

*Figura 6 — Importar planilha.*

4. A **Prévia da importação** mostra quantas linhas são **válidas** e quantas têm **erros**, linha por linha (**Linha · Nome · E-mail · Filial · Status**). Linhas com erro trazem a explicação do problema.
5. Se **não houver erros**, o botão **Confirmar importação** libera. Se houver, clique em **Voltar**, corrija a planilha e envie de novo.

### 11.7 Auditoria

![Auditoria administrativa](img/parceiro-adm-07-auditoria.png)

*Figura 7 — Auditoria administrativa.*

Mostra, do mais novo para o mais antigo, cada alteração feita na administração: **Data · Ator** (quem fez) **· Alvo** (quem foi afetado) **· Evento · Dados**. Entre os eventos estão a criação de usuário, a importação em massa, a alteração de permissões e de filiais, a redefinição de senha, a concessão/retirada de administrador, a transferência e a desativação/reativação de acesso. Sem alterações, aparece "*Nenhum evento registrado*".

### 11.8 Dúvidas da administração

**Um usuário não consegue entrar.** Veja se ele está em **Sem acesso** (desativado) e **reative**; ou **redefina a senha**.

**Cadastrei, mas o usuário não vê nada.** Confira as **filiais visíveis** e as **permissões individuais**.

**Não consigo desativar um usuário.** Você não pode desativar o próprio acesso. Peça a outro administrador.

**A planilha deu erros.** Confira se cada linha tem nome, e-mail válido e uma filial da sua empresa; depois pré-visualize de novo.

---
