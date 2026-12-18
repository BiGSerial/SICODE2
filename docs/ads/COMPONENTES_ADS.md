# Componentes da ADS (parceira × fiscal)

A aba **"ADS"** da planilha do informe final vira linhas no banco (ordem × operação × material), para a Medição/Pagamento
comparar o que a parceira informou com o que o fiscal devolveu. Só **informe final** (`work_reports`); parcial fica de fora.

## Tabelas

| Tabela | O que guarda |
|---|---|
| `ads_operations` | Catálogo de operações (código 2000, 2010…, descrição). Um registro por código. |
| `ads_materials` | Catálogo de materiais (código SAP, descrição, unidade). Um registro por código. Descrição vazia na planilha não apaga a do catálogo. |
| `ads_extractions` | Uma leitura de um arquivo: informe, origem (`partner`/`fiscal`), arquivo, `version`, `is_current`, `sha256`, ordens, totais, quem processou. Na leitura do fiscal, `against_partner_extraction_id` diz contra qual versão da parceira ela vale. |
| `ads_items` | Linhas da leitura: ordem (do Check-list), operação, material, planejado, aplicado, adicionado, removido, valor, unitário. |
| `ads_fiscal_keeps` | "Vale a mesma" do fiscal: a ADS que ele entregou continua valendo contra uma versão nova da parceira (justificativa ≥ 20 caracteres). |
| `ads_comparisons` | Decisão da Medição sobre um par de versões: `checked` (Conferido) ou `correction` (RI ao fiscal). |

## Leitura (`App\Services\Ads\AdsWorkbookReader`)

- Abre o .xlsx como zip e lê só o XML das abas "ADS" e "Check-list" (fotos e demais abas não são descompactadas): ~0,1 s e 7 MB numa ADS real de 5,7 MB.
- Usa o valor que o Excel salvou calculado (não recalcula fórmula).
- **Só as colunas visíveis da aba ADS, de "Oper." a "Valor"**, achadas pelo cabeçalho da linha 1: Oper., Descrição da Operação, Código, Descrição, Unid., Planejado, Aplicado, Adicional, Devolvido, Valor. Colunas ocultas no arquivo (`<col hidden>`: Item, Valor Serviço, OrdemOper., o segundo Planejado, Ordem, Valor Material) e as anteriores a Oper. (ID) não são lidas: no modelo da EDP elas vêm copiadas de outra obra. **Exceção:** campo que não existe em nenhuma coluna visível é lido da coluna oculta de mesmo nome (no modelo de SP, ex. ADS_IFINAL_17527370, a "Valor" vem oculta); a visível sempre ganha, e Ordem/OrdemOper. nunca são lidas. Obrigatórias: Oper., Código, Planejado, Aplicado, Valor. A planilha do fiscal pode ter colunas a mais.
- **Operação composta:** a parceira às vezes junta item ou ordem ao código ("180-2000", "190-2000", "2000-180", "2000-0180", "OP 2000"). Vale o grupo de 4 dígitos: o já escrito limpo em outra linha da aba; sem ele, o que não começa com 0 ("0180" é o Item). 3 dígitos nunca é operação; sem grupo de 4 dígitos fica o que veio (`AdsWorkbookReader::operation`).
- **"Valor" com erro na planilha** (`#VALUE!`, `#N/A`): o total é calculado por Aplicado × preço unitário da própria planilha ("Valor Material" ou, nos serviços, "Valor Serviço"); sem preço, a linha fica **sem valor** (`ads_items.total_material` NULL, nunca zero). Na comparação ela compara só a quantidade, fica fora dos totais e o modal avisa quantas são. Célula vazia continua zero.
- **Leitura tolerante:** as colunas são achadas pelo nome, em qualquer ordem; o cabeçalho é procurado nas 15 primeiras linhas (a que reconhece mais colunas); nomes comparados sem acento, pontuação ou maiúscula e com sinônimos (ex.: Operação/Op → Oper.; Cód. Material/Material → Código; Qtd Planejada/Previsto → Planejado; Qtd Aplicada/Executado → Aplicado; Valor Total/Total → Valor; lista em `AdsWorkbookReader::HEADERS`). Aba aceita como "ADS", "ads", "ADS (2)"; Check-list como "Check-list"/"Checklist". Nome repetido em duas colunas visíveis: vale a primeira. Falta de obrigatória: a recusa diz qual (DES-600).
- Linha válida = código de material preenchido; vazio e `#N/A` ficam de fora (a aba tem ~1.000 linhas de fórmula).
- **Adicional/Devolvido** vêm com sinal (`J = I − H`, `K = H − I`): a parte positiva de cada um é a quantidade adicionada/removida.
- **Unitário (custo base do processo)** = valor ÷ (planejado + adicionado − removido); nulo quando o divisor é 0. O preço da aba "MaterialServico" não é usado.
- **A ordem é a "Ordem/Diagrama" do Check-list (G11)**, a que a pessoa preenche. Com uma ordem, todas as linhas são dela; com mais de uma, as linhas ficam sem ordem (a aba ADS não diz de qual é cada linha).

## Validação (`AdsExtractionService`)

- Conferência da obra: a ordem do Check-list (G11) tem de ser do informe (se o informe não lista ordens, da Nota); a recusa diz qual ordem veio e qual é a do informe (DES-602). Sem ordem no G11, a Nota/OV (G4) ou o Nº Projeto (G9) tem de trazer a Nota (DES-601).
- O "X" de parcial (W7) também não é confiável; o "final" vem do informe ao qual a ADS é ligada.
- Recusas com código `D{UF}-600…606` (`docs/ERROS.md`).

## Versões e reenvios

- Arquivo novo da mesma origem, no mesmo informe → nova versão atual; a anterior fica (`superseded_by`). Nada é apagado.
- Mesmo arquivo (sha256) → devolve a leitura existente.
- Reinforme (informe rejeitado, novo informe) → recomeça na versão 1 do informe novo; nunca mistura informes.
- Situação do fiscal (`fiscalStatus`): `missing`, `outdated` (a parceira mandou versão nova depois da entrega do fiscal; o fiscal decide entre "Vale a mesma" e ADS nova) ou `ok`.

## Comparação (`AdsComparisonService::diff`)

Chave ordem + operação + material (linhas repetidas somadas). Situação por linha: `equal`, `changed` (aplicado ou valor
diferente), `only_partner`, `only_fiscal`. Totais gerais e por operação. Linhas divergentes primeiro.

## Processamento

`App\Jobs\Ads\ExtractAdsComponentsJob` (fila): lê o arquivo pelo `FileStorageService::temporaryLocalCopy`, extrai e,
em recusa de regra, avisa quem enviou por `SystemNotification` com o código.

## Onde entra no fluxo

1. **Parceira** — ao enviar o informe final (`Partner\Forms\ReceiveAdsfomrm`), a ADS dela é extraída na fila (`ExtractAdsComponentsJob`), sem atrasar o envio. Recusa vira notificação com o código.
2. **Fiscal** — card "Entrega da ADS" no encerramento da Fiscalização (`Services\Supervision\Forms\AdsDelivery`): a planilha é lida na hora e só é guardada se for aceita (`ADS_FISCAL_<nota>_N00x`, ligada à produção). É **passo obrigatório** do "Para encerrar" no 1º ciclo do informe final com "Fiscalizado sem/com pendências"; rejeição, parcial e retorno de D5 não exigem. Quando a parceira reenvia a ADS depois (`outdated`) ou a Medição pede correção (`correction`), o fiscal decide: ADS nova ou "Vale a mesma" (justificativa ≥ 20 caracteres). No RI de Fiscalização, o passo só aparece se houver correção da ADS pendente.
3. **Medição** — **não** faz parte do encerramento nem trava a Medição. Na lista "Obras com você" da Medição, o botão "Comparar ADS" está em toda linha de informe final, em qualquer situação (ativo, cancelado, D5 de 2º ciclo, legado); só a parcial não tem (a decidir no futuro). Ele abre o modal `Services\Payment\AdsCompare` (`<x-ops.modal tour="ads-comparar">`):
   - **ADS da parceira:** sempre a planilha anexada ao informe (`Adsform → adsforms_files`, a mais nova); não se escolhe;
   - **ADS do fiscal:** a entregue na Fiscalização (`ads_extractions.channel = delivery`), fixa; sem entrega (legado), cai para as planilhas do Excel que a Fiscalização enviou na Nota (`files.service_id` da Fiscalização ou anexadas a uma produção de Fiscalização), à escolha, e pode ser trocada (nova versão, `channel = manual`). Se o fiscal entregar depois, a entrega passa a valer;
   - "Processar" lê sob demanda o que ainda não foi lido (o mesmo arquivo não vira versão nova);
   - **Tácita** (`adsforms.tacit`, sem ADS da parceira): não há comparação. O modal mostra só a ADS do fiscal (linhas, custo unitário e total), sem "Conferido" nem correção, e o Excel sai só com ela. `paymentStatus = tacit`;
   - "Conferido" registra a decisão (`ads_comparisons.decision = checked`);
   - "Pedir correção ao fiscal" fecha o modal e abre o pedido de RI (`InternalReturns\Request`) para a Fiscalização, com as diferenças no texto. A correção só é gravada **quando o RI é aberto**, na mesma transação e com o id do RI; desistir do pedido não grava nada. A pausa da Medição até o fiscal entregar é a regra do próprio RI;
   - "Exportar Excel" gera o arquivo na fila (`ExportAdsComparisonJob`; abas Comparação, Por operação e Controle Exportacao).

## Origem da leitura (`ads_extractions.channel`)

`auto` (envio da parceira, na fila) · `delivery` (Entrega da ADS na Fiscalização) · `manual` (processada na Medição). A mesma planilha já lida e depois entregue pelo fiscal passa a `delivery`.

## Situações

- Fiscal (`AdsExtractionService::fiscalStatus`): `missing` · `correction` (correção pedida e ainda sem resposta) · `outdated` (parceira reenviou depois da entrega) · `ok`.
- Comparação (`AdsComparisonService::paymentStatus`): `none` (sem ADS do fiscal) · `tacit` (sem ADS da parceira; vale a do fiscal) · `partner_missing` · `fiscal_pending` · `pending` (há diferença sem "Conferido") · `ok`.

## Log no SQL Server (`dbo.log_ads_itens`)

Uma linha por linha lida da ADS, de todas as versões, criada por `docs/sql/log_ads_itens.sql` e publicada por `sicode:sync-log-ads-itens` (`App\Console\Commands\SqlLog\SyncAdsItensToSqlServer`): de hora em hora (:22) as leituras alteradas nas últimas 2 h, e completo às 01:22 (que também remove do log o que saiu da origem).

- `origem` (Parceira | Fiscal) é de quem é o arquivo, onde quer que tenha sido processado; `canal` é só onde foi processado (Fila, Entrega do fiscal, Medição).
- `is_current = 1` é a leitura vigente de cada origem; `sem_valor = 1` com `total_material` nulo é a linha cuja "Valor" veio com erro na planilha.
