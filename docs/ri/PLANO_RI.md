# Retorno Interno (RI): plano do módulo

> Situação: estudo concluído e arquitetura revista em 2026-12-10. **Fases 0 a 5 feitas e Fase 6 em andamento pela catraca (2026-12-10)**: ver §8. Requisitos: [REQUISITOS_RI.md](REQUISITOS_RI.md).
> Decisões do usuário (2026-11-30): todo RI do sistema passa para o módulo novo; o RI é robusto, rastreável, categorizado e
> mensurável; não conta como produção normal, mas entra como **produto**; código limpo, centralizado e por contratos;
> quem precisa de um RI **solicita e acompanha**, e quem entrega toda informação de RI é o módulo de RI.

## 1. Princípio: cada um no seu galho

| Papel | Quem | Pode | Não pode |
|---|---|---|---|
| **Módulo RI** | `App\Services\InternalReturn\` | Criar, despachar (inclusive automático), atribuir, contar prazo, validar por prazo (aceite tácito), cancelar, avisar, medir e responder qualquer consulta sobre RI | Mexer em dado de outra atividade (viabilidade, aprovação, Ordem do Encerramento, Production fora do RI) |
| **Solicitante** (origem) | Engenharia, Responsável, Contratação, Órgão externo, Encerramento, Qualidade… | Pedir um RI pelo contrato e acompanhar pelo contrato; reagir aos eventos do RI no próprio domínio (ex.: destravar Ordens, mudar status da viabilidade) | Gravar em `reclaims`, concluir RI, calcular prazo ou contar RI por conta própria |
| **Executor** (destino) | Desenho, Levantamento, Publicação… | Trabalhar o RI na própria tela (o formulário do serviço) e devolver o resultado pelo contrato | Fechar o RI direto no banco; decidir prazo ou prioridade |
| **Despachante** (destino e origem) | Quem despacha cada atividade | Atribuir, transferir e cancelar RIs da fila (destino); encaminhar retornos sem ação (origem) | Mexer no RI fora do contrato |

Regra de ouro: **só o módulo escreve RI**. Um teste de arquitetura impede o resto (ver §8).

## 2. Situação atual (levantada no código em 2026-11-30)

O RI já existe como `Reclaim` (`reclaims`: `note_id`, `service_id` = destino, `production_id`, `completed`, `category`,
`subcategory_id`), mas cada módulo cuida de um pedaço:

- **Criação espalhada (~14 pontos):** `Engineer/Actions/Approveaction` (2×), `Engineers/Actions/{ReturnInternResponse,ViabRespResponsible}`,
  `Responsible/Actions/{ReturnInternResponse,ViabRespResponsible,RejectProject}`, `Responsible/ApprovalList`,
  `Construction/Hiring/Actions/ReturnD5`, `Construction/Responser/Actions/Responserpartners`, `Services/Oexterno/Actions/{InterReturn,Protocols}`,
  `Console/Commands/Tools/TacitInApproval` (3×), `Closure/ClosureInternalReturnService` (+ `Construction/Hiring/Main_bkp`, legado).
- **Execução:** o despacho do destino lista em "Retorno interno (RI) de {serviço}" (`Dispatchs\ReturnD5`, `Common\ReturnInMass`,
  `Users\RiattUser`) e, ao atribuir, cria uma **Production comum com `d5 = true`** e grava `reclaims.production_id`.
- **Conclusão espalhada:** formulários do Desenho e do Levantamento, `QualityWorkflowService`, `Construction/Hiring/Waiting`,
  `Oexterno/Actions/ConfirmWorkReturn` e `Oexterno/Protocols/Main`, mais um comando de conserto
  (`sicode:reclaims:close-completed-productions`), porque produção concluída nem sempre fechava o RI.
- **Leitura espalhada:** 6 regras de `HiringStatus`, Wall (2), relatórios de RI (`Reports/ReturnIntern*`, `ExportInternalReclaimsJob`),
  contadores da Engenharia, `ProductionReportAnalytics` (`SUM(d5)` como "ri"), presenters de lista, `ReturnD5Query`.
- **Vínculos com a origem** em tabelas próprias de cada origem: `reclaim_viability`, `viability_approval_reclaim`, `external_reclaim`,
  `hiring_waitings.reclaim_id`, `closure_internal_returns`.
- **Sem histórico:** não há eventos; só `created_at`/`completed_at` e comentários soltos. Não se sabe quem atribuiu, quando começou,
  quantas vezes reabriu, nem qual produção errou.
- **`productions.d5` é ambíguo:** marca a produção de RI e também a D5 (sustentação), e aparece em ~200 arquivos.
- **Espelho externo:** `sicode:sqllog:reclaims` copia `reclaims` para o SQL Server (`log_reclaims`); colunas novas precisam entrar lá com
  cuidado (ele já tolera colunas ausentes).

## 3. Arquitetura (revista em 2026-12-10 com as decisões do §6)

### 3.1 Vocabulário

| Termo | O que é |
|---|---|
| **RI** | Um pedido de correção ou complemento. **Um RI por pedido** (§6.3) |
| **Origem** | **Quem pediu e onde pediu** (decisão 19): a atividade que pede (Engenharia, Responsável, Contratação, Órgão externo, Encerramento, Qualidade, um Serviço…, chave `origin_key`) **e** o solicitante (`requested_by`) |
| **Solicitante** | A pessoa que abriu o RI (`requested_by`) |
| **Destino** | A atividade (Serviço) que vai corrigir (`service_id`, como hoje) |
| **Executor** | Quem está com o RI no destino |
| **Despachante do destino** | Quem controla a fila e o controle do despacho do RI no destino |
| **Despachante da origem** | Quem recebe os "retornos sem ação" da origem |
| **Produção do RI** | A `Production` que serve de veículo para o executor trabalhar no formulário do serviço. **Uma por ciclo** |
| **Produção que errou** | A última produção que movimentou a atividade de destino naquela Nota/OV antes do pedido. **Deduzida pelo módulo** |
| **Ciclo** | Cada volta do RI ao executor. A devolução para correção soma 1 (é o retrabalho do RI) |

### 3.2 Estados

| Estado | Com quem está | Relógio | Sai para |
|---|---|---|---|
| `REQUESTED` (aguardando despacho) | Fila do despachante do destino. Marcas: **possível conflito com RI #x**; **executor excluído** | Idade na fila (sem prazo) | `ASSIGNED`, `CANCELLED` |
| `ASSIGNED` (na pilha do executor) | Executor | **Prazo do destino** (congelado no despacho) | `IN_PROGRESS`, `REQUESTED` (executor excluído), `CANCELLED` |
| `IN_PROGRESS` | Executor | Prazo do destino | `DELIVERED`, `REQUESTED` (executor excluído), `CANCELLED` |
| `DELIVERED` (com a origem) | Solicitante | **Prazo de validação da origem** (sem prazo na Contratação) | `CLOSED` (validado), `ASSIGNED` (devolvido para correção, ciclo + 1), `UNATTENDED`, `CLOSED` (aceite tácito) |
| `UNATTENDED` (retorno sem ação) | Despachantes da origem | Idade | `CLOSED` quando um despachante da origem encaminha |
| `CLOSED` | — | — | Final. `closure_mode`: `validated`, `tacit` ou `tacit_unattended` |
| `CANCELLED` | — | — | Final. Pela origem ou pelo despachante do destino; no 2º caso a origem é avisada e vê o motivo |

- **Estouro de prazo não muda o estado:** gera o evento `breached` (com quem estava) e o selo vermelho.
- **Aceite tácito:** vencido o prazo de validação, o RI fecha como aceito e a atividade volta à pilha do solicitante (pelo adaptador da
  origem, §3.4). Se o solicitante estiver excluído ou inativo, o RI vai para `UNATTENDED`.
- **Legado `reclaims.completed`:** passa a `true` na **entrega** (`DELIVERED`), como hoje (o Reclaim fica concluído quando o executor
  conclui). Assim a Contratação e os relatórios antigos mantêm o mesmo modelo (decisão 10); a validação nova vive em `status`.
- **Complemento (decisão 17):** com o RI ativo (`REQUESTED`, `ASSIGNED` ou `IN_PROGRESS`), o mesmo solicitante acrescenta o pedido
  **no próprio RI** (texto, anexos, categoria). Fica registrado como evento `complemented`, separado do chat. Se o executor **já
  iniciou** (`IN_PROGRESS`), o prazo do destino é **reaberto a partir do complemento** (evento `deadline_extended` com o prazo antigo e o
  novo); antes de iniciado, o prazo não muda. Depois da entrega, pedir mais é devolver para correção (ciclo + 1).

### 3.3 Dados

`reclaims` continua sendo **a** tabela do RI (40+ leitores e o espelho no SQL Server) e passa a ser **dona do módulo**. Só migrations
aditivas:

| Coluna nova | Para quê |
|---|---|
| `status`, `closure_mode` | Estado (§3.2). Linha antiga sem `status` = legado (derivado de `completed`) |
| `origin_key`, `origin_type`/`origin_id` | Atividade de origem e sujeito dela (morph: viabilidade, aprovação, External, Nota do Encerramento…) |
| `origin_production_id` | Produção do solicitante na origem, quando houver (aceite tácito volta para ela) |
| `requested_by`, `request_type_id` | Solicitante e tipo de solicitação (configurado). `category`/`subcategory_id` continuam como hoje |
| `faulty_production_id`, `faulty_user_id` | Produção que errou e quem estava com ela (retrato no pedido) |
| `executor_user_id`, `assigned_at`, `started_at`, `delivered_at`, `closed_at` | Pessoas e marcos do ciclo atual |
| `stage_holder_user_id`, `stage_entered_at` | **Com quem está e desde quando** (lista e idade sem recalcular) |
| `cycle` | Ciclo atual |
| `deadline_days`, `business_days`, `due_at`, `breached_at` | Prazo do destino congelado no despacho |
| `validation_due_at` | Prazo de validação da origem (nulo = sem prazo, ex.: Contratação) |
| `conflict_with_id`, `requeue_reason` | Marcas da fila do despachante |
| `cancelled_by`, `cancelled_as` (`origin`/`dispatcher`), `cancel_reason` | Cancelamento |
| `complement_count`, `last_complemented_at` | Complementos do solicitante (decisão 17); detalhes nos eventos |
| `active_slot` (coluna gerada: 1 enquanto ativo, nulo depois) + **índice único** em `note_id, origin_key, requested_by, service_id, active_slot` (o MariaDB não aceita `CONCAT` em coluna gerada; nulos não colidem) | `Nota × atividade de origem × solicitante × destino` enquanto ativo: nunca dois RIs ativos do mesmo solicitante, na mesma atividade, para o mesmo serviço |

Tabelas novas:

- `internal_return_events` (**só inserção**, a rastreabilidade): `reclaim_id`, `cycle`, `event` (`requested`, `complemented`, `deadline_extended`, `conflict_flagged`,
  `auto_assigned`, `assigned`, `transferred`, `requeued`, `started`, `delivered`, `validated`, `returned_for_fix`, `tacit_accepted`,
  `unattended`, `routed`, `cancelled`, `breached`, `reminded`, `message`, `file_added`), `actor_id` (nulo = sistema), `holder_user_id`,
  `from_status`/`to_status`, `payload` (JSON: ex. candidato do despacho automático e por que foi aceito ou recusado), `created_at`.
- `internal_return_productions`: `reclaim_id`, `cycle`, `production_id`. `reclaims.production_id` aponta para a do ciclo atual.
- Configuração (§3.6): `internal_return_activity_settings`, `internal_return_routes`, `internal_return_request_types`, com autor e data
  de cada alteração. Sem chave de região: cada região é um deployment com o seu banco.

Backfill: evento `requested` (e `delivered`, quando concluído) para cada `reclaim` existente, marcado `legacy`.

### 3.4 Contratos

```
App\Services\InternalReturn\
  Contracts\InternalReturns            // escrita: a única forma de mudar um RI
     request(RequestData): InternalReturnRef
     assign(ref, executor, dispatcher) / transfer(ref, executor, dispatcher)
     start(ref, executor) / deliver(ref, DeliveryData)
     validate(ref, actor) / returnForFix(ref, actor, motivo)
     route(ref, dispatcher, user)       // despachante da origem encaminha um retorno sem ação
     cancel(ref, actor, motivo)         // origem ou despachante do destino
     complement(ref, actor, ComplementData)   // só o solicitante, RI ativo; reabre o prazo se já iniciado
     postMessage(ref, actor, texto, arquivos)
  Contracts\InternalReturnQuery        // leitura: tudo que qualquer tela pergunta
     forOrigin(originKey, filtros)      // acompanhamento da origem
     queueFor(destino) / controlFor(destino) / unattendedFor(originKey)
     openFor(executor) / countsFor(user) // HOME, topbar, lembrete
     timeline(ref) / conversation(ref)  // histórico e chat (inclui conversas anteriores da Nota × atividade)
     activeFor(note, destino?) / agingByStage(filtros)
     isInternalReturnProduction(production) / excludeInternalReturns(Builder)
  Contracts\InternalReturnOrigin       // implementado POR CADA ORIGEM, no módulo dela
     key(), label(), subjectUrl(ref)
     onDelivered(ref), onClosed(ref, mode), onCancelled(ref)
     resumeRequesterWork(ref, user): bool   // aceite tácito: devolve à pilha do solicitante; false = não se aplica
  Data\RequestData, ComplementData, DeliveryData, InternalReturnRef
  Support\ExecutorResolver             // último contato + "ativo" (§3.5)
  Support\InternalReturnDeadlines      // prazo e validação (BusinessCalendar)
  Support\InternalReturnSettings       // lê a configuração (§3.6)
  InternalReturnService                // implementa os contratos: transação + evento + aviso
  InternalReturnNotifier               // avisos com dedupe, nunca ao autor, após o commit
  InternalReturnAnalytics              // números da tela e do Excel
  Console: internal-returns:tick       // estouro, aceite tácito, retorno sem ação, executor excluído, lembrete diário
```

- **Origem pede e acompanha só pelo contrato**; reage no próprio domínio pelo seu `InternalReturnOrigin` (ex.: o Encerramento destrava
  as Ordens em `onClosed`/`onCancelled`; a Engenharia ajusta a viabilidade). O módulo não conhece viabilidade nem Ordem.
- **Executor entrega pelo contrato:** o formulário do serviço chama `deliver()` em vez de gravar `completed`. Concluir a produção do RI e
  entregar o RI são a mesma operação (some o comando de conserto).
- **Atomicidade:** cada operação grava RI, produção do ciclo, evento e marcos numa transação; os avisos e os `InternalReturnOrigin` rodam
  após o commit. Falhou, nada fica gravado.
- **Despacho por um caminho só:** a produção do RI é criada e atribuída pelo `DispatchWorkflowService` (novo `dispatchInternalReturn`),
  para entrar no controle do despacho como as demais atividades (decisão 22). Esse caminho **não** sofre a regra "já existe atividade
  aberta para esta Nota/OV neste serviço", e essa regra passa a **ignorar** produções de RI: o RI é transparente (não bloqueia nem é
  bloqueado pelo que já está aberto).

### 3.5 Despacho automático e executor ativo

1. **Conflito primeiro:** se já existe outro RI ativo da mesma Nota no mesmo destino (de outra origem), o novo fica em `REQUESTED` com
   "possível conflito com RI #x". O despachante decide o destino ou cancela uma das solicitações.
2. **Candidato:** o último usuário que teve contato com a Nota/OV na atividade de destino (produções e `notetimelines` da Nota naquele
   serviço; vale a movimentação mais recente).
3. **Ativo** = não excluído (`SoftDelete`) **e** com qualquer movimento naquela atividade dentro da janela configurada para ela.
4. Candidato ativo → `auto_assigned` direto para a pilha dele (o prazo começa). Senão → `REQUESTED` na fila do despachante, que só vê
   executores ativos. O evento guarda o candidato e o motivo da decisão.
5. **Correção** volta ao último executor ativo pela mesma regra (decisão 8).
6. **Executor excluído** no meio do RI → `requeued` para a fila do despachante com "executor excluído da plataforma". Outros casos o
   despachante resolve no controle do despacho do RI.

### 3.6 Configuração: Administração → Configurações → Retorno interno

| Bloco | Campos |
|---|---|
| **Por atividade** | Pode abrir RI (origem); prazo de execução quando é destino (dias, dias úteis; padrão 2 úteis); prazo de validação quando é origem (dias ou "sem prazo/sem aceite tácito"); janela de "ativo" |
| **Rotas** | Matriz origem × destino: para onde cada origem pode devolver |
| **Tipos de solicitação** | Por destino: nome (categoria/subcategoria, anexar PDF, finalizar EO, corrigir algo…), exige arquivo, exige comentário, categorias do catálogo `retorno-interno` permitidas, ativo, ordem |

O código registra **quais origens existem** (os `InternalReturnOrigin`). A tela decide **quais estão ligadas, para onde podem ir e com
quais regras**. Toda alteração grava autor e data. O prazo é copiado para o RI no despacho (alterar a configuração não muda RI em curso).

### 3.7 Prazo, insistência, estouro e visão de tempo

- **Prazo do destino:** a partir do despacho ao executor, pelo `BusinessCalendar` (o mesmo da spec de [prazos de processo](../prazos/PRAZOS_DE_PROCESSO.md);
  se o RI sair antes, ele cria essa classe).
- **Prazo de validação:** a partir da entrega, conforme a atividade de origem.
- **Insistência:** lembrete **diário** por notificação enquanto o executor tiver RI aberto (evento `reminded`, com dedupe) e **destaque
  na HOME**; contador no topbar.
- **Estouro:** selo vermelho e evento `breached` (com quem estava), para medir.
- **Visão de tempo:** toda lista do RI mostra **com quem está e há quanto tempo na etapa** (`stage_holder_user_id`/`stage_entered_at`) com
  `<x-ops.age>`, e o painel mostra o envelhecimento por etapa (fila, executor, validação, sem ação) para nada ficar parado na mão de alguém.

### 3.8 Produto, não produção

- O RI é contado como **produto** (entregue, com prazo, ciclos e qualidade próprios) e nunca como produção normal.
- A identidade do RI vem de `internal_return_productions`/`reclaims.production_id`, não mais de `productions.d5`.
- Relatórios de produção excluem a produção de RI por um escopo único (`excludeInternalReturns`); os números de RI saem só do
  `InternalReturnAnalytics`: volume, tempo por etapa, no prazo, ciclos (retrabalho do RI), aceite tácito, cancelamentos, e retrabalho por
  origem, destino, categoria, produção e usuário que errou.

### 3.9 Telas (todas lendo o módulo)

| Tela | Para quem | Padrão |
|---|---|---|
| **Solicitar RI** (modal único: destino permitido, tipo, categoria/motivos, mensagem, anexos) | Origens habilitadas | `ops-modal` |
| **Acompanhamento da origem** (os RIs dela: situação, com quem, ciclo, prazo; Validar, Devolver para correção, Cancelar) | Solicitante / origem | Lista de controle |
| **Retornos sem ação** | Despachantes da origem | Lista operacional |
| **Fila e controle do despacho do RI** (aguardando despacho, possível conflito, executor excluído, em execução; Atribuir, Transferir, Cancelar) | Despachante do destino | Lista operacional / de controle (substitui `Dispatchs\ReturnD5`) |
| **Meus RIs** (o que foi pedido, prazo, chat, Entregar) | Executor | Lista operacional + destaque na HOME |
| **Detalhe do RI** (linha do tempo por ciclo, chat com anexos, origem, destino, prazos) | Quem tem acesso ao sujeito | Um componente, aberto de qualquer tela |
| **Painel do RI** + Excel por Job | Gestão | Padrão de dashboards (substitui `Reports/ReturnIntern*`) |
| **Configuração** | Administração | §3.6 |

### 3.10 Encerramento

> Regras atuais (destinos, trava, antecipação): `docs/encerramento/CONTRATO_RI_ENCERRAMENTO.md`.

O `ClosureInternalReturnService` vira o `InternalReturnOrigin` do Encerramento. A trava das Ordens continua e vale enquanto o RI do
Encerramento estiver ativo (até `CLOSED` ou `CANCELLED`): agora ela só sai depois que o Encerramento **valida** a entrega, e não mais
quando o Desenho conclui. `closure_internal_returns`, o observer e a varredura deixam de ser necessários (os eventos do módulo
substituem). O `CONTRATO_RI_ENCERRAMENTO.md` precisa ser revisto junto.

## 4. Fases (estrangulamento, origem por origem)

| Fase | Entrega | Comportamento muda? |
|---|---|---|
| 0 ✅ | Contratos, DTOs, `InternalReturnOrigin`, eventos, teste de arquitetura com **lista de exceções legadas** (que só pode diminuir). Feita em 2026-12-10 (§8) | Não |
| 1 ✅ | Banco: colunas aditivas, `internal_return_events`, `internal_return_productions`, tabelas de configuração, backfill `legacy`; tela de configuração | Não (só a tela nova) |
| 2 ✅ | Núcleo: `request` com despacho automático, `dispatchInternalReturn` no `DispatchWorkflowService`, entregar/validar/devolver/cancelar; fila e controle do despacho do RI; formulários do destino chamam `deliver()`; some o comando de conserto | Sim, no destino |
| 3 ✅ | Origens migradas uma a uma para `request()` + `InternalReturnOrigin`: Encerramento → Órgão externo → Engenharia/Responsável → Contratação → `TacitInApproval` | Sim, por origem |
| 4 ✅ | `internal-returns:tick`: estouro, aceite tácito, retorno sem ação, executor excluído, lembrete diário; HOME e topbar | Sim |
| 5 ✅ | Telas da origem e do executor, Detalhe com chat, Painel e Excel; relatórios antigos lendo o `InternalReturnAnalytics` | Sim |
| 6 🔶 | Leitores antigos (`HiringStatus`, Wall, presenters) passam ao `InternalReturnQuery`; exceções legadas zeradas; `d5` deixa de significar RI | Não visível |

Enquanto uma origem não migra, o RI dela é **legado** (sem `status`): o módulo o lê e o despacha, mas a validação nova não se aplica.
Cada fase fecha com testes Pest (matriz estado × ação), Pint e conferência no navegador na stack do worktree.

## 5. Riscos

- **Regra "já existe atividade aberta neste serviço"** (`DispatchWorkflowService`): hoje o RI só escapa porque o `RiattUser` cria a
  `Production` direto. O caminho `dispatchInternalReturn` e a regra ignorando produções de RI precisam de testes dos dois lados (o RI não
  bloqueia o normal, o normal não bloqueia o RI), e as telas que supõem **uma** produção aberta por Nota × serviço precisam ser conferidas.
- **`productions.d5` ambíguo** (RI e D5 de sustentação, ~200 arquivos): o RI passa a ser identificado pelo vínculo do módulo, e o `d5`
  só sai do caminho na fase 6.
- **Encerramento:** a trava passa a durar até a validação (antes: até a conclusão do Desenho). É mais seguro, mas segura as Ordens por mais
  tempo; o aceite tácito limita isso.
- **Espelho no SQL Server** (`log_reclaims`): colunas novas entram como opcionais (o comando já tolera ausência); conferir quem consome lá.
- **Comentários:** o `Comment` tem escopo global `restrict`; o chat do RI precisa garantir que solicitante e executor vejam as mensagens.
- **Volume da migração:** ~14 pontos de criação e ~8 de conclusão. Origem por origem, com a lista de exceções do teste como placar.

## 6. Decisões (registro do estudo)

> Registro das perguntas e respostas do estudo (2026-11-30 a 2026-12-10). A arquitetura do §3 já incorpora estas decisões.

| # | Pergunta | Por que importa | Decisão |
|---|---|---|---|
| 1 | **Validação pela origem:** a entrega do executor fecha o RI ou a origem aceita/rejeita (rejeição = nova volta)? | Define o que é "concluído" para as regras de `HiringStatus` e para os indicadores | **2026-12-01:** a origem valida. O módulo devolve à origem só as obras entregues; ela confere e **encerra** o RI ou **devolve para correção** (novo ciclo = retrabalho do RI) e continua acompanhando |
| 2 | **Unidade:** no máximo um RI ativo por Nota × destino (como hoje) ou vários (ex.: origens diferentes)? | Índice único `active_key` e tela de fila | ~~2026-12-01: um por Nota × atividade~~ → **2026-12-02: um RI por pedido.** Pode haver mais de um RI ativo para a mesma Nota e atividade (origens diferentes), mas **nunca dois ativos da mesma origem para o mesmo serviço** na mesma Nota: índice único em **Nota × origem × atividade de destino** (origem = atividade + solicitante, decisão 19). Troca de executante continua sendo transferência dentro do RI |
| 3 | **Quem errou:** a origem informa a produção que errou ao abrir? | Sem isso não há indicador de retrabalho por pessoa/serviço | **2026-12-10:** a origem define **a atividade de destino, a categoria e os motivos**; a produção que errou é **deduzida pelo módulo**: a última que movimentou aquela atividade naquela Nota/OV |
| 4 | **Prazo:** começa na abertura ou na atribuição? Dias úteis? Por região × destino? O RI espera a spec de prazos de processo ou é o primeiro a implementá-la (`BusinessCalendar`)? | Congelamento do `due_at` e ordem de implementação | **2026-12-01:** **2 dias úteis a partir do despacho ao usuário** (quando o despachante decide quem executa). Parametrizável **por atividade de destino**; Levantamento e Fiscalização devem ter prazo maior (valores a definir). Por região, como todo parâmetro (deployments separados). Relação com a spec de prazos de processo: em aberto |
| 5 | **Insistência:** contador no topbar + faixa fixa + lembrete agendado bastam? Frequência? No estouro: só vermelho, escalar à gestão ou bloquear? | Comportamento da Fase 4 | **2026-12-01:** lembrete **diário** por notificação + **destaque na HOME** enquanto houver RI aberto. **2026-12-10 — Estouro: selo vermelho e o caso fica registrado** (evento `breached`) para mensurar |
| 6 | **Despacho:** continua pelo despacho do destino ("Retorno interno (RI) de {serviço}") ou pode ir direto a quem fez a produção que errou? | Fluxo de atribuição e fila | **2026-12-10 (substitui 01/12):** se o usuário da **última movimentação** da Nota na atividade de destino existir e estiver **ativo**, o RI é **despachado direto para a pilha dele** (conta como despacho: o prazo começa). Senão, vai para a fila do **despachante do destino**. **Ativo** = não excluído **e** com atividade recente **naquela atividade** (não basta ter acessado o sistema) |
| 7 | **Encerramento:** a trava das Ordens continua (como regra do Encerramento reagindo aos eventos do RI)? | Revisão do `CONTRATO_RI_ENCERRAMENTO.md` | **2026-12-01:** continua. O Encerramento valida a entrega como qualquer origem (precisa garantir que foi resolvido) |

### 6.1 Fluxo decidido (2026-12-01)

1. **Solicitar:** a origem pede um RI para uma obra (Nota/OV) a uma atividade de destino, escolhendo o **tipo de solicitação**:
   categoria/subcategoria, anexar PDF, finalizar EO, corrigir algo… Os tipos e o que cada um exige (arquivo, comentário etc.) são
   **parametrizáveis numa página de configurações**.
2. **Despachar:** o despachante do destino escolhe o executor (só usuários ativos; *revisto em 2026-12-10*: despacho automático ao último executor ativo e "ativo" = movimento na atividade, §3.5). O prazo começa aqui.
3. **Executar:** o executor vê com clareza o que foi pedido e pode **questionar pelo chat** do RI (solicitante ↔ executor). Lembrete
   diário e destaque na HOME enquanto estiver aberto.
4. **Entregar:** o executor conclui; o RI volta à origem como **entregue**.
5. **Validar:** a origem confere. Atendido → **encerra**. Não atendido → **devolve para correção** (ciclo + 1) e segue acompanhando.
6. **Acompanhar:** a tela da origem só pergunta ao módulo pelos RIs dela; o módulo responde a situação (despachado ou não, com quem está,
   status, ciclo, prazo).
7. **Atomicidade:** o módulo garante o vínculo RI ↔ produção do RI e a coerência de status, despacho, executor e ciclo numa operação só.

Máquina de estados resultante: `REQUESTED` (aguardando despacho) → `ASSIGNED` (prazo corre) → `IN_PROGRESS` → `DELIVERED` (com a
origem) → `CLOSED` (validado ou **aceite tácito** após 2 dias, exceto Contratação) | `RETURNED_FOR_FIX` (ciclo + 1, volta ao último
executor ativo) ; `CANCELLED` (pela origem ou pelo despachante; no 2º caso volta à origem com o motivo). Estouro de prazo não muda o
estado: gera selo vermelho e o evento `breached`.

### 6.2 Novas perguntas (surgiram com o fluxo de 2026-12-01)

| # | Pergunta | Decisão |
|---|---|---|
| 8 | **Correção:** volta ao mesmo executor ou passa pelo despacho? | **2026-12-10:** volta **sempre ao último executor ativo** daquela atividade (regra do despacho automático, §6.4) |
| 9 | **Validação da origem tem prazo?** | **2026-12-10:** **2 dias desde a entrega** do executor. Sem retorno, o RI é dado como **aceito (aceite tácito)** e a atividade **volta à pilha do solicitante** (nas atividades em que o usuário devolve a partir da própria pilha). Exceção: Contratação (pergunta 10) |
| 10 | **Legado (Contratação e relatórios):** o que é "concluído"? | **2026-12-10:** Contratação e relatórios seguem **o mesmo modelo de hoje**, mas lendo do módulo. Na Contratação a validação **não tem prazo nem aceite tácito**: o RI fica aguardando até o usuário dar o parecer, porque ele depende do retorno para concluir a própria atividade |
| 11 | **Duas origens, mesma Nota e destino:** o segundo pedido é recusado ou entra no RI aberto? | **2026-12-02:** nem um nem outro: **cada pedido é um RI próprio**. Origens diferentes nunca se bloqueiam |
| 16 | ~~Solicitação nova num RI já em andamento~~ | **2026-12-02:** não se aplica (cada pedido é um RI, com prazo próprio) |
| 17 | **Mesma origem pedindo de novo** com RI ativo para o mesmo serviço | **2026-12-10:** não abre outro: **complementa o RI já aberto por ele**. O acréscimo fica registrado (evento `complemented`) e, **se o RI já foi iniciado, aumenta o prazo** (reaberto a partir do complemento, evento `deadline_extended`). Ver §3.2 |
| 18 | **Dois RIs da mesma Nota na mesma atividade** | **2026-12-10:** fica a **critério do despachante**, ou vai automaticamente ao usuário ativo quando for o caso, **exceto se as solicitações divergirem** para o mesmo pedido (ver pergunta 24) |
| 23 | **Prazo de validação** | **2026-12-10:** definido na **configuração das atividades** (tela do RI), por atividade de origem; a Contratação fica sem prazo/aceite tácito (pergunta 10) |
| 24 | **Solicitações divergentes** | **2026-12-10:** são solicitações **conflitantes**. Nesse caso **o despachante decide**: define o destino ou **cancela uma das solicitações** (o cancelamento volta à origem com o motivo, regra 13). **Aceito em 2026-12-10:** como o conflito é de conteúdo e o sistema não o detecta sozinho, o 2º RI ativo da mesma Nota na mesma atividade **não é despachado automaticamente**: vai ao despachante marcado como "possível conflito com RI #x" |
| 25 | **Aceite tácito sem solicitante ativo** | **2026-12-10:** sobe para os **despachantes da atividade do solicitante**, como **"retorno sem ação"** |
| 26 | **Visão de tempo na mão de alguém** | **2026-12-10:** é requisito: ninguém pode segurar o RI tempo demais. Todo RI mostra **com quem está e há quanto tempo, em cada etapa** (aguardando despacho, com o executor, aguardando validação, retorno sem ação), no controle do despacho do RI e no painel, com faixas de idade (`<x-ops.age>`) e destaque do que passou do prazo |
| 20 | **"Atividade recente":** qual janela? Conta só produção concluída ou qualquer movimento? | **2026-12-10:** janela **configurável por atividade** (na tela de configuração do RI); conta **qualquer movimento recente** naquela atividade |
| 21 | **"Última movimentação":** qual usuário? | **2026-12-10:** o **último usuário a ter contato com a Nota/OV naquela atividade** |
| 22 | **Despacho direto:** o despachante é avisado e pode redirecionar? | **2026-12-10:** o RI despachado automaticamente **entra no controle do despacho normalmente**, como já ocorre com as demais atividades (o despachante vê e transfere por lá) |
| 19 | **Origem do RI:** "origem" é a **atividade** que pediu (Engenharia, Encerramento…) ou o **solicitante** (pessoa)? Define o índice único | **2026-12-10:** **as duas: quem pediu e onde pediu.** Índice único em Nota × atividade de origem × solicitante × destino. Dois solicitantes da mesma atividade podem ter RIs ativos para o mesmo serviço; o segundo cai como **possível conflito** na fila do despachante (decisão 24) |
| 12 | **Executor inativo no meio do RI** | **2026-12-10:** executor **excluído (SoftDelete)** → o RI volta **sozinho** para a fila do despachante, com a informação de que o executor foi excluído. Qualquer outra situação o despachante resolve pelo **controle do despacho do RI** |
| 13 | **Quem pode cancelar** | **2026-12-10:** **a origem ou o despachante**. Quando o despachante cancela, a origem **recebe o RI de volta com o cancelamento** (motivo obrigatório, aviso) |
| 14 | **Prazos de Levantamento e Fiscalização** | **2026-12-10:** **configuráveis por atividade** na tela de configuração do RI |
| 15 | **Chat** | **2026-12-10:** aproveita as conversas **anteriores daquela atividade e Nota/OV** e fica registrado no histórico, **incluindo os anexos** |

### 6.3 Um RI por pedido (decidido em 2026-12-02)

> Substitui a proposta de dois níveis (RI × solicitações) de 2026-12-02, que foi descartada.

- **Cada pedido de uma origem é um RI**, com tipo, categoria, mensagem, anexos, despacho, executor, prazo, produção do RI, chat e ciclo
  próprios. A origem valida o RI dela (encerra ou devolve).
- **Mais de um RI ativo** para a mesma Nota e atividade é permitido quando vêm de **origens diferentes**.
- **Nunca dois RIs ativos da mesma origem para o mesmo serviço** na mesma Nota: índice único em coluna gerada
  `Nota × atividade de origem × solicitante × atividade de destino` (preenchida só enquanto ativo). Origem = quem pediu e onde pediu
  (decisão 19, 2026-12-10). O mesmo solicitante pedindo de novo **complementa** o RI aberto (decisão 17).
- Trava do Encerramento: vale enquanto o **RI do Encerramento** estiver ativo.
- Risco a verificar: o sistema hoje pode supor **uma produção ativa por Nota × serviço**; com dois RIs simultâneos podem existir duas
  produções de RI da mesma Nota no mesmo serviço (ver pergunta 18).

### 6.4 Despacho automático e configuração (decidido em 2026-12-10)

**Despacho automático**
1. O módulo procura o usuário da **última movimentação** da Nota na atividade de destino.
2. Se ele **existe e está ativo** (não excluído **e** com atividade recente naquela atividade), o RI vai **direto para a pilha dele**;
   isso é o despacho (prazo começa, evento `assigned` com ator = sistema e a regra que decidiu).
3. Senão, o RI fica `REQUESTED` na fila do **despachante do destino**, que escolhe só entre usuários ativos pela mesma definição.
4. A decisão fica gravada no evento (quem foi candidato, por que foi aceito ou recusado) para ser auditável.

**Configuração (um lugar só, no módulo)** — tela **Administração → Configurações → Retorno interno** (local aceito em 2026-12-10):

| O quê | Para quê |
|---|---|
| **Atividades que podem abrir RI** (origens) | Só elas veem o botão "Solicitar RI" e o acompanhamento |
| **Para quais atividades cada origem pode devolver** (matriz origem × destino) | O pedido só oferece destinos permitidos; o servidor recusa os demais |
| **Tipos de solicitação** por destino (categoria/subcategoria, anexar PDF, finalizar EO, corrigir algo…) e o que cada um exige | Formulário do pedido e validação |
| **Prazo** por atividade de destino (padrão 2 dias úteis; Levantamento e Fiscalização maiores) | `due_at` congelado no despacho |
| **Janela de "ativo"** por atividade (configurável; qualquer movimento recente conta) | Despacho automático e lista de executores |

Substitui o "registro de origens" fixo em código de §3.3: o código registra **quais origens existem** (e o listener de cada uma); a tela
decide **quais estão ligadas e para onde podem ir**.

Itens de [REQUISITOS_RI.md](REQUISITOS_RI.md): quem abre RI = atividades habilitadas na configuração, pelo modal "Solicitar RI"; o que é obrigatório = definido por tipo de solicitação (§3.6).

Já decidido (2026-11-30): todo RI do sistema vai para o módulo novo; robusto, rastreável, categorizado e mensurável; conta como
**produto**, não como produção normal; código centralizado e por contratos; origem só solicita e acompanha; o módulo de RI é a única
fonte de informação de RI.

## 7. Log

| Data | Feito | Próximo |
|---|---|---|
| 2026-12-16 | **Contratação na lista nova pelo módulo** (merge da D5): *Aguardando retorno interno* parte da espera (`HiringWaiting`) e lê o RI por `InternalReturnQuery::findMany` e `ids()` (subconsulta para filtrar a tabela da origem). **Atualizar pedido** = complemento e **Devolver** = devolução com motivo, no Detalhe do RI aberto já na ação (`openRi(id, ação)`). `HiringInternalReturnOrigin::dispatchers` = gerência + equipe da Contratação (a lista é da equipe); `onCancelled` pela origem tira a espera. `InternalReturns::adoptLegacy`: RI de antes do módulo ganha origem, solicitante e situação no primeiro contato da origem dona dele. Consulta e Localização da Contratação deixam de ler `reclaims`. Guarda: −3 arquivos na lista legada; `Hiring\Actions\ReturnD5` removido (sem uso) | Origens que ainda têm RI legado aberto podem usar `adoptLegacy` |
| 2026-12-15 | Encerramento: pedido a Medição/Fiscalização vira RI (antes, pendência na caixa) e o despacho dessas atividades pode **antecipar**. No módulo: `RequestData::assignNow` (despachante do destino abre já com o executor, sem a regra do último contato), `InternalReturns::changeRequester` (outra pessoa da origem passa a acompanhar e validar; evento `requester_changed`), `InternalReturnQuery::forNotes` e `withOriginEffect` | Ligar Encerramento → Fiscalização no configurador, se for usar; conferir um ciclo completo com usuários reais |
| 2026-12-14 | **RI em cada atividade, fora de Ocorrências** (pedido do usuário): menu do Serviço → grupo *Retorno interno* com **Meus RIs** (atividade que recebe RI pela configuração de destinos; é a própria lista da atividade recortada só para RI, com as mesmas ações, "Parado há" e atalho ao Detalhe; trait `SplitsInternalReturns`, `InternalReturnQuery::onlyInternalReturns`) e **RIs solicitados** (atividade que pode pedir RI, `config/internal_returns.php` → `activity_origins`); a lista normal (Desenho, Levantamento, Fiscalização) e o contador do Acompanhamento deixam de ter RI; contador do menu = quantidade + tempo parado do mais antigo; Despacho com a fila do RI num grupo próprio em toda atividade que recebe RI; HOME com atalho por atividade; topo: RI sai de Ocorrências, Painel e Pool vão para Relatórios. Cópia da nota só pelo ícone `<x-ops.copy>` em todas as telas (o selo abre o detalhe) | Destino novo ligado na configuração precisa da lista dele em `ServicesController::INTERNAL_RETURN_LISTS` (senão cai na lista do módulo) |
| 2026-12-14 | **Quem acompanha o RI pedido é configurável por origem** (Administração → Configurações → Retorno interno → origem → *Quem acompanha o RI pedido*; coluna `internal_return_origin_settings.control`, migration `2026_12_14_120000`): **Só o despacho** = o Despacho da atividade tem *Retorno interno (RI) de X* com todos os RIs que ela pediu (só acompanha; atribuir, trocar e cancelar são do despacho de quem recebe); **Só quem pediu** = no Serviço, *RIs solicitados* com só os pedidos do usuário; **Despacho e quem pediu** (padrão) = os dois. Quem recebe continua com *Meus RIs* no Serviço e a fila *Retorno interno (RI) de X* no Despacho, e encerra o RI como as demandas de hoje. Ações da fila no grupo `ops-actions` (`<x-ops.act>`). Leitura: `InternalReturnSettings::originsControlledBy()` | — |
| 2026-12-14 | **Teste de rotas e visibilidade** (`RoutingAndVisibilityTest`: 8 origens × destinos, com executor ativo, fila, entrega, rota recusada) e conferência no navegador com RIs de amostra (apagados). Corrigido: telas de origem listam destinos por `InternalReturnSettings::destinationsFor` (Engenharia e Contratação ofereciam todos os serviços); Pool do despacho pelo gate `internal_returns.pool_dispatch` (despachante de serviço sem `can_dispatch` era barrado) | Prazo da linha de RI na pilha do destino mostra o prazo da atividade, não o do RI |
| 2026-12-14 | **Despacho é controle, quem executa encerra** (pedido do usuário): o RI do executor é uma produção D5 da pilha dele (*Meus RIs*, fora do Acompanhamento) e se encerra como antes, pelo formulário da atividade (`deliverForProduction`; a Fiscalização passou a entregar pelo `Jobform`). O Detalhe do RI não tem mais *Iniciar*/*Entregar*: o executor vê *Abrir nos meus RIs*; o despachante só observa e comenta (validar/devolver/complementar/cancelar = solicitante ou admin; `start` e ações fora do papel = 403). A fila *Retorno interno (RI) de X* do despacho é o controle (Trocar/Atribuir + Cancelar em `ops-actions`); o detalhe abre pelo selo azul da nota; copiar vem antes do selo e a coluna Nota é alinhada à esquerda em todas as listas `x-ops.note`. | `Show`, `show.blade.php`, `Jobform`, `ReturnD5`, `x-ops.note`, `_ops.scss`, ~70 views; `MaintenanceAndScreensTest`, `ActivityPlacementTest` |
| 2026-12-14 | **Categoria e subcategoria do RI pelo catálogo** (Categorias e motivos, `categories`/`subcategories`): todo pedido escolhe categoria → subcategoria (`<x-ri.category-picker>` + trait `PicksInternalReturnCategory`) — Engenharia, Responsável (3 telas), Contratação (espera e devolução), contestação da parceira e Medição; Órgão externo e Encerramento já usavam. O módulo classifica pelo `RiCategoryCatalog::resolve` (motivo antigo em texto vira a subcategoria correspondente). Telas (Detalhe, Meus RIs, Pool, fila do despacho) e Excel (fila e Painel) mostram as duas. **Backfill** `2026_12_14_130000_backfill_internal_return_categories`: cria LIBERAÇÃO (LIBERAR EO, ANEXAR PDF E LIBERAR EO), VIABILIDADE (RESOLUÇÃO DE VIABILIDADE) e LEVANTAMENTO (REFAZER LEVANTAMENTO) e liga ~16 mil RIs antigos pelo texto (mantido em `category`: a conclusão da D5 no Desenho/Publicação sai de `RiCategoryCatalog::legacyMotive`). Ficam sem categoria só os RIs que nunca tiveram motivo. | `RiCategoryCatalog`, `PicksInternalReturnCategory`, `x-ri.category-picker`, `InternalReturnView::categoryLabel()`; `CategoryTest` |
| 2026-12-14 | **Detalhe do RI vira modal grande e global** (pedido do usuário: a navegação ia para outra página e a volta caía em outra tela): `InternalReturns\Show` mora nos layouts `padrao`/`company` (como o modal de prioridade) e abre pelo **selo do RI** em qualquer tela (`$emitTo('internal-returns.show', 'openRi', id)`), sem trocar de endereço; o link antigo `/retorno-interno/{id}` (avisos) redireciona para Meus RIs com `?ri=` e o modal já aberto. Uma chamada só por linha: na Desenho o selo RI da nota abre o modal (o chip "RI #" saiu); Pool sem item "Abrir o RI"; Meus RIs com *Resolver* (vai à pilha da atividade) só para o executor. Layout do modal: faixa de resumo → Pedido (categoria/subcategoria, texto, quem pediu → quem executa) → Conversa/Histórico (`ops-segmented`) com a caixa de mensagem; ações do papel em `ops-actions` no rodapé, e a ação escolhida abre no próprio modal. Estilo em `resources/sass/ops/_ri-detail.scss` (prefixo `rid-`: classe `ri-*` herda a fonte do Remix Icon). Meus RIs também passou a contar e mostrar o executor dos RIs legados na pilha. | `Show`, `show.blade.php`, `_ri-detail.scss`, `layouts/padrao|company`, `x-ops.ri-stopped`, `Mine`, `Pool`, `ReturnD5`, `ReclaimInfo`; `MaintenanceAndScreensTest`, `ActivityPlacementTest` |
| 2026-12-14 | **Listas de RI iguais em toda atividade e configurador "atividade → para quem devolve"** (pedido do usuário). Meus RIs de Desenho, Levantamento e Fiscalização: mesmas colunas da atividade, selo `<x-ops.ri-note>` (azul 1º ciclo, verde 2º) abre o modal, sem *Devolver*; a Fiscalização de RI não pergunta D5 (`Jobform::$isRi`). Só corrige RI a atividade com a lista no padrão (`config('internal_returns.activity_lists')`): `receives()` exige a lista e `saveDestination` recusa ligar as outras. A origem sem destino possível (`hasTargets`) não tem "RIs solicitados" nem fila no despacho. (O configurador em duas tabelas e o `dispatch_control` desta etapa foram substituídos no dia seguinte, ver abaixo.) Backfill de categorias só cria no catálogo o motivo que algum RI antigo usa. | `InternalReturnSettings` (`activityList`, `hasTargets`, `dispatchControls`, `dispatchSeesQueue`), `InternalReturnService::request`, `InternalReturnRules`, `x-ops.ri-note`, `Supervision\Main`/`Jobform`, `DispatchNav`, `ReturnD5`; `ActivityPlacementTest` |
| 2026-12-15 | **Configurador numa lista só, em poucos cliques** (pedido do usuário): *Adicionar atividade* → *Devolve para quem?* (um ou mais serviços, em selos) e o interruptor **Serviço**; tudo grava no clique (`addTarget`, `removeTarget`, `removeOrigin`, `setServiceControl`). Escolher um destino já liga o RI nele (Meus RIs + fila do despacho); quem deixa de receber de todos desliga, mas os menus ficam enquanto houver RI em aberto (`receives()` = `accepts()` ou RI aberto). O **despacho controla sempre**; saiu a opção "só quem pediu". O interruptor liga "RIs solicitados" no serviço. Antes de cada mudança `pinRoutes` grava as rotas das origens que valiam "qualquer um", para uma não mudar por causa da outra. Atividade precisa de ao menos um destino; para parar, *Tirar do RI* (voltar começa do zero). Os prazos são opcionais, no menu "⋮". **Saíram os "tipos de solicitação" por destino** (tela, pedido da Medição e validação): o motivo do RI é só a categoria → subcategoria do catálogo; a tabela `internal_return_request_types` fica sem uso. | `InternalReturnSettings`, `InternalReturnRules`, `internal-return-rules.blade.php`; `SettingsTest`, `ActivityPlacementTest` |
| 2026-12-15 | **Toda atividade pede e recebe RI, ligada só no configurador.** Origem comum `Services\Production\ActivityInternalReturnOrigin` (chaves `activity_<pasta>`, desligadas por padrão; a Medição herda dela com a chave `payment`): pausa a produção de quem pede e a devolve à pilha. Modal único **Abrir RI** (`internal-returns.request`, global) e `<x-ri.row-actions>` nas listas, no lugar do modal próprio da Medição. Recebem RI pela própria lista: Análise, Pré-análise, Análise (inc), Cadastro, Fluxo reverso e Comissionamento (além de Desenho, Levantamento e Fiscalização); Publicação, Medição, Entidade externa, Contratação e Encerramento usam a mesma lista com o formulário `Services\InternalReturn\Form`. Um RI não pede outro RI e a atividade não devolve para ela mesma. |
| 2026-12-15 | **Categoria por atividade** (`category_service`, marcada no catálogo em *Vale para*; nenhuma = todas): só aparecem as da atividade que recebe, e o módulo recusa as outras (erro 415). A mesma subcategoria não se repete em outra categoria. **Conclusões** de todas as atividades no catálogo (docs/admin/CATALOGOS.md). |
| 2026-12-10 | **Medição → Fiscalização, Pool do RI e rastreabilidade** (§8): produção da Medição pausada pelo RI (conta como parada, motivo no status); pool do despacho (todos) e do usuário (os dele); efeitos da origem no histórico e aba Eventos no Excel | — |
| 2026-12-10 | **Fase 6 iniciada** (§8): relatórios e modal das pilhas pelo módulo; decisões sobre `d5` (veículo do RI) e `completed` (= entregue) | Migrar os leitores restantes conforme forem tocados (catraca) |
| 2026-12-10 | **Fases 4 e 5 feitas** (§8): rotina e agendamento, Meus RIs, Detalhe com chat, Painel + Excel, HOME e topbar | Fase 6: leitores antigos para o `InternalReturnQuery` |
| 2026-12-10 | **Fase 3 feita** (§8): aprovação tácita, Contratação (pedido, espera, aceite, devolução, remoção), contestação da parceira; `Main_bkp` removido; guarda sem distinção de maiúsculas; criação de RI fora do módulo = 0; testes das origens | Fase 4: tick (estouro, aceite tácito, executor excluído, lembrete), HOME e topbar |
| 2026-12-10 | **Fase 2 feita e Fase 3 parcial** (§8): núcleo, despacho do RI transparente, entrega pelos formulários, fila do RI no módulo; origens Encerramento, Órgão externo, Engenharia/Responsável/Análise de Projeto. Guarda: criação fora do módulo de 15 para 5 arquivos. Comparado com a develop: nenhuma falha nova (o teste de menu `os menus de atividade…` falha só na suíte inteira, por ordem) | Terminar a Fase 3 (aprovação tácita e Contratação) |
| 2026-12-10 | **Fase 1 feita** (§8): migrations aditivas + backfill, configuração e tela, catálogo de erros 400–499; 8 testes de Feature + guarda | Fase 2: núcleo, despacho do RI, destino |
| 2026-12-10 | **Fase 0 feita** (§8): enums, matriz estado × ação, contratos, DTOs, registro de origens, provider, guarda com base legada; 48 testes verdes; Pint. Branch atualizada com a develop (ff). Falhas de Feature no ambiente: banco `sicode_teste` compartilhado sem a tabela `migrations` (não relacionado) | Fase 1: migrations aditivas, tabelas de eventos/produções/configuração, backfill `legacy`, tela de configuração |
| 2026-12-10 | **Respostas 19 e 17:** origem = quem pediu e onde pediu (índice único Nota × atividade de origem × solicitante × destino); pedido repetido complementa o RI aberto, registrado, e reabre o prazo se já iniciado (§3.1–§3.4, §6.2, §6.3) | Aprovar a Fase 0 |
| 2026-12-10 | **Arquitetura revista (§3–§5):** vocabulário, estados (com `UNATTENDED` e aceite tácito), dados (prazo congelado, quem está e desde quando, produção por ciclo, configuração), contratos (`InternalReturns`, `InternalReturnQuery`, `InternalReturnOrigin` por origem), despacho automático, tela de configuração, telas, Encerramento como origem; fases e riscos refeitos. Achado no código: o `DispatchWorkflowService` recusa despacho com atividade aberta na Nota × serviço (o RI de hoje escapa criando a `Production` direto) → caminho `dispatchInternalReturn` | Responder 19 e 17; depois aprovar a Fase 0 |
| 2026-12-10 | Respondidas 23 (prazo de validação na config. da atividade), 24 (conflito: despachante define destino ou cancela uma), 25 (sobe aos despachantes da atividade do solicitante como "retorno sem ação"); requisito 26 de visão de tempo por etapa. **Estudo de regras concluído**; proposta da 24 aceita (2º RI ativo da mesma Nota/atividade vai ao despachante como "possível conflito") | Revisar §3 (arquitetura) com todas as decisões; depois Fase 0 |
| 2026-12-10 | Respondidas 3, 8, 9, 10, 12, 13, 14, 15, 18 e estouro (selo vermelho + registro). Aceite tácito em 2 dias (exceto Contratação). Novas 23–25 | Responder 23–25; depois revisar §3 com todas as decisões |
| 2026-12-10 | Local da tela aceito; 20 (janela configurável por atividade, qualquer movimento), 21 (último usuário com contato com a Nota/OV na atividade), 22 (entra no controle do despacho normalmente) | Responder 3, 8–10, 12–15, 18 e estouro do prazo |
| 2026-12-10 | Despacho automático para o usuário da última movimentação, se ativo (não excluído + atividade recente na atividade); senão fila do despachante. Tela de configuração: origens habilitadas, matriz origem × destino, tipos, prazos (§6.4; decisão 6 revista; 18 parcial; novas 20–22) | Responder 3, 8–10, 12–15, 18–22 |
| 2026-12-02 | **Revisão:** um RI por pedido; vários RIs da mesma Nota na atividade se de origens diferentes; nunca dois da mesma origem no mesmo serviço (§6.3 reescrito; 2, 11, 16, 17 atualizadas; novas 18 e 19) | Responder 3, 8–10, 12–15, 18, 19 |
| 2026-12-02 | Decisão 11: origens diferentes nunca são bloqueadas; proposta RI (trabalho, único por Nota × atividade) × solicitações (uma por origem) em §6.3; perguntas 16 e 17 | Confirmar §6.3; responder 3, 8–10, 12–17 |
| 2026-12-01 | Usuário descreveu o fluxo: decisões 1, 2, 4, 5, 6 e 7 registradas (§6), fluxo e máquina de estados (§6.1), novas perguntas 8–15 (§6.2). Ainda fase de estudo | Responder 3 e 8–15; depois revisar §3 (estados, tipos de solicitação configuráveis, chat, regra de executor ativo) |
| 2026-11-30 | Estudo: leitura dos requisitos e do RI do Encerramento; levantamento do RI atual no código (criação, execução, conclusão, leitura); proposta do módulo (§1–§5, §8). Usuário confirmou que estamos em **fase de estudo** para rever todo o processo; nada implementado | Responder as decisões de §6 e então revisar o plano; só depois abrir a Fase 0 |

## 8. Guarda de arquitetura e o que a Fase 0 entregou

**Código (2026-12-10):**

| Onde | O quê |
|---|---|
| `app/Enum/InternalReturnStatus.php` | Estados (§3.2), `isActive()` (ocupa a chave única), `reachable()`/`canTransitionTo()` derivados da matriz |
| `app/Enum/InternalReturnAction.php` | **Matriz estado × ação**: `sources()`, `targets()`, `allowedFrom()`, `event()` (toda ação grava um evento próprio), `isSystem()` |
| `app/Enum/InternalReturnEvent.php`, `InternalReturnClosureMode.php`, `InternalReturnCancelledAs.php` | Eventos do histórico, modos de encerramento, quem cancelou |
| `app/Services/InternalReturn/Contracts/` | `InternalReturns` (escrita), `InternalReturnQuery` (leitura, devolve DTOs, nunca o model), `InternalReturnOrigin` (cada origem implementa no módulo dela) |
| `app/Services/InternalReturn/Data/` | `RequestData`, `ComplementData`, `DeliveryData`, `InternalReturnRef`, `InternalReturnFilters`, `InternalReturnView`, `InternalReturnEventView`, `InternalReturnMessageView`, `InternalReturnCounts`, `InternalReturnAging` |
| `app/Services/InternalReturn/Support/InternalReturnOrigins.php` | Registro das origens do código (chave estável `^[a-z][a-z0-9_]{1,39}$`, sem duplicata) |
| `app/Services/InternalReturn/InternalReturnServiceProvider.php` | Registrado em `config/app.php`; `ORIGINS` vazio até a Fase 3. Implementações dos contratos entram na Fase 2 |
| `tests/Support/InternalReturnArchitectureScanner.php` + `tests/Unit/InternalReturn/` | Guarda, matriz e contratos (48 testes) |

**Decisões técnicas da Fase 0:**
- Enums em `app/Enum/` (convenção do projeto); valores de estado em maiúsculas, de evento em minúsculas, como no §3.3.
- `deliver` vale a partir de `ASSIGNED` (os formulários de hoje concluem sem "iniciar"); `cancel` e `complement` só com o RI no
  destino; chat em qualquer estado ativo; `returnForFix` leva a `ASSIGNED` ou `REQUESTED` (sem executor ativo).
- "Ativo" para a chave única = qualquer estado não final (inclui `DELIVERED` e `UNATTENDED`).
- O contrato de escrita tem exatamente um método por ação humana; o teste garante isso.
- Sem `ErrorCode` (ainda não está na develop): `InternalReturnException` com mensagem PT-BR.

**Fase 1 (2026-12-10):**
- Migrations `2026_12_10_200000` (colunas em `reclaims` + `request_message` + `active_slot` e índices), `200100` (`internal_return_events`,
  só inserção, recusa update/delete no model; `internal_return_productions`; `internal_return_messages` para chat, pedido, complemento,
  entrega e devolução, com anexos pelo morph `fileable`) e `200200` (configuração). Backfill no banco de dev: 16.595 RIs → 33.111
  eventos `legacy` e 16.581 produções de ciclo 1.
- Configuração em quatro tabelas: `internal_return_origin_settings` (por `origin_key`: liga, prazo de validação ou nulo = sem prazo),
  `internal_return_destination_settings` (por serviço: recebe RI, prazo, úteis/corridos, janela de executor ativo; semeada com os serviços
  `canReturn`, 2 dias úteis, 21 dias), `internal_return_routes` (origem × serviço) e `internal_return_request_types` (por serviço; nunca
  apagado, só desativado). Auditoria pelo `AuditObserver` + `updated_by`.
- `Support\InternalReturnSettings` (scoped) é a única porta de leitura e gravação da configuração. Tela: Administração → Configurações →
  Retorno interno (`Config\System\InternalReturnRules`, rota `config.internal_return_rules`).
- Erros: faixa **400–499** no `ErrorCode` e no `docs/ERROS.md` (401–414, 499) e 911 para não previsto; `InternalReturnException` estende `CodedException`.
- IDs de usuário são UUID (`users.id`): DTOs e colunas usam string.

**Fase 2 (2026-12-10):**
- `InternalReturnService` (escrita, única porta) e `InternalReturnQueryService` (leitura), ligados aos contratos no provider.
  `InternalReturnNotifier` (após o commit, sem o autor, dedupe), `Support\ExecutorResolver` (candidato = dono da última produção da Nota
  no destino; ativo = não excluído + movimento na janela), `Support\InternalReturnDeadlines` (BusinessCalendar; vence no fim do dia).
- `DispatchWorkflowService::dispatchInternalReturn` cria o veículo (produção `d5`, ainda lida pelos formulários) e a regra "já existe
  atividade aberta" e o `Design\BlockEvaluator` passaram a **ignorar a produção de RI** (RI transparente).
- Formulários do destino (Desenho, Levantamento, Publicação) e a Qualidade entregam por `InternalReturns::deliverForProduction` (idempotente).
  RI legado entregue continua marcando as viabilidades como "Concluído RI" (13), dentro do módulo.
- Fila/controle do despacho do RI (`Dispatchs\ReturnD5`, `RiattUser`, `RichangeUser`, `ReturnInMass`) lê pelo `InternalReturnQuery::dispatchList`
  e age por `assign`/`transfer`/`cancel`; marcas de conflito, executor excluído e ciclo, prazo na linha, ação "Cancelar" com motivo.
  A consulta e o apresentador foram para `App\Services\InternalReturn\Read`.
- Comando `sicode:reclaims:close-completed-productions` fica só para RI legado (sai na Fase 6).
- Padrão **permissivo** sem configuração gravada (origem ligada, destino recebe, origem sem rotas pede a qualquer destino ligado); as
  migrations gravam o retrato de hoje e restringir é decisão do administrador.

**Fase 3 (2026-12-10):** origens registradas em `config/internal_returns.php` (o módulo não conhece as origens).
- **Encerramento** (`Closure\ClosureInternalReturnOrigin`): trava até encerrar/cancelar; contrato revisto em `docs/encerramento/CONTRATO_RI_ENCERRAMENTO.md`.
- **Órgão externo** (`ExternalOrgan\ExternalOrganInternalReturnOrigin`): `InterReturn`/`Protocols` pedem (executor indicado = preferido);
  `ConfirmWorkReturn` aprova = validar, rejeita = devolver para correção; encerrado conclui o vínculo `external_reclaim`.
- **Engenharia, Responsável, Análise de Projeto** (`Viability\InternalReturn\*`): ajudante `ViabilityInternalReturn` (vínculo e status
  11 "Criado RI" / 12 "Em resolução RI"; entregue → 13). `Engineers|Responsible\Actions\{ReturnInternResponse, ViabRespResponsible}`,
  `Responsible\Actions\RejectProject` (pedido e cancelamento), `Engineer\Actions\Approveaction`, `ProjectValidationActions` (ANEXAR PDF).
- Configuração semeada: `2026_12_10_200300` (Encerramento → Desenho) e `200400` (demais origens com as rotas de `canReturn`; Contratação sem prazo).
- **Aprovação tácita** (`TacitInApproval`, `TacitToApproval`) e `ProjectValidationActions`: "ANEXAR PDF" por uma regra só,
  `ViabilityInternalReturn::askProjectPdf` (origem Análise de Projeto; pedido recusado não interrompe a tarefa, vai para o log).
- **Contratação** (`Hiring\HiringInternalReturnOrigin`, sem prazo de validação): espera `GoWaiting` → `HiringReturnService::open`;
  `Waitinghiring` (enviar para a viabilidade) = validar; `Waiting` devolver e atualizar pedido = Detalhe do RI, cancelar = cancelar pela
  origem (entregue: encerra). **Contestação da parceira** (`Hiring\PartnerReplyInternalReturnOrigin`): `Responserpartners`.
- `Construction\Hiring\Main_bkp.php` (cópia sem uso, criava RI) removido.
- Guarda: a regra `create` passou a ignorar maiúsculas no nome do método (o `GoWaiting` criava com `Reclaim::Create` e escapava).
  **Criação de RI fora do módulo: 0.** Contato com RI fora do módulo: 223 ocorrências em 62 arquivos (leitores: Fase 6).
- Legado: `ClosureReclaimObserver` e `closure:sync-internal-returns` ficam só para os RIs do Encerramento abertos antes do módulo.

**Fases 4 e 5 (2026-12-10):**
- `internal-returns:tick` (a cada 15 min): executor excluído → fila; estouro → evento `breached` + aviso ao executor (uma vez);
  validação vencida → aceite tácito (ou retorno sem ação, avisando os despachantes da origem). `--remind` (dias úteis, 08:00): um aviso
  por executor com RI aberto e por solicitante com RI a validar, evento `reminded` uma vez por dia. Lógica em `InternalReturnMaintenance`.
- Telas (`/retorno-interno`, `InternalReturnsController`): **Meus RIs** (`InternalReturns\Mine`: para resolver, meus pedidos, retornos sem
  ação), **Detalhe** (`InternalReturns\Show`: pedido, situação, conversa com anexos e conversas anteriores da Nota × atividade, histórico;
  ações conforme o papel: iniciar, entregar, validar, devolver, complementar, encaminhar, cancelar), **Painel do RI**
  (`InternalReturns\Panel`, gerência/admin; números do `InternalReturnAnalytics`, Excel pelo `ExportInternalReturnPanelJob`).
- HOME: bloco "Retorno interno · prioridade" no topo do Meu painel quando há RI com o usuário. Topbar: Ocorrências → Retorno interno
  (Meus RIs com contador `internal_returns`, Painel do RI). Na fila do despacho, a categoria abre o Detalhe.

**Fase 6 (2026-12-10, em andamento pela catraca):**
- Feito: os relatórios de RI (`Reports\OpenReturnInterns`, detalhe `LoadsReturnInternDetails`), a fila do despacho e o espelho no SQL Server
  rotulam a origem pelo módulo (`origin_key`) e não mais só pelos vínculos antigos (o RI do Encerramento aparecia como "não identificada").
  O modal "Ver Retorno Interno" das pilhas do despacho (`Dispatchs\Common\ReclaimInfo`) abre o **Detalhe do RI** quando o RI é do módulo, e
  o comentário vira mensagem da conversa do módulo; o modal segue só para o legado.
- Decisão: **`productions.d5` continua sendo a marca do veículo do RI** (só o módulo grava, pela guarda `d5_production`; a D5 de sustentação usa
  `dfive`). A identidade oficial é `internal_return_productions`/`reclaims.production_id` (`isInternalReturnProduction`, `excludeInternalReturns`).
- Decisão: `reclaims.completed` = **entregue** (compatibilidade, decisão 10). Por isso os leitores que medem "RI pendente com o destino"
  (`HiringStatus\Rules\*`, Wall, `ProductionWallDataService`, contadores `CountReturn`) continuam corretos sem mudança.
- Falta (gradual): 223 leituras em 62 arquivos fora do módulo, a maioria relações das próprias origens nos models (`External::Reclaims`,
  `Viability::Reclaims`…), relatórios e contadores. A lista só desce; cada leitor migrado ao `InternalReturnQuery` baixa o número.

**Origem Medição → Fiscalização (2026-12-10, pedido do usuário):** `Payment\PaymentInternalReturnOrigin` (`payment`).
- O usuário da Medição abre o RI pela pilha dele (botão "Abrir RI", modal único `internal-returns.request`; o destino vem do configurador). Vai ao
  último fiscal da Nota, se ativo, ou à fila do despacho da Fiscalização.
- **A própria produção da Medição fica em espera, não em resolução:** é pausada pelo mecanismo de hoje (status 4 + `notetimelines` com o
  motivo "Aguardando RI #N da Fiscalização: …"), então o tempo conta como parada e o modal de status mostra o motivo. Enquanto o RI está
  aberto, "Iniciar" e "Devolver" somem da linha (marca "Pausada · aguardando RI" / "RI entregue: validar", com link ao Detalhe).
- A Medição valida (2 dias úteis, aceite tácito). Encerrado ou cancelado o RI, a pausa é fechada como no "Iniciar" (`return_stop`,
  `stopped` somado) e a produção volta à pilha (status 2). Atividade já pausada à mão precisa ser retomada antes de pedir o RI.
- Configuração semeada em `2026_12_10_200500` (origem ligada, rota só para a Fiscalização).

**Pool do RI (2026-12-10, pedido do usuário):** `InternalReturns\Pool`, lista de controle. `/retorno-interno/pool/despacho` = todos os RIs
abertos (quem despacha, gerência, admin); `/retorno-interno/pool` = só os do usuário (pediu, está com ele ou executa). Cartões por etapa
servem de filtro, prazo estourado, origem, destino, busca; estourados e parados há mais tempo primeiro; menu da linha abre o RI ou a fila
do despacho do destino. Topbar: Ocorrências → Retorno interno → Meu pool / Pool do despacho.

**Rastreabilidade para análise (2026-12-10, pedido do usuário):** tudo o que acontece com o RI vira evento em `internal_return_events`
(só inserção), inclusive o que a origem faz no domínio dela por causa do RI: `InternalReturns::recordOriginEffect` grava `origin_effect`
com dados (ex.: Medição `production_paused` / `production_resumed` com `seconds`). O Painel soma o tempo em que a origem ficou parada
esperando RI; o Excel do painel traz a aba **Eventos** (histórico completo do período, dado bruto) além de Resumo, etapas, destino,
origem, executores e RIs. Configuração: auditoria (`AuditObserver`).

**Guarda** (`ArchitectureGuardTest`): varre `app/` sem comentários (`token_get_all`) e conta por arquivo:

| Regra | O que conta | Base em 2026-12-10 |
|---|---|---|
| `create` | `Reclaim::create`/`new Reclaim`/`->reclaims()->create`/insert cru | 15 arquivos, 24 ocorrências |
| `d5_production` | `'d5' => true` (produção marcada como RI) | 16 arquivos, 19 |
| `touch` | Qualquer contato com RI: `Reclaim`, `->reclaim(s)`, tabela `reclaims` (fora `app/Models/Reclaim.php`) | 83 arquivos, 344 |
| `dispatch_ri` | `dispatchInternalReturn(` fora do módulo (e do `DispatchWorkflowService`) | 0 |
| `module_ui`, `module_origin` | Dentro do módulo: `App\Http`/Livewire, models e services das origens | 0 (sempre) |

A base fica em `tests/Unit/InternalReturn/legacy_baseline.php` e **só desce**: arquivo novo ou contagem maior quebra; contagem menor
também quebra até alguém baixar o número (catraca). Achado: a develop moveu a criação do RI do `ApprovalList` para
`App\Services\ProjectValidation\ProjectValidationActions` (15º ponto de criação, entra na Fase 3 junto com Engenharia/Responsável).
