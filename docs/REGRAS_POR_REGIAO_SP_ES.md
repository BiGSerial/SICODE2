# Regras por região (SP × ES): prazos, datas e comportamento por serviço

> **Para quem é:** quem vai alterar prazos, datas, feriados, listas de despacho ou formulários.
> **Para que serve:** saber, antes de mexer, **o que muda entre SP e ES**, onde a regra mora e o que conferir depois.
> **Última auditoria:** 12/11/2026, sobre o código da `develop`. Para repetir a auditoria, veja a seção 10.

---

## 1. Como a região funciona

- **Cada região é um deployment e um banco próprios.** Não existe troca de região em tempo de execução. O que define a região é `SICODE_RULESET` no `.env` (`es` ou `sp`; padrão `es`), lido por `SicodeRules::ruleset()`.
- Por isso, **conteúdo administrável** (textos, toggles, cadastros) não precisa de coluna de região: o deployment já é a região. Só **comportamento** que difere entre regiões entra em `config/sicode.php`.
- O fuso é o mesmo nas duas regiões: `America/Sao_Paulo` (`config/app.php`).
- O armazenamento de arquivos também separa por região (`SICODE_STORAGE_PREFIX_ES/SP`, `SICODE_FILES_DISK_ES/SP`, resolvido por `StorageContextResolver`). Não faz parte dos prazos, mas segue a mesma lógica.

### 1.1 De onde vem cada regra (ordem de prioridade)

1. **`system_settings`**, chave `sicode.rules.{ruleset}.{caminho}` (por exemplo `sicode.rules.sp.payment.measurement_deadline.days`). Sobrescreve tudo. Alguns itens têm tela de edição (por exemplo `Config\System\AnalysisClosureRules`).
2. **`config/sicode.php`**, bloco `rules.{ruleset}`. Só se declara o que foge do padrão.
3. **Padrão no código** (`SicodeRules`), usado quando nada acima define o valor.

> ⚠ **Mudou o `config/sicode.php` e nada mudou na tela?** Confira se existe override em `system_settings` naquele deployment e rode `php artisan config:clear` (ou o deploy completo). O valor do banco ganha do arquivo.

> ⚠ Os **padrões do código** nem sempre coincidem com o que o arquivo declara para cada região (seção 7). Ao apagar uma linha do `config/sicode.php` "porque é igual ao padrão", confira o padrão em `SicodeRules` primeiro.

---

## 2. Prazos lado a lado

Todos os prazos abaixo são lidos por `SicodeRules`. "Úteis" = sem sábado, domingo e feriado (ver seção 4).

| Prazo | O que mede | ES | SP | Chave da regra |
|---|---|---|---|---|
| **Entrega da ADS** | Da conclusão informada do informe até a entrega da ADS | **3 dias úteis** | **3 dias corridos** | `ads.delivery_deadline.{days,business_days}` |
| **Publicação** | Da entrega do informe até publicar | 2 dias corridos | 2 dias corridos | `publication.deadline.{days,business_days}` |
| **Medição (Controle de Pagamento / dashboards)** | Do informe (ou da fiscalização da parcial) até medir | **15 dias corridos** | **8 dias úteis** | `payment.measurement_deadline.{days,business_days}` |
| **Acompanhamento de Pagamento, informe parcial** | Da aprovação do engenheiro (`partials.decision_at`) | **20 dias corridos** | **8 dias úteis** | `payment.accompany_deadline.partial.{days,business_days}` |
| **Acompanhamento de Pagamento, informe final** | Da entrega da ADS do informe | **20 dias corridos** | **8 dias úteis** | `payment.accompany_deadline.final.{days,business_days}` |
| **Processo de Medição, pós-obra** (relatório) | Etapas em dias úteis: despacho de fiscalização 2, fiscalização 3, medição 3, total 8 | igual | igual | `post_work_process.limits.*` (sem exceção declarada) |

Pontos de atenção:

- **Medição e Acompanhamento são dois parâmetros diferentes** (`measurement_deadline` e `accompany_deadline`). Hoje no ES valem 15 e 20 dias corridos: a Lista/Controle e o Acompanhamento **não mostram o mesmo prazo**. Ao mudar um, decida se o outro muda junto.
- **Como o prazo é contado** muda por serviço:

| Serviço | Dia 0 | Vence em | Classe |
|---|---|---|---|
| ADS | dia do informe | **23:59** do último dia | `Ads\AdsDeadlinePolicy::dueAt` |
| Publicação | dia da entrega do informe | **23:59** do último dia | `Publication\PublicationDeadlinePolicy::dueAt` |
| Medição | dia do informe | **início** do último dia (hora ignorada) | `Payment\MeasurementDeadlinePolicy::dueAt` |
| Acompanhamento | dia-base | dias inteiros, hora ignorada | `PaymentAccompanyRowPresenter::deadline` + `MeasurementDeadlinePolicy::dueAtIn` |

- **Cores/faixas** (vencido, vencendo, no prazo) ficam nas classes de cada tela. Mudar o prazo **não** muda a faixa: Medição usa `<0` vencido, `≤1` vencendo (`statusForRemainingDays`); Acompanhamento usa verde acima de 1 dia, âmbar de 1 a 0, vermelho vencido (`WARN_UNTIL = 1`); o dashboard de pilha usa âmbar até 4 dias (Pagamento), "vence hoje" (Publicação) e "hoje ou amanhã" (Fiscalização/ADS).

---

## 3. Mapa por serviço

Legenda: **Difere** = há regra regional; **Igual** = não há regra regional no código (nenhuma chamada a `SicodeRules` ou ao ruleset na lógica do serviço).

| Serviço (atividade) | Regra regional | O que difere | Onde está |
|---|---|---|---|
| **Levantamento** (despacho/serviço) | Difere | SP não exige DD para despachar (`dispatch.survey.requires_dd`: ES `true`, SP `false`) | `DdAssignmentService`, `DispatchContextResolver`, `Survey\Stack2` |
| **Fiscalização** (despacho/serviço) | Difere | DD (`dispatch.supervision.requires_dd`: ES `true`, SP `false`); prazo da ADS; operação 40 (ver Pagamento); separação BTZERO EP | `DdAssignmentService`, `SupervisionRepository`, `WorkReportSupervisionCandidateQuery` |
| **ADS / entrega da ADS** | Difere | Dias úteis (ES) × corridos (SP); feriado pelo UF da empresa | `AdsDeadlinePolicy`, `AdsSituationService`, `Partner\Main` |
| **Publicação** | Difere (só o fluxo) | Prazo **igual** (2 corridos). Difere o escopo final BTZERO EP em SP | `PublicationDeadlinePolicy`, `Publication\NoteFilter`, `PublishRepository` |
| **Pagamento / Medição** (despacho) | Difere | Prazo (15 corridos × 8 úteis); **SP ignora a operação 0040** depois da 0030 confirmada | `MeasurementDeadlinePolicy`, `WorkReportPaymentCandidateQuery` |
| **Acompanhamento de Pagamento** (serviços) | Difere | 20 corridos × 8 úteis | `PaymentAccompanyRowPresenter` |
| **Análise** e **Pré-análise** | Difere | Conclusões permitidas (status 21 no ES; status 3 e 4 no SP); "ambiente sem motivo" só no SP | `SicodeRules::analysisConclusionOptions`, `Analises\Forms\Analise` |
| **Informe de obra (parceira)** | Difere | Campos Sim/Não ocultos no SP; arquivos obrigatórios só no ES; bloqueio por status da nota só no ES; monitor de orçamento (PEP) só no ES | `Partner\Forms\Workreports`, `BlockEvaluator`, `PepBudgetWatchService` |
| **Fases da OV 27/28** (`ov_phase_durations`) | Difere | SP ordena os eventos pela **data**; ES pelo `id_num` | `Notes\OvPhaseDurationService` |
| **Relatório Processo de Medição (pós-obra)** | Parametrizável | Limites e rótulo por região, **sem exceção declarada hoje** | `PostWorkProcessReportService` |
| **Dashboard de pilha** (Pagamento, Publicação, Fiscalização) | Herda | Usa as regras de prazo acima; tem **SQL próprio** (ver 6.2) | `ReportPileDashboardAnalytics` |
| **Desenho**, **Fluxo reverso**, **Comissionamento**, **Encerramento**, **Jurídico**, **Qualidade**, **Wall** | Igual | Sem regra regional de prazo/data no código | — |
| **Arquivos** (todos os serviços) | Difere (armazenamento) | Prefixo e disco por região | `StorageContextResolver` |

Despacho compartilhado (`allows_company_stack`, `partner_can_claim_company_stack`) existe como regra por região, mas hoje **vale `true` nas duas**.

---

## 4. Feriados e dias úteis: o ponto mais perigoso

A tabela `holidays` guarda o **UF** de cada feriado (`state`: `ES`, `SP`…). **Quem escolhe o UF muda conforme a classe**:

| Classe / cálculo | De onde sai o UF do feriado |
|---|---|
| `AdsDeadlinePolicy` (prazo da ADS, atraso, multa) | **UF do endereço da empresa do informe** (`Company → Address → uf`). Se faltar ou for inválido, usa **`ES`** (`DEFAULT_STATE`) |
| `MeasurementDeadlinePolicy` (Medição, Acompanhamento) | **Região do deployment** (`SICODE_RULESET` em maiúsculas) |
| `PublicationDeadlinePolicy` | **Região do deployment** (só importa se a regra for em dias úteis; hoje é corrido) |
| `PostWorkProcessReportService` | **Região do deployment** |

Consequências:

1. Num deployment **SP**, o prazo da ADS usa o feriado do **UF da empresa**. Empresa sem endereço/UF cai em **ES**, mesmo no SP. Confira se as empresas do SP têm `uf` preenchido.
2. `Partner\Forms\Reworkreports` calcula `tacit_due_at` chamando `dueAt($informedAt, null, …)`, ou seja, **sem UF**, o que cai em `ES`. Confirme esse caso quando a ADS tácita nascer de um reinforme.
3. **Sem feriados importados para o UF**, o dia útil vira "só fim de semana". Importe o calendário do estado todo ano (tela do Calendário de ADS, `Engineers\Ads\Calendar`, `HolidayImportService`). Ao substituir o calendário, o sistema dispara `SyncAdsDueAtJob` para recalcular.
4. **Ajustes por informe** (`AdsNonWorkingDayAdjustment`, "abonos") valem **só para a ADS** e não entram em Medição/Publicação.
5. Dias corridos **não consultam feriado** nenhum. Trocar `business_days` de `false` para `true` passa a depender da tabela `holidays`.

---

## 5. Outras diferenças que afetam o fluxo (não são prazo)

Fonte: `config/sicode.php`. Padrão = o valor assumido quando o ruleset não declara.

| Regra | ES | SP | O que muda |
|---|---|---|---|
| `dispatch.payment.ignores_operation_40_after_operation_30_confirmed` | `false` | **`true`** | SP: o informe fica apto com 0030 CONF e 0050 em LIB, CNPA ou JBFI LIB; a 0040 é ignorada. ES exige 0040 e 0050 (`WorkReportPaymentCandidateQuery`). **Define quem aparece na Lista para Pagamento e quando sai.** |
| `work_report.fields.equipment/changes/connection` | `true` | **`false`** | Campos ocultos no SP; o valor salvo é forçado para "Não". |
| `work_report.fields.meeters`, `team` | `true` | **`false`** | Idem (o `team` é texto e fica nulo). |
| `work_report.fields.damage` | `true` | `true` | Igual. |
| `work_report.requires_files` | `true` | **`false`** | Anexo obrigatório no informe só no ES. |
| `work_report.blocks_by_note_status` | `true` | **`false`** | Bloqueio da parceira pelo status da nota só no ES. |
| `work_report.monitors_budget` | `true` | **`false`** | Monitor de orçamento por PEP só no ES. |
| `work_report.blocks_without_budget` | `false` | `false` | Desligado nas duas. |
| `work_report.split_btzero_ep_final_flows` | `false` | **`true`** | SP separa o informe final BTZERO EP em rede e ligação (doc: `Fluxo_Informe_Final_BTZERO_EP_Escopos.md`). **Não ativar no ES sem o retrofill descrito lá.** |
| `work_report.final_scope_order_prefixes.network` | `150, 170, 190` | `150, 170, 190` | Igual. |
| `work_report.dd_mode` | `required` | `required` | Igual (`required`, `optional` ou `hidden`). |
| `analysis.environment_without_reason` | `false` | **`true`** | Ambiente sem motivo permitido só no SP. |
| `analysis.conclusions` e `pre_analysis_conclusions` | com **status 21** (análise) | com **status 3 e 4** | Só a **semente** do cadastro: depois da migration, vale Categorias e motivos → Conclusões (docs/admin/CATALOGOS.md). Validadas no backend (`isValidAnalysisConclusion`). |
| `ov_phases.order_by_date` | `false` | **`true`** | Ver 6.3. |

---

## 6. Onde cada regra está no código

### 6.1 Leitura da regra

Tudo passa por `App\Support\SicodeRules`:

| Método | Regra |
|---|---|
| `adsDeliveryDeadlineDays()` / `adsDeliveryDeadlineUsesBusinessDays()` / `adsDeliveryDeadlineLabel()` | Prazo da ADS |
| `publicationDeadlineDays()` / `publicationDeadlineUsesBusinessDays()` | Prazo de publicação |
| `paymentMeasurementDeadlineDays()` / `paymentMeasurementDeadlineUsesBusinessDays()` | Prazo de medição |
| `paymentAccompanyDeadline('partial'\|'final')` | Prazo do Acompanhamento |
| `postWorkProcessLimit()` / `postWorkProcessStartBasis()` / `postWorkProcessMeasurementLabel()` | Pós-obra |
| `paymentIgnoresOperation40AfterOperation30Confirmed()` | Elegibilidade de pagamento |
| `ovPhasesOrderByDate()` | Fases 27/28 |
| `requiresDdForSurveyDispatch()` / `requiresDdForSupervisionDispatch()` | DD no despacho |
| `workReport*()` | Informe de obra |
| `analysis*()` / `isValid*AnalysisConclusion()` | Análise |

**Não leia `config('sicode.rules…')` direto na regra de negócio**: passe por `SicodeRules`, senão o override de `system_settings` é ignorado.

### 6.2 Cálculo de prazo em mais de um lugar

O prazo da ADS existe em **PHP e em SQL**:

- PHP: `AdsDeadlinePolicy::dueAt` (conhece feriado e abono). Grava `work_reports.ads_due_at` (`syncWorkReport`).
- SQL: `AdsSituationService::dueAtExpression` (fallback quando não há `ads_due_at`/`tacit_due_at`). Em dias úteis, **só pula fim de semana, não conhece feriado**. Se mudar a regra da ADS, **mude os dois**.

O dashboard de pilha (`ReportPileDashboardAnalytics`) também lê as mesmas regras e escreve o texto do prazo na tela ("Prazo: N dias úteis/corridos").

### 6.3 Fases da OV

`OvPhaseDurationService` calcula o fim da fase 27/28 como o próximo evento do histórico (`HistoricNote`). No SP a numeração `id_num` da origem saiu de sequência, por isso a ordenação é por data. Mudar o critério sem reprocessar deixa `ov_phase_durations` inconsistente (ver memória do projeto sobre histórico de OV).

---

## 7. Armadilhas conhecidas

1. **Padrão do código ≠ configuração da região.** Exemplos em `SicodeRules`: `adsDeliveryDeadlineUsesBusinessDays` (padrão `true`), `paymentMeasurementDeadlineUsesBusinessDays` (padrão `true` no SP, `false` no ES), `paymentAccompanyDeadline` (padrão 8 úteis), `ovPhasesOrderByDate` (padrão `true` no SP). Hoje `config/sicode.php` declara tudo explicitamente. **Não remova linhas do config achando que são redundantes.**
2. **`ads.delivery_deadline` do SP é em dias corridos**, apesar de o padrão do código ser dias úteis. Ao copiar o bloco de uma região para a outra, esse campo vira útil sem aviso.
3. **Dois lugares calculam a ADS** (PHP e SQL) e só o PHP conhece feriado (6.2).
4. **UF do feriado da ADS ≠ UF das demais** (seção 4). Empresa sem UF vira ES.
5. **`ads_due_at` é uma coluna gravada.** Mudou a regra, o feriado ou o abono? Recalcule com `php artisan ads:sync-due-at` (ou o `SyncAdsDueAtJob`, que já roda ao importar feriados). Informe com ADS tácita fica **congelado** em `adsforms.tacit_due_at`.
6. **`ads:generate-tacit`** só considera informes a partir de **01/02/2026** (constante no comando) e usa `AdsDeadlinePolicy`.
7. **Faixas de cor não acompanham o prazo** (seção 2): mudar de 15 para 20 dias não muda "vencendo".
8. **ES ainda não pode ligar o split BTZERO EP** sem retrofill.
9. **O mesmo deploy de código vai para as duas regiões.** Teste verde local roda só um ruleset: teste os dois (ver seção 9).

---

## 8. Checklist: vou mexer em prazo, data ou regra regional

- [ ] A mudança é **comportamento** (vai em `config/sicode.php`) ou **conteúdo administrável** (não precisa de região)?
- [ ] Li o valor por `SicodeRules`, nunca direto do `config`?
- [ ] Alterei o **padrão do código** e a **declaração das duas regiões** de forma coerente (seção 7, item 1)?
- [ ] Existe **override em `system_settings`** (`sicode.rules.{ruleset}.…`) no deployment que vai receber a mudança?
- [ ] Mexi na regra da **ADS**? Atualizei **PHP e SQL** (`dueAtExpression`)? Rodei `ads:sync-due-at`?
- [ ] Mudei dias corridos para úteis? A tabela `holidays` do UF está importada e as empresas têm `uf`?
- [ ] Os **textos de tela** que citam o prazo (`adsDeliveryDeadlineLabel`, dashboards, manuais) ainda dizem a verdade?
- [ ] As **faixas de cor** (vencido, vencendo) ainda fazem sentido com o novo prazo?
- [ ] **Manuais** (`docs/manual/`) citam o prazo? Atualizei as versões Despachante, Usuário de Serviço e Contratado?
- [ ] Testei com `SICODE_RULESET=es` **e** `SICODE_RULESET=sp`? (`config(['sicode.ruleset' => 'sp'])` nos testes.)
- [ ] Rodei `./vendor/bin/pint --dirty` e os testes de `SicodeRules`, `PostWorkProcessReport`, `OpsActivityDashboard`?
- [ ] Avisei quem opera a outra região do que mudou e do que **não** mudou?

---

## 9. Testes e comandos úteis

Testes que tocam regras regionais: `tests/Unit/SicodeRulesAnalysisClosureTest.php`, `tests/Unit/WorkReportFinalScopeResolverTest.php`, `tests/Feature/OpsActivityDashboardTest.php`, `tests/Feature/PostWorkProcessReportTest.php`, `tests/Feature/WorkReportBudgetGuardTest.php`, `tests/Feature/SupervisionDispatch*Test.php`, `tests/Feature/PublicationWorkReportDispatchListTest.php`.

```bash
# pest só roda dentro do container (ver CLAUDE.md); no worktree use -e DB_DATABASE=sicode_teste
docker exec sicode2-app ./vendor/bin/pest --filter "SicodeRules"

# recalcular prazos da ADS (ao mudar regra, feriado ou abono)
php artisan ads:sync-due-at            # ver opções com --help (UF)
php artisan ads:generate-tacit --dry   # simula a geração de ADS tácita
```

---

## 10. Como repetir esta auditoria

```bash
# 1. regras declaradas
sed -n 1,212p config/sicode.php
# 2. quem consome cada regra
grep -rn "SicodeRules::" app resources routes --include=*.php | grep -v "^app/Support/SicodeRules.php"
# 3. ramificações diretas por região (não passam por SicodeRules)
grep -rn "ruleset()\|=== 'sp'\|=== 'es'\|config('sicode.ruleset" app resources --include=*.php
# 4. feriados e dias úteis
grep -rln "Holiday\|addWeekdays\|isWeekend" app
```

Itens do passo 3 hoje: `MeasurementDeadlinePolicy`, `PublicationDeadlinePolicy`, `PostWorkProcessReportService` (UF do feriado), `StorageContextResolver` (armazenamento) e `Config\System\AnalysisClosureRules`. **Qualquer ocorrência nova fora dessa lista é uma regra regional não documentada**: acrescente-a aqui.

---

## Controle de versões

| Versão | Data | Descrição | Autor |
|---|---|---|---|
| 0.1 | 12/11/2026 | Primeira versão: prazos lado a lado, mapa por serviço, feriados, diferenças de fluxo, armadilhas e checklist. | Will Oliveira |
