# Prazos de processo (vencimento por etapa, auditável)

Especificação da solução para gravar e acompanhar o prazo de cada etapa (Fiscalização, Medição/Pagamento e as atividades da OV), saber
quem transgrediu ou recebeu já transgredido e reproduzir qualquer vencimento depois. Decisões tomadas com o negócio em 12/11/2026.
Situação: **especificação aprovada, implementação não iniciada.**

## 1. Princípios

- **O prazo é congelado no início da etapa.** O vencimento é calculado uma vez, com a regra e o calendário daquele momento, e gravado.
  Mudar parâmetro ou feriado depois não reescreve o que já existe; só vale para etapas novas (recálculo só por comando explícito, com evento).
- **Tudo que muda o prazo vira evento.** Atribuição, transferência, pausa (expurgo), vencimento, conclusão e recálculo são linhas
  só-inserção (`process_deadline_events`), com quem fez, quando e por quê.
- **Uma regra para todas as telas.** Despacho, Accompany, Medição, relatório Pós-obra e Excel leem o mesmo registro; nenhuma tela
  recalcula prazo por conta própria.
- **Parâmetros por região.** Cada deployment (ES, SP) tem os seus, em `system_settings` (já versionado em `system_setting_versions`
  com autor), editados na tela de parâmetros.

## 2. Parâmetros (tela de parâmetros, por região)

| Etapa | Começa | Termina | Dias | Observação |
|---|---|---|---|---|
| Despacho Fiscal | Data do informe (ou da ADS, conforme "Início da contagem") | Despacho da Fiscalização | 2 | Prazo do despachante; preso ao informe (não há produção ainda) |
| Fiscalização | Despacho da Fiscalização | Conclusão da Fiscalização | 3 | |
| Medição/Pagamento | Despacho da Medição | Conclusão da Medição | 3 | Vale para a lista de Medição e o Accompany |
| Análise (OV) | `notes.dt_created` | Conclusão da produção de Análise | 2 | Só OV |
| Levantamento (OV) | `notes.dt_created` | Conclusão da produção de Levantamento | 8 | Só OV |
| Desenho/orçamento (OV) | `notes.dt_created` | Fechamento do Desenho (abaixo) | Até o vencimento da OV | Só OV; usa o `dt_vencimento` |

- Flag **Dias úteis**: ligada = dias úteis (sem sábado, domingo e feriado do estado); desligada = corridos. Os valores acima são os
  atuais; SP e ES podem diferir.
- As atividades da OV contam todas a partir da criação da OV: são marcos acumulados (Análise até o 2º dia, Levantamento até o 8º,
  Desenho até o vencimento regulatório).
- Informe Final segue o prazo; Parcial e D5 só são acompanhados (`applies = false`), como no relatório Pós-obra.

## 3. Prazo regulatório da OV

- **Vencimento = `notes.dt_vencimento`** (do SAP). Não é recalculado.
- **Conferência:** ao lado, gravamos `dt_created + 30 + dias expurgados`. Se divergir do `dt_vencimento`, a linha fica marcada como
  divergente (histórico incompleto ou expurgo diferente do SAP). É a auditoria do número que vem de fora.
- **Expurgo** (`historic_notes`): todo evento com `considerar_prazo = 'Expurgar'` pausa o relógio. Dias expurgados = de `dt_stats`
  desse evento até o `dt_stats` do status seguinte da OV, ou até hoje se ela ainda estiver nele. Contagem em dias.
- O expurgo também estende o prazo das atividades da OV (Análise, Levantamento) que estiverem abertas no período: vencimento da
  atividade = início + dias da atividade + dias expurgados dentro da janela dela. Cada pausa gera os eventos `paused`/`resumed` com o id
  do `historic_notes` de origem.
- **Fechamento do Desenho:** produção de Desenho concluída **e** o SAP registrou o status seguinte ao 28. As duas datas são gravadas;
  a que vale para o prazo é a mais tardia (só ali as duas condições estão cumpridas).

## 4. Calendário

- Sai de Engenharia → ADS → Calendário e vai para **Administração → Configurações → Calendário de feriados**.
- Feriados da importação (API) e manuais (municipal, ponto facultativo), por estado, com quem incluiu/removeu (exclusão lógica).
- Uma classe só para contar: `App\Services\Calendar\BusinessCalendar` (`dueAt`, `between`, `elapsedSince`). O
  `MeasurementDeadlinePolicy` e o relatório Pós-obra passam a usá-la (hoje têm cópias da contagem).

## 5. Modelo de dados

`process_deadlines` (uma linha por etapa e sujeito):

| Coluna | Para quê |
|---|---|
| `stage` | `fiscal_dispatch`, `fiscalization`, `measurement`, `ov_analysis`, `ov_survey`, `ov_design`, `ov_regulatory` |
| `note_id`, `work_report_id`, `partial_id`, `production_id` | Sujeito do prazo (Despacho Fiscal = informe; atividades = produção; regulatório = nota) |
| `started_at`, `days`, `business_days`, `paused_days`, `due_at` | Início, regra aplicada e vencimento (congelados; `due_at` só anda com pausa, por evento) |
| `rule_version_id` | Versão dos parâmetros usada (`system_setting_versions`) |
| `external_due_at`, `diverges` | Só no regulatório: `dt_vencimento` do SAP e a marca de divergência |
| `applies` | Se conta como prazo (Final) ou só acompanhamento (Parcial/D5) |
| `finished_at`, `breached_at`, `status` | `open`, `met`, `breached`, `interrupted` |

`process_deadline_events` (só inserção): `process_deadline_id`, `event` (`created`, `assigned`, `transferred`, `paused`, `resumed`,
`breached`, `finished`, `recalculated`, `interrupted`), `holder_user_id` (com quem estava), `actor_id` (quem fez), `breached_on_receipt`
(recebeu já vencido), `source` (ex.: id do `historic_notes`), `payload`, `created_at`.

`productions.due_at`: cópia do vencimento da etapa da produção, só para a lista ordenar, colorir e filtrar sem cálculo por linha. Um
teste garante que não diverge de `process_deadlines`.

## 6. Onde os eventos nascem

- `DispatchWorkflowService` (despacho, atribuição, pilha, transferência, remoção), na mesma transação da operação.
- Conclusão de Fiscalização e Medição fecha o prazo; conclusão do Desenho + status pós-28 fecha o da OV.
- Sincronização do histórico de status (`OvStatusHistoryService`) gera pausas e retomadas.
- Comando agendado marca os vencidos (`breached_at`) e grava quem estava com a etapa naquele instante.

## 7. Telas

| Tela | Prazo mostrado |
|---|---|
| Fiscalização · Despacho | Despacho Fiscal |
| Fiscalização · Accompany | Fiscalização |
| Medição/Pagamento · Lista e Accompany | Medição |
| Análise, Levantamento, Desenho (OV) | Da atividade, com o regulatório da OV |

Selo no padrão do Desenho: vencimento em cima, dias embaixo; atalho "Vencendo · Vencidos". O relatório Pós-obra e o Prazo de Projetos
leem os prazos gravados.

## 8. Retrofill

Comando que cria o prazo das etapas em aberto com a regra atual, marcando `retroactive`, para não parecer estouro com regra de hoje.
Histórico concluído é opcional e só referência.

## 9. Ordem de implementação

1. Parâmetros (dias, flag Dias úteis, atividades da OV) e calendário em Administração.
2. Tabelas, eventos no `DispatchWorkflowService`, comando de vencidos e `productions.due_at`.
3. Selos em Fiscalização e Medição; relatório Pós-obra lendo os prazos gravados.
4. Atividades da OV: expurgo pelo `historic_notes`, conferência com o `dt_vencimento`, fechamento do Desenho.
5. Retrofill.

## 10. Em aberto

- Medição tem hoje três regras (`payment.measurement_deadline` = 8 úteis no Accompany/lista, 15 corridos no Controle em ES; 3 úteis no
  Pós-obra). A proposta é ficar só com a da tela de parâmetros.
- Pausa da produção (`stopped`) não suspende o prazo (o prazo é da etapa); devolução/D5 abre prazo novo e fecha o anterior como
  `interrupted`; transferência mantém o vencimento. A confirmar.
