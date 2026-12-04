# Relatório geral SICODE (Relatórios → Gestão)

Rota `/reports/general-sicode` (`reports.general_sicode`, permissão `management`), componente `Reports\GeneralSicode`. Responde: **quanto cada atividade produziu e quanto isso vale no período**, sem separar ES/SP (cada deployment mostra a própria região). Segue o [PADRAO_DASHBOARDS.md](../PADRAO_DASHBOARDS.md). Atalho no hero para o [Status das OVs](STATUS_DAS_OVS.md).

## Camadas

| Camada | Arquivo |
|---|---|
| Componente (filtros e orquestração; abre com esqueleto e carrega via `wire:init`) | `app/Http/Livewire/Reports/GeneralSicode.php` |
| Dados (tela e Excel leem daqui) | `app/Services/Reports/GeneralSicodeReportService.php` |
| Gráficos (datasets fixos) | `app/Services/Reports/GeneralSicodeCharts.php` |
| View | `resources/views/livewire/reports/general-sicode.blade.php` |
| Excel | `Jobs\Reports\ExportGeneralSicodeReportJob` + `Exports\Reports\GeneralSicodeReportExport` |
| Testes | `tests/Feature/OvStatusAgingTest.php` (tela, gráficos e Excel) |

## Anatomia

Hero → filtros na URL (empresa `empresa`, atalhos de período `periodo` = mês atual/mês anterior/últimos 90 dias/ano atual, datas `ini`/`fim`) → Painel executivo (quantidade, valor, Medição/Pagamento, Fiscalização) → Por atividade (barras de quantidade, rosca de valor) → Consolidado por atividade (uma tabela, com critério e fonte) → Qualidade da medição/pagamento.

## Regras de cálculo (sem mudança de regra nesta versão; só de forma)

| Linha | O que conta | Data do período |
|---|---|---|
| Análise, Pré-análise, Fluxo reverso, Desenho, Levantamento, Publicação | notas distintas das productions não rejeitadas do serviço | conclusão, senão confirmação, ATT, despacho, criação da production |
| Fiscalização | parciais fiscalizadas (`allow` e `supervision`) + informes finais fiscalizados (fluxo final ativo com fiscalização concluída; ou produção de fiscalização vinculada e concluída; ou, legado, produção de Fiscalização da nota concluída depois do informe) | parcial: `supervision_at`; final: informe, senão criação |
| Medição/Pagamento | parciais pagas (`allow` e `payment`) + informes finais medidos (mesmos três caminhos, etapa de pagamento) | parcial: `payment_at`; final: informe, senão criação |
| Análise de projetos | produções na última rodada, custo empresa + cliente | decisão, senão envio, senão criação da rodada |
| Viabilidade/Contratação | viabilidades contratadas, não canceladas | contratação, senão conclusão, atualização, criação |

- **Valor do informe final:** soma das ordens não canceladas vinculadas (`service_cost`, senão `custRealizado`, senão `custPlanejado`); sem ordem ou soma zero, o valor da nota.
- **Qualidade:** "associação nova" = o informe tem fluxo final ativo ou vínculo atual de produção; o resto é medido pelo caminho legado.

## Desempenho (2026-12-02)

- Antes: ~21 s por abertura de um mês (6 varreduras de `productions` lendo a linha inteira, Fiscalização e Medição calculadas duas vezes com o resultado descartado, e os informes finais com `EXISTS` materializados sobre todas as tabelas de fluxo).
- Agora: índice de cobertura `idx_prod_report_event` (migration `2026_12_02_120100`) para a contagem por atividade (~3 s → ~60 ms por atividade); informes finais em passos indexados (candidatos do período → conclusão por `work_report_id`/`note_id` → valor só dos concluídos); cada linha calculada uma vez; cache de 5 min por filtro; lista de empresas em cache de 10 min. Medido no banco de dev: um mês ~1 s sem cache; 2 anos ~7 s.
- Conferido: os números novos são **idênticos** aos da versão anterior em 4 recortes (2 anos, 4 meses, 1 mês e 2 anos com empresa).
