# SICODE × ISU/SAP — Subsídio para análise arquitetural (Datahub Distribuição BR)

Resposta ao e-mail da arquitetura (consumo de dados do ISU pelo SICODE, via Datahub, sem acesso direto a EP1/EP2).
Fontes: planilha *Mapeamento das Transações e Tabelas – Bases CIP*, ficha CMDB (SICODE-BR), código do SICODE (`app/Console/Kernel.php`, `app/Console/Commands/Update/*`, `app/Models/Edp_depc/*`) e banco de desenvolvimento (snapshot).

> **Como ler os números.** Os volumes abaixo vêm do banco de **desenvolvimento** (região ES, `sicode`). É um retrato, com lacunas (jun–jul/2026 sem carga e um pico de reimportação em ago/2026). Servem como **ordem de grandeza**; os valores de produção devem ser confirmados. A volumetria na **origem** (tabelas `edp-depc`/SAP) não está disponível no dev (`sqlsrv_source_metric_snapshots` vazia) e precisa ser extraída pelo time de CIP/Datahub.

---

## 1. Resumo para colar no e-mail

**1. Objetivo de negócio.** O SICODE (Sistema de Controle de Demandas, área CIP/UND) controla, rastreia e mede a produtividade do ciclo de obras e demandas técnicas da distribuição: da nota/OV de origem até ordem, projeto, execução, medição, pagamento e encerramento. Os dados SAP são a **fonte de verdade** de notas, ordens, operações, PEPs, responsáveis e custos. O SICODE só acrescenta fluxo, prazo, responsável e evidência em cima deles.

**2. Processos suportados** (detalhe na seção 3): ADS e confirmação tácita, Base OV (prazos/aderência), análise e viabilidade, informe e fiscalização, pagamento (Lista para Pagamento), reclamações, encerramento de ordens (ENTE/ENCE/cancelamento), pendências/RI entre áreas, painéis gerenciais e Wall (monitoramento em tela cheia).

**3. Latência aceitável.** Hoje o SICODE consulta a base intermediária `edp-depc` (SQL Server, alimentada pela CIP) em ciclos de **15 min a 24 h**, conforme o domínio. A necessidade requerida é a da planilha de mapeamento: **30 min** para ADS, **1 h** para Base OV, **3 h** para Ordens/Notas/D5/Operações/Reclamações, **D-1** para Serviços, Capex, Materiais e Medição.

**4. Volume.** ~**0,7 milhão de notas**, ~**77 mil ordens** (23 mil abertas), ~**370 mil operações** (138 mil em ordens abertas), ~**58 mil reclamações**. Crescimento: ~**9,4 mil notas/mês**, ~**1,4 mil ordens/mês**, ~**900 relatórios de obra/mês**. Detalhe na seção 4.

**5. Frequência.** **Intradiária (horária ou melhor)** para ADS, OV, notas EP e reclamações. **A cada 2–3 h** para ordens e operações. **Diária (D-1)** para o restante. **Não é near real time.**

**6. Exigência de tempo real.** **Não há.** Nenhum processo do SICODE exige atualização em tempo real. Prazos de confirmação tácita e de OV são medidos em **dias**, e o SLA mais curto é o do ADS (30 min), de natureza operacional. *Não localizei no código referência a obrigação regulatória de tempo real; a área de negócio deve confirmar se há norma específica (ex.: ANEEL) sobre prazos de ADS/tácita.*

---

## 2. Situação atual da integração

- O SICODE **não acessa EP1/EP2 diretamente**. Lê tabelas já materializadas no SQL Server `edp-depc` (conexão `sqlsrv1`) e no `cipqa` (`sqlsrv3`, ADS), mantidas pela CIP. Ou seja, o SICODE já é consumidor de uma camada intermediária, e a migração é trocar essa fonte pelo Datahub.
- A leitura é **somente leitura**, em lotes (`chunk` de 500 a 2.000 linhas), com *upsert* no MySQL do SICODE. A escrita no SQL Server é só de logs de auditoria, não de dados SAP.
- Agendamento centralizado em `app/Console/Kernel.php`, com execução sequencial (o próximo passo só roda se o anterior terminar com sucesso).
- Há duas regiões (ES e SP), com bancos e deployments separados. A planilha lista cada base por empresa (ESCE = ES, BAND = SP).

### 2.1 Quanto cada leitura traz por execução

| Comando (SICODE) | Lê da origem | Escopo por execução |
|---|---|---|
| `upd_baseEP` | `BaseEP` | **Tabela inteira**, todo ciclo, e cancela localmente notas EP que sumiram da origem |
| `upd_baseOrder` | `BaseOrder` | Todas as ordens (chunk de 2.000) |
| `upd_baseOperation` | `BaseOperation` | Só ordens **não encerradas** (statusSist ≠ ENT%/ENC%): ~23 mil ordens → ~138 mil operações |
| `operation-resp-upd` | `BaseOperationResp` | Responsáveis das operações (~71 mil registros locais) |
| `upd_baseov --full` | `BaseOV` | OVs com `ultimoStatus = 1`; versão `--prazos` recalcula prazos |
| `upd_protest` / `upd_protestList` | `BaseProtest` | Reclamações; lista MEDA em separado |
| `sync-peps` | `Pep` | Elementos PEP (chunk 1.000) |
| `upd_costs_mot`, `viab-values` | `BaseCosts` | Custos usados em viabilidade, ADS tácito e custo de serviço da ordem |
| `upd_wpa` | `Wpaupdstatus` | Status de WPA |
| `sync_ads_requests` | `cipqa` (ADS) | Solicitações ADS |

**Ponto de atenção para o desenho:** `upd_baseEP`, `upd_baseOrder` e `upd_baseov --full` fazem **leitura completa** e não incremental. Com ingestão incremental no Datahub (por data de modificação), o consumo cai de "toda a base por ciclo" para "o delta". Isso exigirá um campo de data/hora de alteração por objeto.

---

## 3. Atividades do SICODE impactadas por cada base

| Prioridade | Base / transação SAP (planilha) | Cadência atual no SICODE | Atividades do SICODE que dependem |
|---|---|---|---|
| **1** | **ADS** ES/SP (CNS47, CN52N, SP01) | Sync ADS a cada 30 min; geração tácita diária (00:05) | Pedido de ADS, **confirmação tácita**, painel/Wall de ADS, relatórios de ADS solicitado |
| **1** | **Base OV** (SQ00 / ZPMRL, ZDSRL, VA03, VA02, ZPSRL) | Carga completa 05:05; recálculo de prazos 12:05; integridade de hora em hora (09–21 h) | Análise, viabilidade, **prazo de projeto** e aderência (TMEP), histórico de fases da OV, Obras Liberadas por Órgão Externo, Wall |
| **2** | **Base de Ordens** (IW38) | 7×/dia (05:30, 08, 10, 12, 14, 16, 20) | Controle de ordens, produção, **Encerramento** (detecta ENTE/ENCE/cancelamento 20 min após cada carga), custo planejado/realizado |
| **2** | **Base D5** (IW28) | D5 é fluxo próprio do SICODE; a base serve à migração e à conferência | **Informe, fiscalização e pagamento** (Despacho), consulta geral D5 |
| **3** | **Notas EP** (IW28) | De hora em hora (09:20 às 21:20) | Cadastro e status de notas EP, cidades/GPM, cancelamento por ausência na origem |
| **3** | **Operações** (CN47N) e **Responsáveis** (CN48N) | Junto com Ordens (7×/dia) | Atribuição por responsável, painel da equipe, produtividade, tela Responsável, `fix-operation-order` (10 h e 17 h) |
| **4** | **Reclamações** (IW67) | De hora em hora (:10) | Módulo Reclamações (prazo/SLA, MEDA), Wall de Reclamações |
| **4** | **Serviços** (CN52N: RESB/ESLL/ESLH) | Não localizei consumo direto no código | A confirmar |
| **5** | **Capex** (CJI3), **Materiais** (MB51/MB52/MB25), **Medição** (ZMM300/80/38) | Não localizei consumo no código | Medição/pagamento usam dados próprios do SICODE; **confirmar com o negócio se há demanda nova** |

Também dependem das cargas SAP: Home ("Meu painel"), Painel da equipe, Dashboard de atividade, Qualidade (N2→N1→Desenhista), módulo Jurídico (importação R3 própria, fora desta lista) e todas as exportações Excel por job.

> Itens "a confirmar" são os que a planilha lista e o código atual **não** consome. Se forem requisito novo, entram como ingestão adicional no Datahub, e não como migração do que existe.

---

## 4. Volumetria (banco de desenvolvimento)

### 4.1 Estoque

| Entidade (tabela) | Registros | Observação |
|---|---:|---|
| Notas (`notes`) | **~723 mil** | 673 mil OV (type 2) + 50 mil EP (type 1); 292 mil não canceladas e ≠ 99 |
| Ordens (`orders`) | **~76,9 mil** | 23.055 abertas; 53.812 encerradas (ENT/ENC) |
| Operações (`operations`) | **~369 mil** | **~138 mil** em ordens abertas |
| Responsáveis de operação (`operation_resps`) | ~71 mil | |
| Reclamações (`protests`) / medições (`med_protests`) | ~58 mil / ~75 mil | |
| Produções (`productions`) | ~400 mil | Registro de produtividade dos usuários |
| Análises (`analises`) | ~408 mil | |
| Viabilidades | ~24 mil | |
| Relatórios de obra (`work_reports`) | ~19 mil | |
| Fluxos de informe (`note_inform_flows`) | ~21 mil | |
| WPA (`wpas`) | ~1,6 milhão | |
| Linhas de histórico da nota (`notetimelines`) | ~768 mil | |
| Arquivos anexos (`files`) | ~224 mil | ~63 MB só de metadados |
| Usuários cadastrados | 335 | |
| Cidades / PEPs | 75 / 0 no dev | A carga de PEP não estava populada no dev |

Maior tabela do banco: auditoria (`audits`, ~1,1 milhão de linhas, ~2,5 GB). O banco tem 209 tabelas. Não é dado SAP.

### 4.2 Crescimento (novos registros por mês, nov/2025–mai/2026)

| Entidade | Média/mês | Faixa |
|---|---:|---|
| Notas | **~9,4 mil** (~450 por dia útil) | 7,2 mil a 11 mil |
| Ordens | **~1,4 mil** | 0,96 mil a 1,6 mil |
| Relatórios de obra | **~0,9 mil** | 0,6 mil a 1 mil |
| Produções (mai/2026) | ~11,5 mil | |
| Reclamações (mai/2026) | ~0,5 mil | |

Atualização de registros existentes é muito maior que a criação. É isso que a carga incremental precisa capturar (mudança de status de nota/ordem, operação concluída, troca de responsável).

### 4.3 Carga por ciclo, tomando o SICODE como consumidor

| Domínio | Execuções/dia | Registros lidos por execução (hoje) | Registros se for incremental (estimativa) |
|---|---:|---|---|
| Notas EP | 13 | ~50 mil (tabela inteira) | centenas |
| Ordens | 7 | ~77 mil | centenas a poucos milhares |
| Operações | 7 | ~138 mil (ordens abertas) | milhares |
| OV | 2 (+ integridade horária) | base inteira com `ultimoStatus = 1` | milhares |
| Reclamações | 24 | base MEDA/numOrdenacao | centenas |

A coluna "incremental" é **estimativa a validar**. Depende de a origem expor data de modificação. Hoje o SICODE não tem esse dado, e por isso relê tudo.

### 4.4 Para dimensionar o Datahub

- A janela de histórico útil é **2024-04** em diante para ordens e **2009** em diante para notas. Se o Datahub puder limitar a carga inicial (ex.: últimos 2–3 anos mais tudo que estiver em aberto), o volume inicial cai de forma relevante: 53 mil das 77 mil ordens já estão encerradas.
- Em produção, ES e SP têm bancos separados. O volume total pode ser **aproximadamente o dobro** do ES, se a operação de SP tiver porte semelhante. **A confirmar.**

---

## 5. Frequências: requerida × atual

| Prioridade | Base | Frequência requerida (planilha) | Cadência atual do SICODE | Observação |
|---|---|---|---|---|
| 1 | ADS ES/SP | 30 min | 30 min | Mais crítica |
| 1 | Base OV ES/SP | 1 h | 2×/dia (completa) + integridade horária | Hoje abaixo do requerido para prazos |
| 2 | Ordens, D5 | 3 h | ~2–3 h (ordens); D5 sem carga recorrente | |
| 3 | Notas EP, Operações, Responsáveis | 3 h | 1 h (EP); ~2–3 h (operações) | |
| 4 | Reclamações | 3 h | 1 h | |
| 4–5 | Serviços, Capex, Materiais, Medição | D-1 | Sem consumo localizado | |

---

## 6. Premissas e riscos para o desenho

1. **Substituir a fonte, não o consumidor.** O SICODE já lê de uma camada intermediária; basta apontar os `Edp_depc\Base*` para o Datahub, mantendo colunas e nomes ou com uma camada de tradução.
2. **Chave e data de modificação por objeto**: nota, ordem, operação, OV. Sem isso a carga continua sendo "tabela inteira".
3. **Remoções/cancelamentos na origem.** O `upd_baseEP` cancela localmente a nota que deixou de existir na origem; o Datahub precisa sinalizar exclusão/cancelamento no incremental.
4. **Normalização da nota/ordem.** A origem entrega o número com e sem zeros à esquerda e com caracteres invisíveis (corrigidos recentemente no SICODE). Manter o campo bruto e o normalizado no Datahub evita duplicidade.
5. **Duas regiões**: ES (ESCE) e SP (BAND) com cargas separadas, e **EP1/EP2/P40** como ambientes distintos na planilha. O Datahub precisa preservar essa distinção por empresa.
6. **Identificadores de usuário/responsável** (`CRHD`, `AFVC`) cruzam com a hierarquia do SICODE. Mudança de formato quebra a atribuição.
7. **Dados pessoais**: a ficha CMDB marca "Personal Data = Yes/TBD" (usuários internos e responsáveis). O consumo de SAP traz nomes de usuário e responsável.

---

## 7. Pendências de informação (para fechar a resposta)

| # | Pendência | Quem fornece |
|---|---|---|
| 1 | Volume **na origem** (SAP/`edp-depc`) por base, ES e SP | CIP / DGU |
| 2 | Volumes de **produção** do SICODE (o dev é um retrato) | Time do SICODE (rodar contagem em produção) |
| 3 | Confirmar se há norma/prazo regulatório que exija atualização mais curta que as acima | Negócio (CIP/UND) |
| 4 | Confirmar demanda real para Serviços, Capex, Materiais e Medição | Negócio |
| 5 | Data de modificação disponível por objeto no Datahub (viabiliza incremental) | Arquitetura/DGU |
| 6 | Mapear `upd_costs_mot` e `upd_wpa` às transações SAP exatas | Time do SICODE |
