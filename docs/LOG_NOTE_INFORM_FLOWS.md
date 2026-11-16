# Log de fluxos de informe (`log_note_inform_flows_sync`)

Espelho no SQL Server (`sqlsrv2`, `dbo.log_note_inform_flows_sync`) do consolidado `note_inform_flows` (MySQL).
É a fonte da planilha gerencial de prazos: **retrato fiel do SICODE**. Coluna vazia quer dizer que o evento
não aconteceu (ou não foi registrado); nenhuma data é preenchida com outra parecida.

- Geração: `sicode:sync-note-inform-flows` (MySQL) → `sicode:sync-log-note-inform-flows` (SQL Server).
- Criação da tabela: `docs/sql/log_note_inform_flows_sync_recreate.sql` (ordem das colunas e passos de carga).
- **Compatibilidade com a planilha:** coluna nova pode entrar; nenhuma coluna sai nem muda de nome.

## Unidade: o fluxo (uma linha)

Cada informe abre as próprias etapas (Publicação, Fiscalização, Medição), independente dos outros informes.

| Origem | `flow_key` | Escopo |
|---|---|---|
| Informe final, escopo geral (OV 200; Nota 150/170/180/190) | `work_report:{id}` | Geral |
| Informe final BTZero, Rede (150, 170, 190) | `work_report:{id}:network` | Rede |
| Informe final BTZero, Ligação (180, 193) | `work_report:{id}:connection` | Ligação |
| Informe parcial | `partial:{id}` | o da Parcial (`partials.scope`) |

Rede e Ligação são **fluxos paralelos**: um informe de Ligação não encerra o ciclo de um informe de Rede da
mesma nota. O ciclo de um escopo termina no próximo informe da nota que cobre o mesmo escopo (o Geral cobre os dois).

## Origem de cada coluna

As etapas vêm das productions **ligadas ao próprio fluxo**:
- final: `work_report_flow_productions` (vínculo atual, do escopo); só o escopo geral sem vínculo cai na inferência legada pela nota;
- parcial: `productionables` (Parcial) ou `measurement_production_contexts.partial_id`; production de Parcial antiga sem vínculo vai para a Parcial da nota entregue por último antes do despacho dela.

Com mais de uma production na etapa, vale a mais recente (atribuição, ou despacho se ainda não atribuída).
A baixa SAP e a 0020 olham só as Ordens do fluxo (do escopo, no final; da Parcial, no parcial).

| Coluna | Final | Parcial |
|---|---|---|
| `note_type` | `notes.type_note` → Nota / OV | idem |
| `final_scope` | escopo do fluxo → Geral / Rede / Ligação | `partials.scope` |
| `final_scope_orders` | Ordens do escopo | Ordens da Parcial |
| `informed_at` | `work_reports.informed_at` | `partials.informed_at` (aprovação do engenheiro; antes dela, a entrega) |
| `source_created_at` | criação do informe | entrega da Parcial |
| `current_stage` | mesmo resolvedor e textos da tela (`WorkReportStatusResolver`); rejeitado = `Informe Rejeitado` | idem |
| `has_ads` / `ads_sent_at` | ADS do informe (tácita: data da entrega tácita) | aprovação do engenheiro (`allow` + `decision_at`) |
| `ads_amount` | valor da ADS | `partials.value` |
| `fiscalization_entered_at` | **despacho** (`productions.dispatch_at`) | idem |
| `fiscal_assigned_at` | **atribuição** (`productions.att_at`) | idem |
| `fiscal_user_name` / empresa | responsável da production | idem (sem production: `partials.supervision_id`) |
| `fiscalization_completed_at` | `productions.completed_at` | idem (sem production: `partials.supervision_at`) |
| `fiscalization_closed_in_sicode(_at)` | contabilizada (`confirmed` / `confirmed_at`) | idem (sem production: `partials.supervision`) |
| `fiscalization_closed_in_sap(_at)`, `baixa_fiscal_status` | 0030 CONF em todas as Ordens do fluxo; data = maior fimReal | idem |
| `measurement_entered_at` | **despacho** (`dispatch_at`) | idem |
| `measurement_assigned_at` | **atribuição** (`att_at`) | idem |
| `payment_user_name` / empresa | responsável da production de Medição | idem |
| `measurement_completed_at` | `completed_at` | idem (sem production: `partials.payment_at`) |
| `measurement_exited_at` | `confirmed_at` | idem (sem production: `payment_at` com `complete`) |
| `measurement_closed_in_sap(_at)`, `baixa_measurement_status` | 0050 nas Ordens do fluxo | idem |
| `op20_*` | 0020 da Ordem preferida do escopo (170/180/200 > 190/193 > 150) | idem, Ordens da Parcial |
| `final_cycle_started_at` / `_ended_at` | informe / próximo informe do mesmo escopo | vazio |
| `regulatory_deadline_applies` | 1 (0 se rejeitado) | 0 |
| `has_d5`, `five_note_*` | só a D5 que pertence ao informe (`five_notes.work_report_id`) | vazio |
| `d5_*` | dados das productions vinculadas a essa D5 (despacho, responsável, conclusão), fora as do 1º ciclo. **Não mexem em `current_stage`**: o fluxo termina na Medição do ciclo 1 (a Medição marcada D5, que é a solicitação, ou a Medição normal) | vazio |

## Histórico de regras (`resolver_payload.rule_version`)

- **Final v6 / Parcial v3 (2026-11-13)**
  - Entrada na etapa = despacho (antes era a atribuição nas duas colunas); `measurement_assigned_at` novo.
  - Ciclo, 0020 e baixa SAP por escopo (antes um informe de Ligação cortava o ciclo do de Rede da mesma nota).
  - Parcial lê as productions vinculadas: despacho, atribuição, responsável e situação da Medição deixam de ficar vazios até o fim do pagamento; baixa SAP 0030/0050 da Ordem da Parcial; `current_stage` em PT-BR, igual ao final (antes: `waiting_measurement_entry` etc.); `has_ads` só com aprovação; `informed_at` = data do informe da Parcial (aprovação).
  - Colunas novas: `note_type`, `final_scope`, `final_scope_orders`, `measurement_assigned_at`.
  - Medição aceita o serviço "Pagamento" (ES) ou "Medição" (SP).
  - D5 do informe volta a preencher `has_d5`/`five_note_*`/`d5_*` só como dado; com D5 sem Medição marcada D5, o ciclo 1 termina na Medição normal do informe.
