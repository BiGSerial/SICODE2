# Padrão de acesso: áreas e atividades novas

Regra obrigatória para qualquer área, módulo ou atividade nova (ou migrada). Decidido em 18/12/2026, a partir da Programação de obras.

## 1. Quem entra

**Só entra quem tem a autorização no perfil de acesso** (cadastro do usuário, Administração → Usuários). Sem ela, a tela responde 403 e **nada da área aparece**: nem no menu do topo, nem no menu lateral, nem na busca Ctrl+K, nem nos tutoriais e atalhos.

| Tipo de área | Autorização no perfil | Exemplo |
|---|---|---|
| Atividade (linha em `services`) | a atividade em "Atividades liberadas" (`service_users`) com **Executar** ou **Despachar** marcado | Programação (`WorkScheduleActivity`), regra genérica em `CheckServiceOrDispatchPermission` |
| Portal da parceira | permissão do portal no `PartnerPermissionCatalog` | `work_schedule.list`, `closure.issues.list` |
| Área própria sem atividade | uma chave/papel explícito do cadastro, criado para a área | `quality.menu`, `legal_*` |

- O **superadm** entra sem o vínculo (mesma regra do `CheckServiceOrDispatchPermission`). Ninguém mais tem passe livre.
- **Chaves genéricas não dão entrada:** `admin`, `management`, `responsible`, `engineer`, `operator`, `user` só refinam **o que a pessoa faz dentro** da área (ver tudo, configurar, só acompanhar). Sozinhas, sem a autorização da área, negam.
- Parceira (`onlyparner`) nunca entra em área interna, nem com a atividade; usa o portal.
- Regra de região/flag do módulo (`SicodeRules`, ex.: `work_schedule.enabled`) entra **dentro** do gate: desligado nega a todos, inclusive o superadm.

## 2. Uma regra, um lugar

1. **Uma classe de papéis por área** (`App\Services\<Area>\<Area>Roles`, ex.: `WorkScheduleRoles`, `QualityRoles`): é o único lugar que lê o cadastro e decide. Método de entrada (`canView`) = flag do módulo + não parceira + autorização no perfil.
2. **Gates em `AuthServiceProvider`** delegando à classe: `<area>.view` (entrar) e, se houver configuração, `<area>.manage`. Nunca repetir a regra em outro lugar.
3. **O mesmo gate em todas as portas:**
   - Rotas: `->middleware(['auth', 'can:<area>.view'])` no grupo; configuração com `can:<area>.manage`.
   - Livewire: `abort_unless(auth()->user()?->can('<area>.view'), 403)` no `mount` **e** em toda ação (quem estava com a tela aberta perde o acesso na próxima ação).
   - Menu do topo (`TopbarNav`) e menu lateral (`<Area>Nav`): `'can' => '<area>.view'` no nó; a busca Ctrl+K lê desses menus, então acompanha sozinha.
   - Jobs e exportações: conferir o gate de novo no `handle()` (quem perdeu o acesso não recebe o arquivo).
   - Recorte de dados (regionais, empresas): também zera sem a autorização, para nenhuma consulta vazar.
4. Atividade nova que não usa a fila/despacho genéricos: filtrar o `folder` dela em `TopbarNav::activities` e no `ScreenIndex`, e entrar pela linha própria do módulo com o `can`.

## 3. Testes obrigatórios

Todo módulo novo tem um `*AccessTest` com, no mínimo:

- sem a autorização no perfil: gate nega, rota 403, componente 403, item ausente do topo e do menu lateral;
- com a autorização: gate libera e o item aparece;
- superadm sem o vínculo: entra;
- `admin`, `management`, `responsible` e `engineer` **sem** a autorização: negados;
- parceira com a atividade: negada;
- flag do módulo desligada: nega a todos, inclusive o superadm;
- tirar a autorização com a tela aberta bloqueia a próxima ação.

Referência: `tests/Feature/WorkSchedules/WorkScheduleAccessTest.php`.
