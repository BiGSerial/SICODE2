# SICODE × ISU/SAP — Subsídio para análise arquitetural (Datahub Distribuição BR)

Resposta ao e-mail da arquitetura sobre o consumo de dados do ISU pelo SICODE via Datahub, sem acesso direto a EP1/EP2.

**Escopo.** Só entram dados que **nascem na origem (SAP/CIP) e são consumidos pelo SICODE**. Ficam de fora tabelas geradas pelo próprio SICODE (produções, análises, anexos, auditoria, módulo jurídico etc.).

**Fontes.**
- Dumps de **produção de 10/11/2026**: ES (`sicode_prod`) e SP (`sicode_sp`).
- Planilha *Mapeamento das Transações e Tabelas – Bases CIP*.
- Apresentação *Base OV – Requisitos Operacionais para Gestão Regulatória da CIP* (jul/2026). Os valores financeiros e de desempenho citados dela **não foram verificados** por mim.
- Código do SICODE (agendamentos, comandos de sincronização e regras por atividade).

> **Como os números foram obtidos.** A contagem de linhas **na origem** vem do monitoramento do próprio SICODE (`sqlsrv_source_metric_snapshots`), que consulta as tabelas de origem a cada 2 h. O que cada sincronização **lê, atualiza e cria** vem de `update_execution_logs` (janela de 27/10 a 09/11/2026). O ritmo de novos registros usa as **datas da origem** (`dt_created`, `dt_stats`, `dtEntrada`), não a data de gravação no SICODE, que foi distorcida por cargas e reconstruções de histórico (ago–out/2026). SP opera há ~3 meses (carga inicial em 11/08/2026); os valores de SP são projeção.

---

## 1. Resumo para colar no e-mail

**1. Objetivo de negócio.** O SICODE (Sistema de Controle de Demandas, CIP/UND) controla prazos, responsáveis e produtividade do ciclo de obras da distribuição, da nota/OV até a ordem, o projeto, a execução, a medição, o pagamento e o encerramento. A OV é o documento que **abre o compromisso de atendimento e dispara o relógio do prazo regulatório**, então a tempestividade da Base OV é requisito operacional da CIP: ela permite priorizar e agir antes do vencimento, reduzindo reclamações, transgressões pagas e exposição no novo Fator X. O SAP é a **fonte de verdade** do status: é a mudança de status no SAP que faz cada atividade entrar, avançar ou sair das filas do SICODE.

**2. Processos suportados.** ADS e confirmação tácita, Viabilidade/Contratação, Prazo de Projetos (TMEP e aderência), Informe/Fiscalização/Medição/Pagamento (Despacho), Obras Liberadas por Órgão Externo, Encerramento de Ordens, Reclamações e Responsável. O detalhe, por atividade, está na seção 5.

**3. Latência aceitável.**
- **Base OV: no máximo 2 h de defasagem** (requisito operacional da CIP, hoje até 24 h; a planilha pede 1 h, desejável).
- **Até 1 h:** ADS e Reclamações. O SLA de reclamação é em horas.
- **Até 3 h:** Ordens, Operações, Notas EP e D5. Há bloqueios no SICODE de 12 h (Supervisão) e 24 h (Pagamento) que ficam vermelhos quando o status do SAP não chega.
- **D-1:** Custos.

A base é a coluna "Frequência Ingestão Requerida" da planilha, confirmada contra as regras do código (seção 6).

**4. Volume (origem, 10/11/2026).**
- ~**3,19 milhões** de linhas na Base OV (histórico de status).
- ~**82 mil** ordens.
- ~**493 mil** operações e ~**393 mil** responsáveis de operação.
- ~**20 mil** reclamações.
- ~**20 mil** notas EP e ~**6,9 mil** D5.
- ~**366 mil** linhas de custos.

Crescimento: ~**88–110 mil** linhas/mês na Base OV (≈ **9,5 mil** OVs novas/mês no ES + ~**4,3 mil** em SP) e ~**1,4 mil** ordens/mês. Detalhe na seção 3.

**5. Frequência.** **Intradiária** (≤ 1 h) para OV, ADS, EP e Reclamações; **a cada 2–3 h** para Ordens e Operações; **D-1** para Custos. **Não é near real time.**

**6. Exigência de tempo real.** **Não.** O requisito é **atualização máxima de 2 h** na Base OV, o que dá à CIP vários ciclos de monitoramento por expediente. Os prazos são medidos em **dias** (tácita de ADS 3 dias; tácita de aprovação 2 dias úteis; medição 15 dias; aderência 6 e 8 dias), exceto o SLA de Reclamações, em **horas e minutos**. A motivação é regulatória e financeira (seção 7): o prazo regulatório corre desde a criação da OV, e atrasos já geram desembolso. O código não cita norma para cada prazo; falta o negócio informar a base normativa.

---

## 2. Da origem ao SICODE

O SICODE **não acessa EP1/EP2**. Ele lê tabelas já materializadas pela CIP no SQL Server (`edp-depc`; ADS em `cipqa`), em modo leitura, em lotes de 500 a 2.000 linhas, e grava no MySQL próprio. Migrar para o Datahub é **trocar essa fonte**, não criar um consumidor novo.

| Prio | Base de origem | Transação SAP (planilha) | Linhas na origem | Crescimento/mês | Cadência atual no SICODE |
|---|---|---|---:|---:|---|
| 1 | Base OV (histórico de status) | SQ00 · ZPMRL/ZDSRL/VA03/VA02/ZPSRL | 3.186.290 | 88–110 mil | Completa 05:05 e 12:05 (prazos); integridade de hora em hora (09–21 h) |
| 1 | ADS (`cipqa`) | CNS47 · CN52N · SP01 | sem métrica | — | A cada 30 min; tácita às 00:05 |
| 2 | Ordens | IW38 | 82.269 | ~1,4 mil | 7×/dia (05:30, 08, 10, 12, 14, 16, 20 h) |
| 2 | D5 | IW28 | 6.897 | ~140 | Sem carga recorrente (fluxo próprio; origem usada em migração e conferência) |
| 3 | Notas EP | IW28 | 20.054 | 40–180 | De hora em hora (09:20 às 21:20) |
| 3 | Operações | CN47N | 493.244 | ~9 mil | Junto com Ordens (7×/dia) |
| 3 | Responsáveis de operação | CN48N | 393.297 | 7,5–8,2 mil | Junto com Ordens (7×/dia) |
| 4 | Reclamações | IW67 | 19.855 | ~770 | De hora em hora (:10) |
| — | Custos | a confirmar | 365.595 | 2–2,7 mil | 2×/dia (10:10 e 13:10) |
| — | PEP (orçamento por objeto) | a confirmar | ES 901 · SP 477 | — | 2×/dia (06:00 e 12:00) |
| — | Status de WPA | a confirmar | — | — | Junto com os logs horários |

Observações:
- As tabelas `tbld_bov_baseOV` (3.185.200) e `tbld_bov_baseSAP` (3.178.004) são variantes da mesma Base OV e têm volume quase idêntico à `tbld_usr_baseOV`.
- A `tbld_usr_baseDD` (1.022 linhas) está **diminuindo** (de 3.269 para 1.022 desde junho) e **não aparece na planilha**.
- **Na planilha mas sem consumo no SICODE:** Serviços (CN52N), Capex (CJI3), Materiais (MB51/MB52/MB25) e Medição (ZMM300/80/38). Se forem requisito novo, entram como ingestão adicional.
- A contagem de linhas da origem é **idêntica** nos monitoramentos de ES e SP. Há uma só origem; cada região guarda o seu recorte.

---

## 3. Volumetria

### 3.1 Na origem

Está na tabela da seção 2. Em 12 meses, no ritmo atual:

| Base | Linhas novas em 12 meses |
|---|---:|
| Base OV | ~1,05 a 1,3 milhão |
| Operações | ~107 mil |
| Responsáveis de operação | ~90–99 mil |
| Custos | ~23–32 mil |
| Ordens | ~17 mil |
| Reclamações | ~9 mil |

### 3.2 Como o SICODE guarda hoje (produção, 10/11/2026)

| Entidade | ES | SP |
|---|---:|---:|
| Notas OV | 731.490 | 201.751 |
| Notas EP | 50.800 | 1.253.401 (carga inicial única, encerrada em ago–set/2026) |
| Ordens (total · abertas) | 80.227 · 23.604 | 59.181 · 21.475 |
| Operações (total · em ordens abertas) | 389.727 · 141.516 | 144.224 · 128.209 |
| Responsáveis de operação | 74.748 | não consumido |
| Reclamações · medidas | 60.769 · 79.246 | 301 · 1 |
| Histórico de status da OV (`historic_notes`) | 653.014 | 262.980 |
| Durações de fase da OV | 25.014 | 7.353 |
| Cidades | 75 | 29 |

A soma ES + SP **não** é o volume da origem: o ES guarda 80,2 mil das 82,3 mil ordens da origem. Os recortes se sobrepõem. **Confirmar com a CIP** qual é o filtro de cada região.

### 3.3 O que cada sincronização lê e altera (ES, 27/10 a 09/11)

| Comando | Execuções/dia | Lê por execução | Atualiza | Novos | Duração |
|---|---:|---:|---:|---:|---:|
| Base OV | ~46 | 168.163 | 49.629 | 19 | ~11 min |
| Ordens | ~8 | 78.850 | 330 | 6 | ~1 min |
| Operações | ~7 | 23.629 | 239 | 44 | ~4 min |
| Responsáveis de operação | ~7 | 81.169 | 80.275 | 6 | ~6 min |
| Reclamações | 24 | 13.693 | 13.692 | 0 | 9 s |
| Lista de reclamações | 24 | 19.693 | 19.692 | 0 | 14 s |
| Custos | 2 | 21.360 | 21.239 | 0 | ~4 min |
| Notas EP | 13 | — | 4 | 0 | 40 s |

**Conclusão: o que muda de fato é muito menor que o que se relê.** Em ordens, 330 de 78.850 linhas (0,4%) mudam por execução; em operações, 239 de 23.629 (1%). Responsáveis e Reclamações regravam quase tudo a cada ciclo. Com data de modificação por objeto no Datahub, o consumo passa de "tabela inteira" para o delta. SP tem perfil parecido (Base OV lê ~123 mil e altera ~31 mil por execução).

### 3.4 Ritmo de novos registros e de mudanças de status

| Indicador (datas de origem) | ES | SP |
|---|---:|---:|
| OVs novas por mês (mai–out/2026) | ~9.550 (9,1–10,1 mil) | ~4.310 (3,9–4,7 mil) |
| Notas EP novas por mês | ~300 | ~120–160 desde set/2026 |
| Ordens novas por mês (`dtEntrada`) | ~1.390 | ~870 |
| Operações novas por mês (data de gravação no SICODE) | ~8.000 | ~4.500 (out/2026) |
| Transições de status da OV por mês (jan–ago/2026) | ~47 mil (~2,2 mil por dia útil) | ~20 mil |
| Notas com mudança de status por dia útil (26/10–09/11) | ~3.300 (1.300–6.300) | ~490 (60–980) |
| Ordens atualizadas por dia (sem reprocesso) | ~20–650 | ~20–4.000 |

Os picos de transições de set/out (101 mil e 130 mil no ES) vêm da reconstrução do histórico e **não** são ritmo normal.

**Projeção de SP para 12 meses**, usando o ritmo de ago–out/2026:

| Entidade | SP (12 meses) | ES (12 meses, medido) |
|---|---:|---:|
| OVs novas | ~52 mil | ~115 mil |
| Ordens novas | ~10,4 mil | ~16,7 mil |
| Operações novas | ~55 mil | ~96 mil |
| Transições de status da OV | ~245 mil | ~564 mil |
| Notas EP novas | ~2 mil | ~3,6 mil |

SP representa ~45% do ES em OVs e ~62% em ordens. As **Reclamações de SP não estão consumidas** (301 registros, e a sincronização está com erro): **a definir**.

---

## 4. Como a OV registra mudança de status

Para OV, cada mudança de status da Base OV vira uma linha em `historic_notes`, com chave `(nota, status, data/hora)`. O SICODE grava só quando há OV nova, `dt_status` mais novo ou `nstats` diferente. Essa tabela alimenta:
- a duração das fases (Levantamento = status 27, Desenho = status 28), usada em TMEP e aderência;
- a confirmação de produção (`confirm_prod`), que compara a **transição** do SAP com a produção concluída.

Desde jan/2026 o histórico soma ~47 mil transições/mês no ES. Os status mais frequentes nas transições recentes foram **99 e 98** (encerramentos), **10**, **2**, **41**, **1** e **14**.

Cada linha tem uma classificação `considerar_prazo`. No ES: **Expurgar** (418 mil), **Projeto** (205 mil), **Construção** (29 mil), **Planejamento** (821). O recálculo de prazos ignora "Expurgar" e status ≥ 98. **Para o Datahub, a transição e a classificação precisam chegar juntas.**

---

## 5. Atividades × mudança de status no SAP × prazo

| Atividade | Mudança de status SAP que a faz andar | Se o SAP atrasar | Prazo ligado |
|---|---|---|---|
| **ADS e tácita** | Ordem em ABER ou LIB (`statusSist`), a partir da ordem de origem; o job diário às 00:05 cria a tácita se passou o prazo | Ordem já ENTE/ENCE no SAP e sync atrasado: **tácita dispara indevidamente**. Ordem ainda sem ABER/LIB: tácita não é criada | **3 dias úteis (ES) / 3 dias corridos (SP)**, vence às 23:59, descontando feriados por UF |
| **Tácita de aprovação de projeto** | OV com `nstats` 46 a 50, ordem sem ENTE/ENCE e operação 0010 em ABER | O relógio parte de `dt_status`: sync tardio atrasa a contagem. Se o status sair de 46–50, o item sai da fila | **2 dias úteis** (sem feriados), contados de `dt_status` |
| **Tácita de viabilidade** | Não depende de status SAP | — | 7 dias corridos + prorrogações (interno) |
| **Viabilidade e Contratação** | `nstats` 46 a 51; alerta de "inconsistência de contratação no SAP" quando todas as operações 0010 estão CONF | Item entra tarde ou não entra na fila | O da tácita de viabilidade |
| **Prazo de projetos, TMEP e aderência** | `nstats` 27 (Levantamento) e 28 (Desenho) e `dt_status` | Fase "continua aberta" e duração fica errada ou ausente | Aderência: Levantamento **8 dias**, Desenho **6 dias**; TMEP-meta **17 dias**; prazo da OV = 30 − `days_left` |
| **Informe** | `nstats` 51, 52 ou 53 libera o informe (quando o bloqueio por status está ativo) | Informe fica "fora de status de construção" | — |
| **Fiscalização** | `statusSist` LIB e operação 0030 em CNPA/LIB/JBFI LIB | Item não aparece; após **12 h** sem refletir, o bloco fica vermelho | Processo pós-obra: despacho fiscal 2 dias úteis, fiscalização 3, medição 3, total 8 |
| **Medição e Pagamento** | `statusSist` LIB e operações 0030 CONF, 0040 e 0050 (CONF/CNPA/LIB/JBFI LIB) | Item não aparece; após **24 h** o bloco fica vermelho ("SAP não refletido") | Medição: **15 dias corridos** (ES) / dias úteis (SP); acompanhamento de pagamento **20 dias corridos**; publicação **2 dias corridos** |
| **Confirmação de produção** | A "transição" da Base OV (ex.: "status X para Y") com `dhStat` até 2 dias da conclusão; EP por mudança de status de usuário | Cai na confirmação por expiração de **1 dia** | 1 dia (expiração) |
| **Obras Liberadas por Órgão Externo** | Entrada: `nstats` 47 a 50. Saída: `nstats` 20, 11, 51, 98 ou 99 (fechamento de hora em hora) | Obra continua **bloqueando** Análise, Responsável e Contratação | Sem prazo numérico |
| **Encerramento** | Ordem ENTE/ENCE ou cancelada fecha a atividade; reabre se o SAP reabrir; entrada com operação 0020 CONF e `fimReal` | Atividade segue aberta; sinal vermelho com mais de **24 h** finalizada sem ENTE/ENCE | Classificação Meta/Passivo/Futura por **mês** de `fimReal`; sem prazo em dias |
| **Reclamações** | `statusSist` = MEDA (medida aberta) mantém a reclamação na lista | A medida não aparece ou não fecha; **o SLA fica errado** | SLA em **horas e minutos**: alertas em −1 dia, −1 h e −30 min; vencimento arredondado às 0, 8, 12 e 18 h |
| **Responsável** | Responsável da operação 0040 | Responsável de pagamento não aparece | — |
| **Cancelamento** | Interno; o efeito aparece na origem (ENTE/ENCE e cancelada) | — | — |
| **Wall** | Espelha as filas acima | Mesmo atraso das filas | — |

**Mudanças de status mais críticas, se atrasarem (ordem de impacto):**
1. ENTE/ENCE da ordem: a **tácita de ADS** pode disparar indevidamente, e Encerramento e Pagamento ficam abertos e vermelhos.
2. `nstats` 46–50 e `dt_status`: o relógio da **tácita de aprovação** (2 dias úteis) começa tarde ou o item sai da fila.
3. `nstats` 20, 11, 51, 98, 99: Obras Liberadas continuam bloqueando Análise, Responsável e Contratação.
4. Operações 0030/0040/0050 (CONF, LIB, CNPA, JBFI LIB): Fiscalização, Medição e Pagamento ficam invisíveis ou RED em 12 h e 24 h.
5. `nstats` 27/28 e `dhStat`: aderência e TMEP distorcidos.
6. `days_left` e `dt_vencimento`: prazo da OV congelado ou errado.
7. `statusSist` = MEDA: reclamação não entra ou SLA errado.
8. `fimReal` da operação 0020: classificação do Encerramento errada.

---

## 6. Latência e frequência derivadas das regras

| Domínio | Frequência requerida (planilha) | Cadência atual | O que a regra do SICODE exige |
|---|---|---|---|
| ADS | 30 min | 30 min | Status da ordem correto antes do corte das 00:05 |
| OV | 1 h (planilha); **máx. 2 h (requisito CIP)** | 2×/dia completa + integridade horária; defasagem de até ~24 h para OV nova | Relógio da tácita de aprovação e contagem de prazo partem de `dt_status`: atraso de horas distorce a contagem |
| Ordens, D5 | 3 h | ~2–3 h (ordens) | Bloqueios de 12 h e 24 h tornam atrasos maiores que isso visíveis como "vermelho" |
| EP, Operações, Responsáveis | 3 h | 1 h (EP); ~2–3 h (operações) | Idem |
| Reclamações | 3 h | 1 h | SLA em horas e minutos; alertas a −1 h e −30 min |
| Serviços, Capex, Materiais, Medição | D-1 | sem consumo | — |

**A cadência da OV está abaixo do requerido**: a carga completa roda 2×/dia, enquanto a planilha pede 1 h e o requisito da CIP é de no máximo 2 h. Na apresentação, passar de 24 h para 2 h reduz em **92%** o tempo em que uma OV nova fica sem visibilidade.

---

## 7. Prazo regulatório e justificativa financeira da Base OV

Fonte: apresentação da CIP (jul/2026). Valores **não verificados** por mim.

**Por que a OV é a base crítica.** A OV é o documento que inicia o fluxo operacional e o acompanhamento dos prazos regulatórios: pedido do cliente → OV criada (carrega regra, prazo e rastreabilidade) → gestão operacional da CIP → **prazo regulatório (o relógio corre até a solução ou o retorno)** → impacto no cliente e financeiro. Quanto maior o intervalo entre as atualizações, mais tempo uma OV nova fica indisponível para acompanhamento e menos tempo resta para atuar antes do vencimento.

| Indicador (apresentação) | Valor |
|---|---|
| Aderência ao tempo de protocolo, ES (mai/2026) | 85% (meta > 95%) |
| Reclamações/ouvidorias fora do prazo (mai/2026) | 1,4% (meta 0,5%) |
| Pré-análise, ES/SP | 2.492 análises/mês; tempo médio 3 dias |
| Fluxo reverso, ES/SP | 1.293 análises/mês; tempo médio 11,5 dias |
| Transgressões pagas pela CIP em 2025 | R$ 990,9 mil (ES R$ 927,5 mil; SP R$ 63,4 mil) |
| Transgressões pagas em jan–abr/2026 | R$ 174,3 mil (ES R$ 103,3 mil; SP R$ 71,0 mil) |
| Meses críticos no ES em 2025 | out/25 R$ 175,0 mil; nov/25 R$ 168,8 mil |

**Fator X (novo desenho regulatório).**
- Vale a partir dos reajustes e revisões de **2027**, avaliando o desempenho de **2026 contra 2025**.
- Serviços executados **fora do prazo** entram no componente **Q (Qualidade Comercial, ISFP)**. Ouvidoria ANEEL e consumidor.gov.br reforçam o componente **S (Satisfação)**.
- Componente S: benefício de até +1,5% e penalidade de até −2,5% da Parcela B.
- Componente Q: ISFP abaixo de 1% pode gerar benefício; entre 1% e 2% pode gerar penalidade de até 2% da Parcela B.
- Para a EDP ES em 2025, a apresentação cita IFSP de 25,9% e penalidade de R$ 11,5 milhões em Qualidade Comercial.

**Requisito resultante.** A Base OV deve ter **atualização máxima de 2 h**, permitir atuação preventiva sobre OVs com risco de vencimento, dar informação confiável para os indicadores regulatórios e apoiar a mitigação de reclamações e transgressões.

**O que isso muda no desenho.**
- A latência da OV passa a ter **justificativa regulatória**, não só operacional. O prazo de 2 h vale para a **chegada da OV nova e da mudança de status**, que é o que inicia e move o relógio.
- A apresentação cita "prazos regulatórios dos serviços comerciais" sem listar os prazos em dias nem a norma de cada um. **Os prazos que o SICODE calcula** (ADS, tácita, medição, aderência) continuam sem base normativa no código; a única citação é a REN ANEEL 1000/2021, art. 67, em cartas, que não é prazo de processamento.
- Atraso de status continua gerando risco indireto: aprovação ou ADS **tácitos indevidos**, ou item que nunca entra na fila.

---

## 8. Premissas e riscos para o desenho

1. **Chave e data de modificação por objeto** (nota, ordem, operação, OV). Sem isso, a carga continua sendo "tabela inteira" (seção 3.3).
2. **Remoções e cancelamentos** precisam vir no incremental: o `upd_baseEP` cancela localmente a nota que sumiu da origem.
3. **Transição de status com data/hora** (`dhStat`, `numStat`, "transição") preservada na ordem em que ocorreu. A reconstrução de histórico depende disso.
4. **Normalização da nota e da ordem**: a origem entrega com e sem zeros à esquerda e com caracteres invisíveis. Manter o campo bruto e o normalizado evita duplicidade.
5. **Duas regiões** (ESCE e BAND) e ambientes distintos (EP1, EP2, P40) devem ser preservados por empresa.
6. **Dados pessoais**: responsáveis e usuários de operação trazem nome e matrícula (CMDB marca "Personal Data").
7. **Verificar a sincronização de SP**: nos logs de 14 dias, "Base Ordens e Operações" falhou em 98 de 98 execuções e a de reclamações teve erro em 336 de 336. Pode afetar a leitura dos números de SP.

---

## 9. Pendências de informação

| # | Pendência | Quem fornece |
|---|---|---|
| 1 | Confirmar o filtro de cada região (o ES guarda 97% das ordens da origem) | CIP / DGU |
| 2 | Base normativa e prazo em dias de cada serviço comercial (ADS, tácita, aprovação, medição, reclamações); confirmar que o requisito de 2 h vale para OV nova e mudança de status | Negócio (CIP/UND) |
| 2b | Validar os números financeiros e de desempenho da apresentação antes de citá-los externamente | Negócio (CIP/UND) |
| 3 | Confirmar demanda real para Serviços, Capex, Materiais e Medição | Negócio |
| 4 | Data de modificação por objeto disponível no Datahub | Arquitetura / DGU |
| 5 | Mapear Custos, PEP, WPA e `baseDD` às transações SAP exatas | Time do SICODE |
| 6 | Volume da ADS na origem (`cipqa`), sem métrica hoje | CIP |
