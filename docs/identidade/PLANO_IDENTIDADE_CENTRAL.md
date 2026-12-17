# Plano: identidade central, troca entre SP e ES e empreiteiras

Situação: **planejamento**, nada implementado. Escrito em 2026-12-17 a partir do código da branch do upgrade
(Laravel 13 + Livewire 4) e de uma comparação só de contagens nas bases locais.

## 1. Objetivo

1. Uma pessoa tem **um** login para todas as unidades (SP, ES e as que vierem), com a mesma senha ou pelo Entra ID.
2. Quem tem acesso às duas unidades troca de SP para ES (e volta) por um botão no topo, sem digitar a senha de novo.
3. O admin escolhe quais formas de entrar estão ligadas (senha, Entra ID) e pode desligar qualquer uma conforme a necessidade.
4. Nada disso muda o que cada unidade faz: perfil, empresa, gestor, atividades, regras e arquivos continuam em cada unidade.

## 2. Como é hoje

| Ponto | Situação | Consequência para o plano |
|---|---|---|
| Unidades | Um deployment e um banco por região (`SICODE_RULESET`), mesmo servidor (`/es` e `/sp`), `APP_KEY` diferente | Não dá para compartilhar a sessão do Laravel: a sessão única é da central (seção 3.4) |
| Sessão | Cookie com a região no nome e caminho próprio (`sicode_sp_session`, `/sp`) | Já impede uma unidade de derrubar a outra; continua igual |
| Login | 4 entradas que chamam `Auth::attempt` por e-mail: `Livewire\Auth\Login` (tela), `CustomAuthController`, `Auth\LoginController` (trait) e `Api\AuthController` (Sanctum) | Todas passam a chamar um serviço só (Fase 1) |
| Gravação de senha | Pelo menos 12 pontos gravam `password` direto (perfil, troca obrigatória, admin, parceira, planilha de cadastro, comandos de setup) | Todos passam por um serviço só antes de existir o central (Fase 1) |
| Senha temporária | Era `123456` fixo no código. **Corrigido em 2026-12-17:** senha gerada para cada pessoa (`TemporaryPassword`), criptografada até a troca | — |
| Usuário | `users.id` é UUID; 67 migrations e 60 nomes de coluna apontam para usuário ou empresa | A tabela `users` de cada unidade **fica**; o central só se liga a ela |
| Empresa | `companies` (UUID, matriz/filial por `parent_id`), sem CNPJ; contratos, centros de trabalho, pilhas e regras de serviço ligados a ela | Empresa precisa de chave comum (CNPJ) antes de qualquer ligação entre unidades |
| Unidades conhecidas | `StorageContextResolver` só aceita `es`/`sp` e cai em `es` sem avisar | Corrigir antes de uma terceira unidade |

**Números (só do SP: as bases locais `sicode` e `sicode_upgrade` são a mesma, uma replicada da outra, e não há cópia do ES aqui):** 280 usuários ativos, 24 só de
parceira, 26 empresas. A sobreposição ES × SP, que decide o tamanho do ganho, é o primeiro passo da Fase 0.

## 3. Desenho

### 3.1 O que fica no central e o que fica na unidade

| Central (`sicode_identity`) | Cada unidade (como hoje) |
|---|---|
| Quem a pessoa é: nome, e-mail, matrícula, CPF opcional | Perfil e permissões (`superadm`, `admin`, `engineer`, `onlyparner`…) |
| Como ela entra: hash da senha, vínculo com o Entra ID (`oid` + `tid`), métodos permitidos | Empresa (`company_id`), gestor, hierarquia (`user_closure`) |
| Situação geral: ativa ou bloqueada em todas as unidades | Atividades, serviços, delegações, pendências, histórico |
| Em quais unidades entra e com qual `users.id` local | Situação na unidade (ativo/inativo naquela unidade) |
| Registro de acessos e de mudanças de identidade | Inatividade de parceira (`partner-users:disable-inactive`), por unidade |
| Cadastro mestre da empreiteira (seção 5) | Contratos, centros de trabalho, regras de serviço da empreiteira |

Por que não um banco único para tudo: cada unidade tem regra, banco, armazenamento e deploy próprios, e 60 colunas apontam
para usuário/empresa local. Juntar tudo seria reescrever o sistema; o central só precisa saber **quem é** e **por onde entra**.

### 3.2 Banco central

Banco `sicode_identity` no mesmo MariaDB, acessado por uma conexão própria (`identity`) com usuário de banco que só enxerga
esse banco. Tabelas principais:

| Tabela | Conteúdo |
|---|---|
| `identities` | `id` (UUID v4), nome, e-mail (único), matrícula, situação, `password_hash` (nulo = sem senha), `must_change_password`, `password_changed_at` |
| `identity_units` | `identity_id`, `unit` (`sp`, `es`…), `local_user_id`, ativo na unidade, último acesso |
| `identity_external` | `identity_id`, `provider` (`entra`), `tenant_id`, `subject` (`oid`), e-mail informado, ligado em |
| `auth_methods` | método (`password`, `entra`), ligado, configuração não secreta (tenant, domínios aceitos), alterado por/em |
| `identity_auth_methods` | exceção por pessoa: método obrigatório ou proibido |
| `units` | código, nome, endereço (`https://…/sp`), ativa; substitui as listas fixas `es`/`sp` do código |
| `identity_sessions` | sessão central: id aleatório (vai no cookie `sicode_id`), identidade, criada, última atividade, validade, revogada em |
| `access_requests` | fila de espera do Entra ID: `oid`, `tid`, nome, e-mail, cargo, departamento, unidade pedida, situação (aguardando, aprovado, recusado), decidido por/em, motivo |
| `identity_events` | acesso, falha, troca de senha, bloqueio, ligação com Entra ID, troca de unidade, mudança de método |
| `company_masters` | cadastro mestre de empreiteira (seção 5) |

### 3.3 Métodos de entrada plugáveis

Cada forma de entrar é uma classe que cumpre o mesmo contrato (`IdentityProvider`): **senha** e **Entra ID** nascem juntas;
outra (Google, gov.br, outro IdP OIDC) entra depois sem mexer no resto.

| Método | Como funciona | Para quem |
|---|---|---|
| `password` | E-mail + senha conferidos no central; política de senha, bloqueio progressivo por tentativas | Empreiteiras e quem não tem conta EDP |
| `entra` | OpenID Connect com PKCE no App Registration da EDP; o SICODE recebe `oid`/`tid` e e-mail, liga à identidade (por e-mail na 1ª vez, com confirmação, depois só pelo `oid`) | Funcionários EDP (e convidados B2B, se a TI liberar) |

O Azure Blob já usa um App Registration com certificado; o login pode usar o mesmo tenant com um registro próprio
(redirecionamento de `/sp/auth/entra/callback` e `/es/…`). A decisão é da TI da EDP.

**Admin liga e desliga** (Administração → Segurança → Formas de acesso), em três níveis:
1. **Geral:** cada método ligado ou desligado para todos.
2. **Por regra:** "e-mail `@edp.com` só entra pelo Entra ID"; "empresa X só por senha".
3. **Por pessoa:** exceção (ex.: um consultor EDP sem licença usa senha).

Travas para ninguém ficar trancado para fora:
- não dá para desligar o último método ligado;
- desligar um método mostra antes **quantas pessoas ficariam sem entrar** e exige confirmação (SweetAlert2) e motivo, gravados em `identity_events`;
- quem perde o único método que tinha recebe um link para definir senha, se `password` estiver ligado; senão, aparece numa lista de pendências do admin;
- **acesso de emergência:** comando `php artisan identity:break-glass <e-mail>` no servidor, que libera senha temporária para um superadm por 1 hora, com log e aviso aos demais superadministradores. Não existe pela tela.

**Senha conforme o método:**
- **Login do sistema (`password`):** cada cadastro novo, reativado ou com senha redefinida recebe uma senha temporária **gerada na hora, só dela** (`App\Support\Users\TemporaryPassword`), guardada criptografada só até a troca obrigatória no primeiro acesso, para o "Copiar acesso" repetir o texto. **Já feito em 2026-12-17** (antes do central), no lugar do `123456` fixo.
- **Entra ID (`entra`):** a senha é da conta Microsoft, cuidada pela administração da EDP. O SICODE não gera, não guarda e não redefine senha dessas pessoas; o "Copiar acesso" diz "Entre com a conta EDP".

**Fila de espera do Entra ID:** quem entra pelo Entra ID e ainda não tem cadastro ligado **não é criado sozinho**:
1. O login no Entra ID dá certo, mas o SICODE não acha identidade com aquele `oid` (nem e-mail confirmável). Grava um pedido em `access_requests` com o que veio do Entra ID (nome, e-mail, `oid`/`tid` e, se a TI liberar, cargo e departamento pelo Graph) e a unidade em que a pessoa tentou entrar.
2. A pessoa vê a tela "Seu acesso está em análise", sem sessão aberta no sistema. Uma segunda tentativa não duplica o pedido: atualiza a data.
3. O admin da unidade vê os pedidos em Administração → Usuários → **Pedidos de acesso** (com contador no menu e entrada no aviso diário de pendências). Para cada um:
   - **Criar a partir do Entra ID:** abre o assistente de Novo usuário já preenchido (nome e e-mail travados, vindos do Entra ID), passando pela busca de parecidos (`UserIdentityMatcher`); o admin escolhe empresa, perfis e atividades. Sem senha: o cadastro nasce ligado ao `oid`.
   - **É esta pessoa:** liga o pedido a um cadastro que já existe (ex.: e-mail mudou), sem duplicar.
   - **Recusar**, com motivo; a pessoa vê "acesso não autorizado" e pode pedir de novo depois de 30 dias.
4. Aprovado, o próximo login pelo Entra ID entra direto. Tudo fica em `identity_events`.

Regras: só e-mails de domínios aceitos (config do método `entra`) entram na fila, o resto é recusado na hora; pedido parado vence em 60 dias; o admin de uma unidade só vê os pedidos da sua unidade.

Tela de login: mostra só os métodos ligados ("Entrar com a conta EDP" e/ou e-mail e senha). Com o central desligado
(`SICODE_IDENTITY=local`), volta a ser exatamente a de hoje.

### 3.4 Sessão única: entrou numa unidade, está nas outras em que estiver habilitada

Decidido em 2026-12-17: a central é a dona do login; cada unidade só pergunta a ela quem está logado. A pessoa abre a
página da sua unidade, vê a tela de login de sempre, e a conferência acontece na central, sem ela perceber.

**Regra:** a sessão central diz só **quem** a pessoa é. Ela só entra, sem senha, nas unidades em que está **habilitada e ativa**
(`identity_units.active` e o cadastro local da unidade ativo). Habilitada só no SP, a sessão não abre nada no ES.

1. **Entrar:** na tela da unidade (senha) ou pelo Entra ID (quando existir). A central cria a sessão em `identity_sessions`
   (id aleatório, identidade, criada/última atividade, validade, revogada em) e grava no navegador o cookie `sicode_id`
   (só o id; HttpOnly; SameSite=Lax; caminho `/`).
2. **Abrir outra unidade:** sem sessão local, a unidade (middleware) lê `sicode_id`, pergunta à central se a sessão vale e
   se a identidade tem acesso àquela unidade, e abre a sessão local do `users.id` daquela unidade. Sem pedir senha.
3. **Sem sessão central:** tela de login da unidade.
4. **Com sessão central, mas sem acesso àquela unidade** (não habilitada, desativada ou removida ali): não abre sessão nem pede
   senha; mostra "Você não tem acesso a esta unidade." com código de erro e link de volta para a unidade em que ela tem
   acesso. Não vira pedido de acesso (decidido em 2026-12-17).
5. **Sair:** revoga a sessão central; as unidades pedem login no próximo clique. Bloquear a pessoa revoga as sessões dela.
6. **Seletor "Unidade" no topo:** aparece só para quem está habilitado em mais de uma unidade, e lista só essas.
7. **Habilitar e desabilitar por unidade:** quem habilita é o admin da unidade de destino (ou o administrador do central).
   Desativar a pessoa numa unidade (pela tela, pela inatividade de parceira etc.) desliga só aquela unidade: a sessão
   central e as outras unidades continuam. Bloquear na central desliga todas.

Como o cookie chega às unidades:
- **Infra atual (mesmo servidor, `edpbr1204/sp` e `/es`):** cookie no caminho `/`, verificação por consulta direta ao banco central.
- **Infra Azure (endereços que podem ser diferentes):** a unidade manda o navegador por um instante à central, que reconhece o próprio
  cookie e devolve um código de uso único (o mesmo padrão do login Microsoft, com `prompt=none`). Invisível para a pessoa.

Na infra atual o servidor é `http`: o cookie que abre todas as unidades trafega sem criptografia na rede interna (o login de
hoje tem o mesmo risco, só que por unidade). Por isso a sessão única entra **desligável** (`SICODE_IDENTITY_SSO`): com ela
desligada, cada unidade ainda confere a senha na central, mas pede o login uma vez por unidade. Ligar de vez na infra Azure, com `https`.

A troca não carrega perfil nem permissão: no ES vale o que ela tem no ES. Busca Ctrl+K, avisos e notificações continuam
por unidade; um "o que tenho pendente nas outras unidades" fica como evolução.

### 3.6 Como a central é administrada

Decidido em 2026-12-17: **a administração continua no modelo de hoje**, na tela de Usuários de cada unidade (e no portal
da parceira). Não há tela à parte para as pessoas. O que muda é onde os dados moram:

| Dado | Onde é gravado | Efeito |
|---|---|---|
| **Identificação:** nome, e-mail, matrícula | **Banco central** | Editar em qualquer unidade muda em todas |
| Senha e formas de entrar | Banco central | Redefinir numa unidade vale em todas |
| Unidades em que a pessoa está habilitada | Banco central (`identity_units`) | Cada admin habilita ou desabilita só a sua |
| Perfil, empresa, gestor, atividades, situação na unidade | Banco da unidade (como hoje) | Editar no SP não mexe no ES |

**Na tela de Usuários:**
- O editor continua o mesmo. Nome, e-mail e matrícula são lidos e gravados na central, com o histórico de hoje (`user_identity_history`, que passa a ser da identidade). Um aviso discreto no campo: "vale para todas as unidades".
- O assistente "Novo usuário" procura primeiro na central. Pessoa que já existe em outra unidade: **"Habilitar nesta unidade"**, que cria só o cadastro local; ela entra com a senha que já tem.
- "Remover acesso" desabilita só nesta unidade. Coluna nova "Unidades" com um selo por unidade.
- Nenhuma unidade habilita ninguém em outra.

**Cópia local da identificação:** `users.name`, `email` e `Registration` continuam existindo em cada unidade, porque centenas
de consultas, filtros, relatórios e exportações fazem `join` com `users`. Elas viram **cópia de leitura** da central:
- na unidade em que se editou, a cópia muda na mesma operação;
- nas outras, o comando `identity:sync` (a cada minuto) e o login da pessoa atualizam;
- nenhuma tela grava a cópia local direto (teste de arquitetura barra), só o `IdentityService`.

**O que só a central decide** (poucas coisas, para quem tiver o papel de administrador da identidade, dentro da própria tela de Usuários e em Administração → Segurança):
- bloquear e desbloquear em **todas** as unidades;
- juntar ou separar identidades (casamentos que a carga não resolveu sozinha);
- formas de acesso (seção 3.3) e, na infra Azure, a fila do Entra ID;
- derrubar sessões.

### 3.5 Disponibilidade

O central fica no mesmo servidor de banco das unidades; se ele cair, o login cairia junto. Por isso:
- toda troca de senha grava **no central e na unidade** (`users.password` continua com a cópia do hash);
- com o central fora, a unidade aceita login por senha usando a cópia local, com aviso no log (`D{UF}-…`, código novo); Entra ID e troca de unidade ficam indisponíveis;
- desligar o central (`SICODE_IDENTITY=local`) é o rollback de qualquer fase.

## 4. Fases

Cada fase vai para produção sozinha e tem volta.

| Fase | O que entrega | Muda para o usuário? | Volta |
|---|---|---|---|
| **0. Levantamento** | Comparação ES × SP só de contagens e casamentos (e-mail, matrícula, nome da empresa), sem senhas: quantos em comum, conflitos (mesmo e-mail com matrícula diferente etc.) | Não | — |
| **1. Preparação** | `IdentityPasswordService` e `LoginService` únicos; as 4 entradas de login e os 12+ pontos de senha passam por eles. Registro de unidades (`units`) no lugar das listas `es`/`sp` | Só a senha temporária | Reverter commit |
| **2. Central em sombra** | Banco `sicode_identity`, comando de carga idempotente (casamento por e-mail, depois matrícula; conflito vai para revisão, nunca é juntado sozinho). Login continua local; a cada login certo, o hash vai para o central | Não | Apagar o banco central |
| **3. Login pelo central (senha)** | `SICODE_IDENTITY=central`: senha conferida no central, troca de senha grava nos dois. Tela de formas de acesso (só `password` ligado) | Não percebe | `SICODE_IDENTITY=local` |
| **4. Sessão única** | `identity_sessions` + cookie `sicode_id`, middleware que abre a sessão local, "sair" central, link "Unidade" no topo (seção 3.4). Na infra atual (`http`) fica desligável | Entrou numa, está nas outras | `SICODE_IDENTITY_SSO=false` |
| **5. Empreiteiras** | CNPJ nas empresas das unidades, cadastro mestre central e ligação (seção 5) | Admin cadastra uma vez | Ligação é só uma coluna |
| **6. Entra ID (infra Azure)** | Só na migração para a infra Azure, com `https` e certificado Microsoft. Método `entra` (OIDC + PKCE), fila de espera com aprovação do admin, regras por domínio/empresa/pessoa; sessão única pelo redirecionamento silencioso se as unidades mudarem de endereço | Botão "Entrar com a conta EDP" | Desligar o método na tela |

Até a infra Azure, o contrato `IdentityProvider` já existe e a tela de formas de acesso já lista o Entra ID como "disponível na nova infraestrutura", desligado: a central nasce pronta, só sem o método ligado.

Cada fase com testes (login, troca, travas de método, carga idempotente, conflito), conferência no navegador, tutorial
(TourRegistry), entrada na busca Ctrl+K e códigos de erro próprios, como manda o CLAUDE.md.

## 5. Empreiteiras: centraliza?

**Centraliza o cadastro, não a relação.**

| Parte | Onde fica | Por quê |
|---|---|---|
| Quem a empresa é: razão social, CNPJ, matriz/filial, logos, contato | **Central** (`company_masters`) | É a mesma empresa nas duas unidades; logo e dados mudam uma vez |
| Contrato, número, vigência, serviços e quantidades (`contracts`, `service_contract_rules`) | **Unidade** | São contratos com distribuidoras diferentes (EDP SP e EDP ES), com regras e prazos próprios (`docs/REGRAS_POR_REGIAO_SP_ES.md`) |
| Centros de trabalho, pilha da empresa, regras de despacho, inatividade dos usuários | **Unidade** | Comportamento operacional da região |
| Quem trabalha para ela | Identidade **central** + vínculo com a empresa **local** em cada unidade | A mesma pessoa pode atender as duas regiões por empresas diferentes |

Na prática:
- cada `companies` local ganha `cnpj` e `company_master_id` (coluna nova, migration nova; nada é reescrito);
- o admin da unidade escolhe "esta empresa é a mesma que…" pelo CNPJ; sem CNPJ, não liga;
- relatórios que somam as unidades (ex.: desempenho da mesma empreiteira em SP e ES) passam a ser possíveis pelo cadastro mestre, sem misturar a operação;
- o portal da parceira (`/partner`) continua por unidade; a troca de unidade da seção 3.4 vale para a parceira que tem acesso às duas.

Centralizar também a relação (contrato único, pilha única) só faria sentido se a EDP contratasse a mesma empreiteira em
um contrato para as duas regiões; hoje o código e as regras são por região.

## 6. Decisões pendentes

1. (Para a infra Azure) A TI da EDP libera um App Registration para login (OIDC) e, se for o caso, convidados B2B para empreiteiras?
2. Funcionário EDP passa a entrar **só** pelo Entra ID, ou senha continua como alternativa?
3. Quando a mesma pessoa tem senhas diferentes em SP e ES, qual vale no central? Proposta: a do primeiro login depois da Fase 2 (cada login certo atualiza o hash), sem forçar troca.
4. Quem recebe o papel de administrador da identidade (seção 3.6)? Proposta: começa com o superadm principal de cada unidade, que concede aos demais.
5. Bloquear uma pessoa no central bloqueia em todas as unidades. Deve ser permitido a um admin de uma só unidade?
6. Há uma terceira unidade em vista? Define se o registro de unidades vem já na Fase 1.
7. As empreiteiras têm CNPJ disponível para cadastro? Sem ele a Fase 6 não liga empresas.

## 7. Riscos

| Risco | Tratamento |
|---|---|
| Juntar duas pessoas diferentes (mesmo nome, e-mail reaproveitado) | Casamento automático só por e-mail **e** matrícula iguais; o resto vai para revisão do admin |
| Admin desliga o método de todos | Travas da seção 3.3 e acesso de emergência pelo servidor |
| Central fora do ar | Cópia do hash na unidade e `SICODE_IDENTITY=local` (seção 3.5) |
| Cookie da sessão central copiado na rede (`http` na infra atual) | Só id aleatório, HttpOnly, validade curta e revogável; sessão única desligável até a infra Azure com `https` |
| Conta do Entra ID que não deveria entrar | Nunca cria cadastro sozinha: fila de espera com aprovação; domínios aceitos configuráveis |
| Ligação errada com o Entra ID | Por `oid` + `tid`, nunca só por e-mail depois da 1ª ligação; desfazer pela tela, com evento |
