# Gestão de Usuários (Administração → Cadastros → Usuários)

Rota `admin/user/list` (view `admin/users/list.blade.php`). Lista de controle no padrão de [PADRAO_LISTAS_OPERACIONAIS.md](../PADRAO_LISTAS_OPERACIONAIS.md) §10.

## Peças

| Peça | Onde |
|---|---|
| Lista (estado de tela, filtros, confirmações) | `App\Http\Livewire\Admin\User\Table` |
| Consulta única (tela, cartões, Excel) | `App\Services\Users\UserListQuery` |
| Busca por contexto | `App\Services\Users\UserIdentityMatcher` + `App\Support\Users\PersonName` |
| Cadastro/edição (assistente) | `App\Http\Livewire\Admin\User\Actions\Usuario` |
| Alterar em massa | `App\Http\Livewire\Admin\User\Actions\UsuarioMass` |
| Carimbo "Copiar acesso" | `App\Support\Users\AccessMessage` + `[data-ops-copy]` em `resources/js/ops/copy.js` |
| Histórico de identidade | tabela `user_identity_history`, model `UserIdentityHistory` |
| Excel | `App\Jobs\Reports\ExportUserListJob` (mesmos parâmetros da tela) |
| Estilo | `resources/sass/ops/_users.scss` (só `var(--ops-*)`) |
| Erros | `D{UF}-550..569` (`UserAdminException`, ver [ERROS.md](../ERROS.md)) |
| Testes | `tests/Feature/AdminUsersManagementTest.php` |

## Por que existe a busca por contexto

Quando alguém sai da empresa ou muda de empreiteira e volta, era comum criar um cadastro novo e deixar o antigo para trás. A pessoa ficava com dois ids, e o histórico (produções, hierarquia, auditoria) ficava partido. Em 2026-12 o banco do ES tinha 5 casos assim, quase todos de troca de empresa (NIP → SATEL, Verzani → SATEL, EDP externo → SATEL). A busca antiga (`LIKE` em um campo, só nos ativos) não achava "Patrick Amorim" em "Patrick Bandeira Amorim", nem "Antonio" sem acento em "Antônio".

## Busca por contexto (`UserIdentityMatcher`)

Lê todos os usuários, **inclusive os removidos**, e o histórico de identidade (uma consulta cada) e pontua em PHP. A base tem centenas de pessoas, e a comparação não cabe num `LIKE`.

- **Nome:** sem acento, minúsculo, sem conectivos (da, de, dos…) e sem agnomes (Junior, Filho, Neto…). Compara pedaço a pedaço: igual, mesma pronúncia (Thiago = Tiago, Luiz = Luis, Henrique = Henrike), erro de digitação (1 letra até 6 letras, 2 letras a partir de 7, duas letras vizinhas trocadas) e inicial ("M." = Marcos).
- **Pontos de cada sinal:**

| Sinal | Pontos |
|---|---|
| Mesma matrícula / mesmo e-mail | 100 |
| Já usou este e-mail / matrícula (histórico) | 95 |
| Mesmo nome completo | 95 |
| Mesmo nome, com grafia parecida | 90 |
| Primeiro e último nome iguais, e o nome menor cabe inteiro no maior | 85 |
| Primeiro e último nome iguais | 75 |
| Mesmo início de e-mail em outro domínio | 65 |
| Mesmo primeiro nome e outro sobrenome em comum | 60 |
| Sobrenomes em comum | 50 |
| O e-mail lembra o nome (arabelo ~ Antônio Rabelo) | 40 |

- **Nota final:** vale o maior sinal; cada sinal independente a mais (≥ 40) soma 10, até 100.
- **Faixas:** ≥ 70 "Provavelmente a mesma pessoa" (vermelho), ≥ 45 "Parecido" (âmbar). Na busca da lista entra até 30 ("Talvez").
- **Na lista:** a caixa de busca usa o mesmo motor. Um pedaço só já conta ("rabelo"), e o resultado vem ordenado do mais parecido. A linha mostra o motivo quando não é óbvio ("Nome antigo", "Mesmo nome e sobrenome").

## Assistente "Novo usuário"

Passos: **Quem é** → **Conferir parecidos** → **Empresa e contrato** → **Perfis** → **Atividades e regiões** → **Revisão** → **Pronto**.

1. Em "Quem é", os parecidos aparecem ao lado enquanto se digita (debounce de 500 ms).
2. Se houver algum parecido, o "Continuar" leva a "Conferir". Cada cartão mostra empresa, situação, último acesso, atividades e os motivos da semelhança. As ações:
   - **"É esta pessoa: reativar"** (cadastro removido): o assistente continua com o **mesmo cadastro**, que ganha o e-mail digitado (se não for de outro), a matrícula (se não tinha) e a empresa/contrato escolhidos. Salvar restaura o cadastro e põe a senha temporária. O e-mail e a empresa antigos vão para o histórico.
   - **"É esta pessoa: editar o cadastro"** (ainda tem acesso): vira edição normal.
   - **"Criar cadastro novo"**: se houver um "provavelmente a mesma pessoa", exige uma justificativa (mínimo de 15 caracteres), gravada no log (`Usuário criado apesar de cadastro parecido`).
3. **Trava no servidor:** o `Save` de um cadastro novo refaz a conferência. Com parecido provável e sem justificativa, recusa com `D{UF}-550`, mesmo que alguém chame o `Save` direto.
4. **Perfil contrato** (admin de empreiteira, que não é superadm): só vê, reativa e edita usuários das empresas visíveis dele. Parecidos de outras empresas aparecem só como contagem ("em empresa que você não administra: peça à administração EDP para transferir").
5. Ao terminar, a tela "Pronto" mostra o carimbo de acesso com o botão **Copiar acesso**.

A edição (botão "Editar" da linha) usa as mesmas seções em abas: Dados, Empresa e contrato, Perfis, Atividades e regiões. Um erro de validação leva à aba do campo.

## Histórico de identidade

`user_identity_history` (`user_id`, `field` = email | registration | company | name, `old_value`, `new_value`, `changed_by`, `created_at`). É gravado no `updating` do `User` sempre que um desses campos muda, por qualquer tela. Sem ele, depois de reativar alguém com e-mail novo, ninguém mais acharia a pessoa pelo e-mail antigo. A busca lê `email`, `registration` e `name`.

## "Copiar acesso"

No menu "⋮" da linha, no rodapé do editor e na tela "Pronto". O texto é copiado no próprio clique (`data-ops-copy`), sem ida ao servidor: em http (servidor interno) o navegador só libera a cópia dentro do gesto do usuário.

```
==== ACESSO AO SICODE ====
Usuário: Fulano de Tal
Empresa: Company Name
E-mail: xpto@empresa.com.br
Senha: Kp7m-Qx4t
Servidor: http://edpbr1204/es/
==========================
Troque a senha no primeiro acesso.
```

- **Servidor:** vem do `APP_URL` do ambiente (cada região tem o seu).
- **Senha temporária (`App\Support\Users\TemporaryPassword`):** gerada na hora, uma para cada pessoa (8 caracteres e um hífen, sem 0/O/1/l/I), sempre que o cadastro é criado (assistente, parceira, planilhas), reativado ou tem a senha redefinida (uma a uma ou em massa). No assistente ela só é gerada ao **salvar**; antes disso nada vai ao navegador.
- **Onde fica:** o hash em `users.password` e uma cópia **criptografada com a APP_KEY** em `users.temporary_password` (oculta do `toArray`), só para o "Copiar acesso" repetir o texto. Trocar a senha (primeiro acesso, perfil) ou desligar `first_pass` apaga a cópia (`User::booted`).
- **Senha no texto:** a temporária enquanto vale. Com `first_pass` ligado e sem cópia (cadastro de antes de 2026-12-17, ainda com a senha antiga), diz para pedir a redefinição: redefina e copie de novo. Fora disso, "a mesma que você já usa".
- **Redefinição em massa:** ao confirmar, abre a janela **Senhas geradas** (`<x-users.issued-passwords>`, itens de `AccessMessage::issued()`): uma linha por pessoa com nome, e-mail e senha, botão **Copiar** (o carimbo dela) e **Copiar todos** (os carimbos um embaixo do outro). Fechou a janela, cada acesso continua no menu "⋮" até a pessoa trocar a senha.
- **Senhas de quem não trocou (botão no topo da lista):** no recorte da lista (busca, filtros e situação), pega quem está ativo e ainda não trocou a senha temporária (`first_pass`), gera senha nova para cada um (a anterior não pode ser recuperada e deixa de valer) e abre **Senhas geradas** com **Copiar todos** e **Baixar Excel**. Quem já trocou não entra; para incluir, redefina a senha da pessoa antes. O Excel (`IssuedPasswordsExport`) sai na hora e não vai para o Controle Exportação, porque tem senha: não fica guardado no servidor nem na notificação. A planilha é montada do banco, nunca do que veio do navegador.
- **Planilhas de cadastro:** a importação da parceira volta para a lista com **Senhas geradas** dos criados (só os ids passam pela sessão); a ficha de cadastro da empresa (Administração → Empresas) mostra a lista dos criados logo abaixo, com **Copiar todos**.
- **Parceira:** a administradora da empresa tem o mesmo "Copiar acesso" no menu "⋮" da lista e no aviso após criar ou redefinir.
- **Entra ID (planejado, `docs/identidade/PLANO_IDENTIDADE_CENTRAL.md`):** quem entra pela conta Microsoft não recebe senha do SICODE; a senha é administrada pela EDP.

## Lista

- **Cartões:** Com acesso, Online agora, Nunca acessaram e Removidos. Contam no mesmo recorte da busca e dos filtros, sem a situação e sem a conexão.
- **Segmentado:** Com acesso, Removidos ou Todos.
- **Filtros (`WithListFilters`):** Empresa, Perfil, Atividade e Conexão, todos na URL (`?buscar=`, `?situacao=`, `?f[...]`).
- **Busca em massa:** lista exata de e-mails, matrículas ou ids.
- **Menu "⋮":** Copiar acesso, Redefinir senha, Ver o sistema como ele (só superadm, nunca o administrador principal) e Remover acesso.
- **Barra de seleção:** Alterar em massa, Redefinir senhas, Reativar e Remover. Toda ação de acesso passa por confirmação que explica o efeito.
- **Proteções:** ninguém remove o próprio acesso nem o do administrador principal (`D{UF}-552`). Remover é *soft delete*: o histórico fica e o cadastro é reativável.
