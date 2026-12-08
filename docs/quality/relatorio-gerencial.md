# Relatório gerencial da Qualidade (Qualidade → Operação → Relatório gerencial)

Rota `/quality/relatorio` (`quality.report`, componente `Quality\Report`). Segue o [PADRAO_DASHBOARDS.md](../PADRAO_DASHBOARDS.md). Responde: *quanto entra e sai, quanto volta em cada ciclo, por quê (N1 e N2), de quem, em quanto tempo e onde está parado.*

## Acesso

Só **perfil gerente** (gate `quality.manage` = flag `management`, `admin` ou `superadm`, no modo Gestão; decisão de 08/12/2026). Sem o perfil, a opção não aparece no menu e a URL responde 403. Quem é gerente **e** N1/N2 só vê o relatório no modo Gestão. O gerente vê todas as empresas.

## Camadas

| Camada | Arquivo |
|---|---|
| Componente Livewire (filtros na URL e orquestração) | `app/Http/Livewire/Quality/Report.php` |
| Dados (tela, gráficos e Excel leem daqui) | `app/Services/Quality/Report/QualityReportAnalytics.php` |
| Gráficos (só dados, datasets fixos) e linhas das barras | `app/Services/Quality/Report/QualityReportCharts.php` |
| View | `resources/views/livewire/quality/report.blade.php` (página: `resources/views/quality/report.blade.php`) |
| JS / CSS | `resources/js/home/my-panel.js` (`data-my-panel-chart`) e `.my-panel`; nada próprio da tela |
| Excel | `Jobs\Reports\ExportQualityReportJob` + `Services\Reports\QualityReportExportService` + `Exports\Quality\QualityReportWorkbookExport` |
| Menu | `QualityNav` → grupo Operação (só Gestão) |
| Testes | `tests/Feature/QualityReportTest.php` |

## Filtros (na URL)

- **Período** (`de`/`ate`, obrigatório; padrão: mês atual) com atalhos Mês atual · Mês anterior · Últimos 90 dias · Ano.
- **Ciclo** (`ciclo`: Ambos, 1º ciclo, 2º ciclo).
- **Empresa**, **N1** e **Usuário** (`f[company][]`, `f[n1][]`, `f[user][]`, multisseleção com chips).

## Regras de cálculo (única fonte: `QualityReportAnalytics`)

**Recorte de obras** (vale para tudo): empresa da obra (`quality_processes.company_id`), N1 da obra (`n1_user_id`) e usuário = obra com alguma etapa de execução atribuída a ele.

**Período: cada número conta pela própria data** (intervalo `>= de 00:00` e `< dia seguinte ao até`):

| Indicador | Data usada |
|---|---|
| Despachadas ao N1 | `quality_processes.dispatched_at` |
| Concluídas e prazo médio (despacho → conclusão, em dias corridos) | `quality_processes.completed_at` |
| Entregas do usuário (etapa de execução concluída) | `quality_stages.completed_at` |
| Decisões do N1/N2 (etapa de análise aprovada ou rejeitada) | `quality_stages.completed_at` |
| Devoluções e motivos | `quality_rejections.created_at` |
| Checklist (itens apontados) | `quality_checklist_runs.sent_at` (checklist enviado ao usuário na devolução) |
| Estoque (em andamento, paradas) | **agora**, independe do período |

**Ciclo:** recorta etapas, decisões, devoluções, motivos e checklist pelo ciclo em que aconteceram (`type`); o estoque pelo ciclo em que a obra está agora (`phase`). Despachadas e concluídas não dependem do ciclo (são da obra).

**Definições:**
- **Devolução do N1** = N1 rejeitou e devolveu ao usuário; **devolução do N2** = N2 devolveu ao N1. Cada devolução tem 1 ou mais **motivos** (categoria e, quando houver, subcategoria).
- **% de devolução do N1/N2** = devolvidas ÷ decididas pelo nível no período.
- **Aprovada na 1ª rodada (N1)** = análises do N1 da rodada 1 do ciclo aprovadas ÷ análises da rodada 1 decididas.
- **Ciclo aprovado** = decisão do N2 aprovada. **Aprovação de primeira** = ciclos aprovados na rodada 1 (nenhuma devolução, nem do N1 nem do N2, naquele ciclo) ÷ ciclos aprovados. **Rodadas por ciclo** = média da rodada em que o N2 aprovou.
- **Rodada da devolução**: 1ª, 2ª, 3ª, 4ª ou mais (a rodada sobe a cada devolução dentro do ciclo).
- **Tempo por etapa** = média de horas corridas entre a abertura (`created_at`) e a conclusão (`completed_at`) das etapas concluídas no período: N1 despacha ao usuário, usuário executa e envia, análise do N1, decisão do N2, N1 encaminha a devolução do N2.
- **Analistas:** quem decidiu = quem aprovou (`approved_by`) ou o autor da devolução. Para o N1, **"Voltou do N2"** = devoluções do N2 nas obras em que ele é o N1.
- **Usuários:** entregas = etapas de execução concluídas por ele; % devol. = devoluções do N1 recebidas ÷ entregas; principal motivo = categoria › subcategoria mais apontada nas devoluções dele (empate: ordem alfabética).
- **Empresas:** % devol. N1 = devoluções do N1 ÷ análises do N1; aprovação de 1ª = ciclos aprovados na rodada 1 ÷ ciclos aprovados.
- **Checklist:** itens com situação apontado, corrigido ou validado (`ISSUE`, `RESOLVED`, `VALIDATED`) nos checklists enviados no período; "checklists enviados" conta cada checklist uma vez.
- **Parada** = obra em andamento na mesma situação há mais de 5 dias (mesmo critério da Visão geral).
- Rankings na tela mostram os 10–20 primeiros; o Excel traz todos.

## Excel

Abas: Resumo · Linha do tempo · Tempos por etapa · Devoluções por ciclo · Devoluções por rodada · Motivos por ciclo e nível · Categorias N1 · Categorias N2 · Checklist · Analistas N1 · Analistas N2 · Usuários · Empresas · Estoque agora · **Devoluções (detalhe)** (um motivo por linha: data, nota, empresa, ciclo, rodada, nível, quem devolveu, usuário, N1, categoria, subcategoria, comentários) · **Obras** (obras com movimento no período e a situação de agora) · Controle Exportacao. Datas são datas reais do Excel; percentuais numéricos.

## Desempenho

Seis consultas agrupadas no banco (decisões, etapas, devoluções, motivos, obras, checklist), uma do estoque e uma contagem de checklists; nomes resolvidos em lote. Snapshot em cache de 2 min por filtro; opções dos filtros, 10 min. Índices de período na migration `2026_12_08_100000_add_report_period_indexes_to_quality_tables` (aditiva: `dispatched_at`, `completed_at`, `quality_stages.completed_at`, `quality_rejections.created_at`, `quality_checklist_runs.sent_at`).
