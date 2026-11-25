# Governança da Análise de Projeto (Análise de projetos → Governança → Dashboard de governança)

Rota `/project-review/dashboard` (`ProjectReview\GovernanceDashboard`). Segue o [PADRAO_DASHBOARDS.md](../PADRAO_DASHBOARDS.md). Responde: *quanto os projetos voltam da análise, por quê, de quem, em quanto tempo e quanto o valor mudou depois da análise.*

## Camadas

| Camada | Arquivo |
|---|---|
| Componente Livewire (só filtros na URL e orquestração) | `app/Http/Livewire/ProjectReview/GovernanceDashboard.php` |
| Dados (tela, gráficos e Excel leem daqui) | `app/Services/ProjectReview/Governance/GovernanceAnalytics.php` |
| Gráficos (só dados, datasets fixos) e linhas das barras | `app/Services/ProjectReview/Governance/GovernanceCharts.php` |
| View | `resources/views/livewire/project-review/governance-dashboard.blade.php` |
| JS / CSS | `resources/js/home/my-panel.js` (`data-my-panel-chart`) e `.my-panel`; nada próprio da tela |
| Excel | `Jobs\Reports\ExportProjectReviewGovernanceJob` + `Services\Reports\ProjectReviewGovernanceExportService` (aba `Controle Exportacao`) |
| Testes | `tests/Feature/ProjectReviewGovernanceDashboardTest.php` |

## Anatomia

1. Hero ("Lista para analisar", "Exportar Excel").
2. Filtros na URL: período de **envio** (atalhos Mês atual · Mês anterior · Últimos 90 dias · Ano + `de`/`ate`), Reprovação (`reprovacao`: todas, com, sem), Situação final (`situacao`), Empresa e Desenhista (`f[company][]`, `f[user][]`, multisseleção com chips) e, recolhido, o recorte por data de finalização, aprovação e reprovação (`fin_de`…`rep_ate`).
3. Estado vazio quando o recorte não tem produção.
4. **Painel executivo**: Produções analisadas · Aprovação de primeira · Aguardando análise · Rodadas reprovadas.
5. **Decisões e tempos**: decisões no período (barras + linha das enviadas; "Ver por dia") e tempos do ciclo.
6. **Custo revisado**: planejado × revisado (total, empresa, cliente), acréscimos, reduções e ordens sem alteração.
7. **O que mais volta**: categorias, subcategorias, origem, itens mais apontados (15; o Excel traz todos) e obras com mais itens errados.
8. **Desenhistas e empresas**: itens errados por desenhista, representatividade (8 + Outros), % de erro por desenhista (15 maiores; Excel todos) e empresas (erros × análises).

## Regras de cálculo (única fonte: `GovernanceAnalytics`)

Preservadas da tela anterior (comparadas número a número na mesma base em 19/11/2026), salvo as decisões no fim.

**Recorte (produções):** produções com pelo menos uma rodada de análise e **alguma rodada enviada no período**; Empresa, Desenhista e Situação final pela produção; finalização pela `completed_at` da produção; aprovação/reprovação = tem rodada aprovada (com ou sem ressalvas) / reprovada decidida no intervalo; "com reprovação" = tem alguma rodada reprovada. Usuário de contrato vê só a própria empresa e as vinculadas (sem empresa vinculada, nada).

**Rodadas do período** (rodadas das produções do recorte **enviadas no período**):
- Enviadas = com data de envio; Aguardando = enviadas e pendentes.
- Reprovadas / Aprovadas com e sem ressalvas = pela decisão; com filtro de data de reprovação/aprovação, só as decididas no intervalo.
- Tempo envio → decisão (h) = média de `TIMESTAMPDIFF(HOUR)` entre envio e decisão das rodadas com as duas datas (inclui finalizadas); com filtro de data de decisão, só as aprovadas/reprovadas que passam nele.
- Por desenhista: enviadas; analisadas = reprovadas + aprovadas **com data de decisão** (respeitando os filtros); % de erro = reprovadas ÷ analisadas. Ordem: % de erro, depois reprovadas.
- Análises por empresa = aprovadas + reprovadas (mesmo critério do tempo médio).
- Linha do tempo: enviadas pelo dia de envio; reprovadas e aprovadas pelo dia de decisão. Até 62 dias o gráfico é por dia; acima, por mês (tabela e Excel sempre por dia).

**Todas as rodadas das produções do recorte** (não só as do período):
- Aprovação de primeira = rodadas 1 aprovadas (com ou sem ressalvas) ÷ rodadas 1 aprovadas ou reprovadas.
- Reprovação → reenvio (h) = da decisão da rodada reprovada ao envio da rodada seguinte.
- 1º envio → aprovação (h) = do primeiro envio da produção à decisão de cada rodada aprovada.
- Apontamentos: categorias, subcategorias e itens contam **apontamentos** (item: só com item cadastrado; categoria e item exigem subcategoria e categoria existentes). Desenhistas, empresas, origens e obras somam **itens errados**: o item pela quantidade (1 se vazia); "estrutura sem item" vale 0. Obras = só rodadas reprovadas. Só pendências contam: o item que o analista marcou "Conforme = Sim" fica gravado na rodada (`project_review_findings.is_conform`, desde 24/11/2026; antes era descartado na reprovação) e aparece no histórico, mas não é erro e não entra em nenhum ranking nem no Excel.
- Principal erro: do desenhista, a categoria/subcategoria/item mais apontado (contagem); da empresa, o de maior soma de itens.
- Custo por produção: em cada rodada vale uma ordem por prefixo de ordem de obra (170, 190, 150, 200; a última da rodada). Planejado = primeira rodada em que o prefixo aparece; revisado = a última. Sem nenhum desses prefixos, soma as ordens da 1ª e da última rodada. Com 2 rodadas ou mais, a diferença vira acréscimo, redução ou "ordem sem alteração".

**Decisões desta versão (19/11/2026):**
- Empate em ranking e em "principal erro": ordem alfabética (antes dependia da ordem do banco).
- Período de envio é obrigatório (padrão: mês atual); a tela antiga aceitava período vazio (tudo).
- Rankings ponderados não listam quem tem 0 item errado.
- Excel: abas agregadas (Resumo, Desenhistas, Empresas, Categorias, Subcategorias, Itens, Origens, Desenhistas (itens), Obras com mais itens, Histórico Temporal) saem do mesmo snapshot da tela. Antes Usuários, Empresas e Origens do Excel eram calculados de outro jeito (contagem simples, sem o filtro de data por desenhista) e divergiam da tela. Abas de detalhe (Produções, Reprovações Detalhe, Erros por Origem) mantidas.

## Desempenho

- Recorte lido uma vez (`EXISTS`, datas em intervalo `>= dia` / `< dia seguinte`, que usam índice); depois consultas agrupadas: uma por (desenhista, empresa) sobre as rodadas do período (resumo, tempos, desenhistas, análises por empresa), uma de rodadas 1/reprovação, duas de tempos, uma dos apontamentos (todos os rankings), uma das obras, uma da linha do tempo (`UNION ALL`) e uma das ordens.
- Cache de 2 min por filtro; opções de Empresa/Desenhista 10 min.
- Medido (dev, ano de 2026, 2.540 produções): de ~0,6 s (2,1 s a frio) e 27 consultas para ~0,09 s e 13 consultas; com cache, imediato. Excel de 1,35 s para 0,67 s.
