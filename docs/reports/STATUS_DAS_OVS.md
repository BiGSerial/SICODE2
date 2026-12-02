# Status das OVs (Relatórios → Gestão)

Rota `/reports/ov-status` (`reports.ov_status`, permissão `management`), componente `Reports\OvStatusAging`. Responde: **onde estão as OVs abertas, há quantos dias cada uma está parada no status atual do SAP e quais estão agarradas.** Segue o [PADRAO_DASHBOARDS.md](../PADRAO_DASHBOARDS.md) (hero, cartões, gráfico) e, na lista ao clicar, o [PADRAO_LISTAS_OPERACIONAIS.md](../PADRAO_LISTAS_OPERACIONAIS.md) (selos, datas, paginação).

## Camadas

| Camada | Arquivo |
|---|---|
| Componente (filtros, seleção e orquestração) | `app/Http/Livewire/Reports/OvStatusAging.php` |
| Dados (mapa, cartões, lista e Excel leem daqui) | `app/Services/Reports/OvStatus/OvStatusAgingAnalytics.php` |
| Gráfico (datasets fixos) | `app/Services/Reports/OvStatus/OvStatusAgingCharts.php` |
| Regras (limites e rubricas) | `SicodeRules::ovStatusAging()` |
| View | `resources/views/livewire/reports/ov-status-aging.blade.php` |
| CSS / JS | `.mp-heat*` e `.mp-card-button` em `resources/sass/home/_my-panel.scss`; evento `my-panel:focus` em `resources/js/home/my-panel.js` |
| Excel | `Jobs\Reports\OvStatusAgingExportJob` + `Exports\Reports\OvStatus\OvStatusAgingExport` |
| Testes | `tests/Feature/OvStatusAgingTest.php` |

## Regras de cálculo

- **Universo:** `notes.type_note = 2` (OV), com `dt_status` preenchido, **fora dos status 98 e 99** (`nstats`). É a situação de agora, sem período.
- **Dias no status:** dias corridos entre a data de `dt_status` e hoje (`DATEDIFF`), o mesmo número que `<x-ops.date :since>` mostra.
- **Faixas (colunas):** 0–1, 2–4, 5–9, 10–14, 15–19, 20–29 e 30+ dias (`BUCKETS = [0, 2, 5, 10, 15, 20, 30]`, início de cada faixa).
- **Cor e intensidade da célula = volume de OVs** (decisão de 2026-12-02): 6 tons de amarelo claro (poucas OVs) a vermelho escuro (muitas), em escala **logarítmica** sobre a maior célula do mapa (`heatLevel()`), para uma célula de 50 mil não apagar as de dezenas. A legenda abaixo do mapa diz a faixa de quantidade de cada tom. Os dias ficam nas colunas.
- **Situação (zona), nos cartões, no gráfico, na lista e no % de agarradas:**
  - Status **2 (Pré-análise) e 21 (Análise)**, que devem andar em ~2 dias: no ritmo com 0–1 dia, atenção de 2 a 4, agarrada a partir de 5.
  - **Demais status:** no ritmo até 9 dias, atenção de 10 a 19, agarrada a partir de 20.
  - A zona é calculada no banco por OV, então os totais por zona são exatos com qualquer limite configurado.
- **"Só prazo regulatório" (ligado por padrão, URL `rubricas=all` desliga):** tira as rubricas em que normalmente não contamos prazo regulatório: **Acompanhamento, Mercado/Não Regulado, Desconsiderar e Incoporação** (grafia gravada no SAP). OV sem rubrica continua. Decisão de 2026-12-02; Remoção, Rec. Tecnica e BT Zero continuam no panorama (dá para filtrá-las pelo multiescolha "Rubrica").
- **Filtros (URL):** `rubricas`, `st` (status), `rub` (rubrica), `ordem` (`status` = número do status; `late` = mais agarradas primeiro).
- **Mais antiga:** maior número de dias no status entre as OVs da linha.

### Parametrização

`SicodeRules::ovStatusAging()` lê `system_settings` (`sicode.rules.{região}.ov_status_aging.*`) e depois `config/sicode.php`; sem nada, os padrões acima:

| Chave | Padrão |
|---|---|
| `fast_statuses` | `["2", "21"]` |
| `fast.warn` / `fast.danger` | 2 / 5 |
| `default.warn` / `default.danger` | 10 / 20 |
| `excluded_statuses` | `["98", "99"]` |
| `unregulated_rubrics` | `["Acompanhamento", "Mercado/Não Regulado", "Desconsiderar", "Incoporação"]` |

## Interação

- Clique numa **célula** (status + faixa), no **status** (linha inteira), no **total da faixa** (coluna), num **cartão** (zona; "OVs abertas" = todas) ou numa **parte de barra do gráfico** (faixa + zona): a lista "OVs da seleção" mostra as OVs, da mais antiga no status para a mais nova, e a página rola até ela. Clicar de novo no que está escolhido desmarca.
- Seleção na URL (`status`, `faixa`, `zona`, `ov`, `pp`, `page`): o link abre a mesma lista.
- Busca de OV na lista: só a partir de 6 dígitos (prefixo curto pega quase todas as OVs).
- "Ver ficha" abre Consultas → Buscar (`/reports/search?s=`) em outra aba.

## Desempenho

- Mapa: **uma** consulta agrupada (`nstats`, faixa, zona) lida só do índice `idx_notes_type_nstats_rubrica_dt_status` (migration `2026_12_02_120000`). Medido no banco de dev (130 mil OVs abertas): ~0,12 s sem cache; cache de 2 min por filtro e dia.
- Nome do status: o da OV que entrou no status por último (uma busca pelo índice por status), cache de 1 hora. Opções dos filtros: cache de 10 min.
- Lista: os ids da página saem só do índice (ordem por `dt_status`) e as linhas são lidas por id depois. A faixa e a zona usam **a mesma expressão SQL do mapa** (paridade exata, coberta por teste). Não troque por intervalo em `dt_status` com OR de status: o MariaDB monta um intervalo errado nesse índice composto e devolve menos linhas. A consulta ignora `idx_notes_dt_status`, que o otimizador escolhia e varria a tabela inteira (31 s → 0,04 s).

## Excel

Abas: Resumo · Mapa de calor (célula colorida pelo volume, mesma escala da tela) · Por faixa (com gráfico) · OVs (a seleção da tela; sem seleção, todo o panorama, até 50 mil linhas, as mais antigas no status primeiro) · Controle Exportacao.
