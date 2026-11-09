# Informe parcial: `informed_at` (data do informe)

## Regra
- `partials.created_at` = **entrega** do informe pela parceira. Nunca muda.
- `partials.informed_at` = **data do informe** para prazos e relatórios. Nasce igual à entrega; quando o engenheiro **aprova**, passa a ser a data da aprovação (`decision_at`). Rejeição/cancelamento não mexem nela.
- `decision_at` = decisão do engenheiro (aprovação ou rejeição).
- Tempo do engenheiro = `created_at → decision_at` (continua assim). Prazos das demais atividades (fiscalização, medição) contam de `informed_at`, então não são penalizados pela demora da aprovação.
- Leitura única: `Partial::informedAt()` (`informed_at ?? created_at`). Gravação centralizada nos hooks `creating`/`saving` de `App\Models\Partial` (cobre `CheckPartial`, `Admin\Control\PartialList` e a edição de `decision_at` em `PartialEdit`).
- Retrofill: a migration `2026_11_09_100000_add_informed_at_to_partials_table` preenche `informed_at = decision_at` nas parciais aprovadas (`allow = 1` com `decision_at`) e `informed_at = created_at` nas demais.

## Passaram a ler `informed_at`
| Atividade / tela | Arquivo |
|---|---|
| Lista para Pagamento (idade, data da ADS, data do informe) | `Services/Payment/PaymentListRowPresenter` |
| Acompanhamento de Pagamento (só a data da ADS exibida; o prazo de medição segue contando de `decision_at`) | `Services/Payment/PaymentAccompanyRowPresenter` |
| Fiscalização: linha da lista (data do informe) | `Services/Supervision/SupervisionListRowPresenter` |
| Fiscalização: candidatas (data da linha) | `Services/Supervision/WorkReportSupervisionCandidateQuery` |
| Controle de Fiscalização (`dt_inform`) | `Services/Supervision/SupervisionControlQuery` |
| Modal de pagamento (data da parcial) | `Livewire/Services/Payment/Main` |
| Modal de fechamento da fiscalização | `Livewire/Services/Supervision/Forms/Jobform` |
| Exportação da Fiscalização | `Exports/Dispatchs/SupervisionExportList` |
| Exportação do Pagamento (data do informe e da ADS) | `Exports/Dispatchs/DispatchPaymentMain` |
| Relatório Pós-obra (filtro de período, data do informe, prazos) | `Services/Reports/PostWorkProcessReportService` |
| Relatório de busca (data da parcial) | `resources/views/livewire/reports/search.blade.php` |
| Dossiê do informe (nova linha "Data do informe") | `Services/Engineers/InformDossier` |

## Continuam em `created_at` (de propósito)
- Fila de aprovação do engenheiro, histórico do engenheiro e seu Excel, linha do tempo "Enviado" (`PartialApprovalQueue`, `PartialHistoryService`, `PartialHistoryExport`, `PartialProgress`): medem a entrega e o tempo de aprovação.
- Escolha da "última parcial" (`orderBy created_at`) e ordem de eventos nos `BlockEvaluator` (Payment, Supervision, Partner, Design): identidade/ordem de entrega, não prazo.
- Dashboard do parceiro (`Partner\Main`, filtro por entrega), `Custom\Partial\Rules` (janela de 25 dias, **a decidir**).

## Pendências
- `SyncPartialsInformsToSqlServer` / `LogPartialsInforms` enviam só `partial_created_at`; incluir `partial_informed_at` exige coluna no SQL Server externo.
- Janela de 25 dias em `Custom\Partial\Rules`: decidir se passa a contar de `informed_at`.

## Log
- 2026-11-09: coluna, hooks, retrofill, leitura nos consumidores acima, testes (`PartialInformedAtTest`, ajustes em `PaymentAccompanyDeadlineTest` e `PostWorkProcessReportTest`).
