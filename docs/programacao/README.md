# Programação de obras

Etapa entre a **Contratação** e o **Informe de obra**: toda ordem contratada e liberada no SAP recebe uma programação antes de ser executada e informada. Substitui o lançamento manual feito fora do SICODE.

É um **módulo próprio** (tabelas e telas próprias, como a Qualidade). Não usa a fila nem o despacho das atividades e não grava em `productions`: uma Production aberta impediria outras atividades de assumir a mesma Nota. A atividade **Programação** em `services` existe só para dar acesso pelo cadastro do usuário (quem programa, seção 4).

## 1. Situação

| Fatia | Entrega | Situação |
|---|---|---|
| 1. Base e leitura | Tabelas, regra de entrada e saída, papéis, caixa "Sem programação" com Excel, responsáveis por regional | Feita |
| 2. Tela da obra | Grade de programação manual, alterar, reprogramar com restrição, confirmar execução, cancelar, histórico, catálogos de tipo de serviço e motivo de restrição | Feita |
| 3. Envio e aprovação | O programador envia obras da carteira para a parceira; a parceira propõe as datas no SICODE; o programador aprova (em lote ou linha a linha), ajusta e aprova, ou devolve para nova data; acompanhamento "Enviadas à parceira" com o prazo contra o vencimento | Feita, falta validar com a operação |
| 4a. Retorno da execução | A obra fica com a parceira até somar 100% executado; a parceira informa a execução de cada data e o programador confirma ou devolve; parcial volta para ela propor o restante; abas "Execução para confirmar", "Sem retorno" e "Aguardando informe"; no portal, a tela da obra (a parceira digita o % executado na grade) e a aba "Informe de obra" | Feita, falta validar com a operação |
| 4b. Painel e trava | Painel por situação e contagem de equipes (RF01 a RF03); trava do informe (desligada, aviso ou bloqueio) | A fazer |

A fatia 1 **só lê** o que já existe. Ela não muda Contratação, Informe, Encerramento nem o portal da parceira.

### Fluxo (decidido em 16/12/2026: tudo pelo SICODE, sem planilha)

1. **Carteira:** a caixa "Sem programação" é a carteira da equipe. A parceira nunca a vê inteira.
2. **Envio:** o programador escolhe as obras que quer programar e as envia à parceira da obra (a da contratação mais recente). A obra fica "Aguardando a parceira".
3. **Proposta:** a parceira vê só as obras enviadas a ela e propõe, no SICODE, a data e os dados da programação.
4. **Aprovação:** a proposta aparece para o programador na tela da obra e em "Enviadas à parceira" (aba Para aprovar). Ele aprova em lote ou linha a linha, e só então ela vira programação **oficial** e a obra sai de "Sem programação". Se precisa, **ajusta e aprova** (data, horário, serviço, percentual, equipes): vale a grade dele, e a proposta da parceira fica no histórico como "Aprovou com ajuste". Se a data não serve, ele devolve com o motivo e a parceira propõe outra.
5. **Retorno:** a parceira informa a execução na **mesma grade das programações** (decidido em 16/12/2026): no portal, ela abre a obra e, a partir do dia programado, digita o % executado na linha da data e, abaixo do programado, o que aconteceu. Na lista, a obra com data a informar mostra o botão "Informar execução", que abre a grade. O informe só vale depois que o programador **confirma** ("Enviadas à parceira", aba Execução para confirmar, ou "Executar" na tela da obra, que já vem com o valor da parceira); se foi parcial, ele classifica a restrição. Se o informe está errado, ele **devolve** com o motivo e a parceira informa de novo. Data passada (mais a tolerância `work_schedule.no_return_days`) sem informe = **Sem retorno**.
6. **Várias datas:** a obra continua com a parceira enquanto o executado confirmado não soma 100%. Execução parcial, cancelamento ou falta de data para uma parte devolvem a obra para "Esperando a sua data", com "Falta programar N%", sem novo envio. O programador também pode programar direto: o pedido acompanha a grade (`WorkScheduleRequestSync`).
7. **Informe de obra:** com 100% executado e confirmado, o pedido fica **Concluído** e a obra aparece como **Aguardando informe** para o programador e na aba **Informe de obra** do portal, com o botão para o Informe de obra que já existe. Sai quando a parceira envia o informe (a Ordem deixa o universo da Programação).

### Acompanhamento: o que o programador precisa saber

| Pergunta | Onde |
|---|---|
| O que eu ainda não mandei para a parceira? | Carteira ("Sem programação"), cartão **Não enviadas** |
| O que eu mandei e a parceira ainda não programou? | Cartão **Aguardando a parceira** da carteira, ou "Enviadas à parceira", aba Aguardando a parceira (com a última devolução e o vencimento) |
| O que a parceira programou cabe no vencimento? | Cartão **Para aprovar** da carteira (selo de prazo) e "Enviadas à parceira", abas Para aprovar e Programadas, com o filtro **Após o vencimento** |
| A parceira executou? | "Enviadas à parceira", abas **Execução para confirmar** (o que ela informou) e **Sem retorno** (a data passou e ela não informou) |
| O que falta o informe de obra? | "Enviadas à parceira", aba **Aguardando informe** |

**Prazo** (`WorkScheduleDeadline`): a data proposta ou programada contra o vencimento da nota (`notes.dt_vencimento`). Até o vencimento, **No prazo** (verde); depois, **Após o vencimento** (vermelho). Com a obra 100% executada, vale a data da execução: **Concluída no prazo** ou **Concluída após o vencimento**. Na aba Programadas conta a última data oficial em vigor (a obra termina na última). Na aba Aguardando, o filtro mostra as obras cujo vencimento já passou. Sem vencimento, "—". O fim da operação 20 continua como alerta à parte (âmbar), porque é a data da reserva de material (RN03).

Isto substitui a importação da planilha (RF08): a proposta (RF09) nasce na tela da parceira. A classificação da restrição (Parceira, Equipe interna ou Fator externo) continua só com a equipe interna, porque embasa cobranças e multas; a parceira só escreve a explicação.

## 2. Ligar e desligar

O módulo é controlado pela regra `work_schedule.enabled` (`SicodeRules::workScheduleEnabled()`). Em `config/sicode.php` ele vem **ligado no ES** e **desligado no SP** (sem a chave = desligado). Desligado, os dois gates negam a todos, inclusive ao superadm: o menu some e as rotas respondem 403, até para quem estava com a tela aberta.

`system_settings` tem a palavra final e vale na hora, sem deploy. Para desligar no ES (ou ligar no SP):

```bash
php artisan tinker --execute="App\Models\SystemSetting::setValue('sicode.rules.es.work_schedule.enabled', 'false');"
```

Rode a migration **antes** de ligar (as tabelas são novas). Depois do deploy, rode `php artisan queue:restart`: os workers precisam conhecer os gates e o Job novos.

## 3. Quais obras entram e saem

Fonte única: `App\Services\WorkSchedules\EligibleWorksQuery`. A conta é por **Ordem**; a tela mostra uma linha por **obra** (Nota/OV).

| Entra a Ordem que tem tudo isto | De onde vem |
|---|---|
| Liberada no SAP | `orders.statusSist` começa com `LIB` |
| Não cancelada, de Nota não cancelada | `orders.canceled`, `notes.canceled`, pedido de cancelamento `NOTE_FULL` concluído |
| Contratada | operação `0010` com status `CONF…` |
| Com fim planejado | operação `0020` com `fimPlanejado` |

| Sai a Ordem que | Por quê |
|---|---|
| tem a operação `0020` confirmada | já foi executada |
| está em um informe de obra final não cancelado | já foi informada |

As duas saídas não estão escritas no escopo, mas sem elas a caixa traria todas as obras já executadas.

**Sem programação** = Ordem elegível que nenhuma programação **oficial** cobre (`order_work_schedule` → `work_schedules.status = OFFICIAL`). Proposta da parceira ainda não aprovada não conta. Obra programada em parte continua na caixa, só com as Ordens que faltam.

A data de referência é o **fim planejado da operação 20** (o último, quando a obra tem várias Ordens). Cor e atalho usam a mesma faixa: vencido vermelho, até 15 dias âmbar, acima verde.

## 4. Quem vê o quê

Fonte única: `App\Services\WorkSchedules\WorkScheduleRoles`. Gates: `work_schedule.view` e `work_schedule.manage`.

Tudo vem do **cadastro do usuário** (Administração → Usuários), sem tabela própria (decidido em 18/12/2026).

**Entrada (regra padrão, `docs/PADRAO_ACESSO.md`):** só entra quem tem a atividade **Programação** em "Atividades liberadas" com Executar **ou** Despachar marcado. O superadm entra sem ela. As chaves Gestão, Admin, Responsável e Engenheiro **não dão entrada** sozinhas; sem a atividade, a tela responde 403 e a Programação não aparece no menu nem na busca.

| Papel | De onde vem | Vê | Faz |
|---|---|---|---|
| Gestão | a atividade **mais** a chave `management` ou `admin` (o `superadm` dispensa a atividade) | todas as regionais | o que o programador faz, em qualquer regional; abre "Responsáveis por regional" |
| Programador | atividade **Programação** em "Atividades liberadas" com **Executar** marcado (`service_users`), mais o recorte: "Bases de construção associadas" (`user_regions`) e "Empresas sob responsabilidade" (`company_user`) | as obras das bases associadas e as contratadas pelas empresas dele, em qualquer regional | envia à parceira, aprova, ajusta, devolve, programa direto e exporta |
| Responsável | atividade **Programação** só com **Despachar** marcado, mais as "Bases de construção associadas" e as "Empresas sob responsabilidade" (`company_user`). A chave `users.responsible` não conta aqui | as obras das bases associadas e as contratadas pelas empresas dele (qualquer contratação ativa), em qualquer regional | acompanha e exporta; não altera |
| Parceira (`onlyparner`) e contratado (`usesContractDispatch()`) | cadastro do usuário e permissões do portal (`work_schedule.list`, `work_schedule.propose`, `work_schedule.report`) | só as obras que o programador enviou à empresa dela (e às filiais), no portal; nunca a carteira | propõe as datas e informa a execução (o programador confirma) |

- **Engenheiro:** a chave Engenheiro sozinha não dá acesso. O engenheiro que acompanha recebe a atividade só com Despachar.
- **Como liberar o programador:** a atividade nasce pela migration `2026_12_18_100000_provision_work_schedule_service.php`. No cadastro do usuário ela aparece em "Atividades liberadas" para qualquer empresa (EDP, empresa de apoio), mesmo fora das atividades do contrato; só o usuário da parceira não a vê. Adicione a atividade, marque Executar (programa) ou só Despachar (acompanha) e associe as bases, as empresas ou as duas coisas. Para programar só as obras de uma empreiteira, associe só a empresa, sem base.
- **Contratado** (despacho por contrato, como o pessoal da empresa de apoio): entra só como programador, com a atividade e as bases. Não vira Gestão nem responsável aqui.
- "Aplicar atividades do contrato" nunca dá a Programação: ela entra uma a uma, com a dica na linha.
- A atividade não abre fila nem despacho: no topo, a linha PROGRAMAÇÃO é a do módulo.
- O recorte é o mesmo para programador e responsável (bases e empresas, somadas); a diferença é só a ação. Programador sem base nem empresa entra, vê o aviso "Nenhuma base de construção vinculada a você" e não programa. Quem programa e também é responsável soma as duas listas.
- A atividade não vale para a parceira.

Regional = `cities.baseConstrucao` (o mesmo filtro "Regional" das outras listas). A obra chega nela por `notes.nexp` → `cities.rdMunicipio`. Obra de município sem regional só aparece para a Gestão e para o responsável da empresa que a contratou; a tela de responsáveis avisa quantas são.

Contratado com `bypassprod` conta como interno, a mesma regra do despacho.

## 5. Telas

| Tela | Rota | Componente | Padrão |
|---|---|---|---|
| Sem programação (carteira) | `work_schedule.pending` | `WorkSchedules\Pending` | Lista operacional sem cor de linha; cartões Na carteira, Não enviadas, Aguardando a parceira e Para aprovar (filtram a lista); seleção e lote "Enviar à parceira"; a ação da linha é **Abrir** a obra |
| Enviadas à parceira | `work_schedule.sent` | `WorkSchedules\Sent` | Abas Aguardando a parceira, Para aprovar (aprovar em lote, ajustar e aprovar, devolver), Programadas (data, prazo, situação e % executado), Execução para confirmar (confirmar com a restrição, devolver o informe), Sem retorno e Aguardando informe; filtro "Após o vencimento" |
| Portal da parceira · Obras para programar | `partner.work_schedule.index` | `WorkSchedules\Partner` | No portal (`layouts.company`): abas Esperando a sua data (com "Falta programar N%"), Em aprovação, Programadas ("Informar execução" quando uma data chegou; senão "Informe a partir de") e Informe de obra ("Enviar informe"). Cada linha abre a obra. Permissões `work_schedule.list`, `work_schedule.propose` e `work_schedule.report` do portal |
| Portal da parceira · Tela da obra | `partner.work_schedule.work` | `WorkSchedules\PartnerWork` | A grade de programações da obra (sem as canceladas): Propor data, e o % executado e "O que aconteceu" digitados na linha, com "Enviar". Mostra executado, programado a executar, falta programar, fim da operação 20 e vencimento. Só abre obra enviada à empresa dela, aberta ou esperando o informe |
| Responsáveis por regional | `work_schedule.members` | `WorkSchedules\Members` | Tabela só de leitura (sem modal): quem programa e quem acompanha cada regional, lido do cadastro do usuário. Só a Gestão abre |

- **Sem programação:** busca por nota, ordem ou PEP; atalhos de tipo e de prazo; filtros Empreiteira, Rubrica, Região, Regional, Município, Programador e Responsável (`WithListFilters`, na URL). Os filtros de pessoa trazem as obras das bases e das empresas dela. A ordem é pelo fim planejado.
- **Empreiteira da obra:** a da contratação (viabilidade contratada e não cancelada) mais recente. O filtro usa o mesmo critério da coluna, então o Excel de uma empreiteira nunca traz obra de outra.
- **Excel:** `PendingWorksExportJob` (fila `exports`), com a mesma consulta e as mesmas linhas da tela, no recorte de quem pediu. Traz o envio à parceira, a data em que foi enviada, a data proposta e o prazo da proposta.
- **Responsáveis:** só leitura. Mostra, por regional, as obras na carteira, os programadores e os responsáveis pela base, com os atalhos "Sem programador" e "Sem responsável". Quem vai por empresa (programador ou responsável) não entra na regional: aparece na obra contratada pela empresa. Para mudar, edite o usuário.

### Tela da obra (`work_schedule.work`, `WorkSchedules\Work`)

Aberta pelo botão **Abrir** da caixa ou pelo número da nota/OV. Mostra a situação, os totais (executado, programado a executar, reprogramações, fim da operação 20, vencimento), a grade de programações, as ordens da obra com a cobertura de cada uma e o histórico.

| Ação | Quem | Regra |
|---|---|---|
| Programar | Gestão e programador da regional | Lançamento direto da equipe, para exceções e ajustes; já nasce **oficial** (a proposta é a data que a parceira envia pelo SICODE, fatia 3). Cobre por padrão as ordens que estão sem programação. |
| Alterar | idem | Horário, tipo de serviço, % programado, equipes, ordens e observação. A data só muda pela reprogramação. |
| Reprogramar | idem | Nova data + restrição (responsabilidade e motivo ou observação). A data anterior vai para o histórico; o primeiro planejamento fica em `first_planned_date` (RN04). |
| Confirmar execução | idem | Só a partir da data programada. Abaixo do programado, a restrição é obrigatória. Se a parceira digitou o %, a coluna "% exec." mostra "N% informado", o botão vira **Confirmar** e o formulário vem com o valor e a explicação dela. Pode ser corrigida; o valor anterior fica no histórico. |
| Devolver a execução informada | idem | No menu da linha, com motivo: a parceira digita de novo na grade dela. |
| Cancelar | idem | Com motivo; nada é apagado e a ordem volta para "Sem programação" se ficar descoberta. |
| Enviar à parceira / Retirar | idem | Envia a obra à parceira da contratação mais recente (uma vez por vez) ou retira, com motivo; retirar cancela as propostas pendentes. |
| Aprovar / Ajustar e aprovar / Devolver | idem | Na proposta da parceira. A proposta não se altera nem se executa: ou vira oficial (com ou sem ajuste) ou volta para ela com o motivo. |

O responsável vê a obra das suas bases e das empresas dele sem alterar. A obra mostra os responsáveis da base e os da empresa da contratação mais recente. Fonte das regras: `WorkScheduleService`; situação: `WorkScheduleSituation`; tela: `WorkBoardPresenter`.

Situação da obra: **Aguardando informe** (executado somou 100%, RN12) → **Execução informada** (a parceira informou, falta confirmar) → **Sem retorno** (data passou sem informe nem execução; prazo em `work_schedule.no_return_days`, padrão 0) → **Reprogramada** → **Programada** → **Falta programar** (executou uma parte e não há outra data) → **Sem programação**.

Tipos de serviço e motivos de restrição são catálogos em Administração → Catálogos (grupo "Programação de obras"), editáveis pela Gestão. A responsabilidade é fixa: Parceira, Equipe interna ou Fator externo.

## 6. Onde está cada coisa

| Peça | Arquivo |
|---|---|
| Universo de obras | `app/Services/WorkSchedules/EligibleWorksQuery.php` |
| Papéis e visibilidade | `app/Services/WorkSchedules/WorkScheduleRoles.php` |
| Atividade Programação (quem programa) | `app/Services/WorkSchedules/WorkScheduleActivity.php` |
| Responsáveis por regional | `app/Services/WorkSchedules/WorkResponsibles.php` |
| Consulta da caixa (tela, contagem, cartões do envio e Excel) | `app/Services/WorkSchedules/PendingWorksQuery.php` |
| Envio, proposta, aprovação (com ajuste), devolução, retirada, informe de execução e devolução do informe | `app/Services/WorkSchedules/WorkScheduleRequestService.php` |
| Situação do pedido acompanhando a grade | `app/Services/WorkSchedules/WorkScheduleRequestSync.php` |
| Prazo contra o vencimento | `app/Services/WorkSchedules/WorkScheduleDeadline.php` |
| Permissões do portal da parceira | `app/Services/PartnerAccess/PartnerPermissionCatalog.php` (grupo "Programação") |
| Linha da tela e do Excel | `app/Services/WorkSchedules/PendingWorkRowPresenter.php` |
| Menu lateral | `app/Support/Menu/WorkScheduleNav.php` |
| Topo (Atividades → Construção, depois da Contratação) | `app/Support/Menu/TopbarNav.php` |
| Tabelas | `database/migrations/2026_12_01_100000_create_work_schedule_tables.php`, `2026_12_15_100000_add_work_schedule_grid.php`, `2026_12_16_100000_add_work_schedule_requests.php`, `2026_12_17_100000_add_work_schedule_execution_reports.php`; a atividade, em `2026_12_18_100000_provision_work_schedule_service.php` |
| Testes | `tests/Feature/WorkSchedules/` (cenários em `tests/Support/WorkScheduleFixtures.php`) |

| Tabela | Para quê |
|---|---|
| `work_schedules` | Uma linha por programação da obra (`PROPOSED` ou `OFFICIAL`). As colunas da grade entram na fatia 2; o informe de execução da parceira (`reported_*`, `report_note`) e a devolução dele (`report_returned_*`), na 4a. Vale sempre `executed_percent`, que só o programador grava |
| `order_work_schedule` | Ordens que a programação cobre |
| `work_schedule_requests` | Pedido à parceira: a obra, a empresa, a orientação do programador e a situação (Aguardando a parceira, Proposta para aprovar, Programada, Concluída, Retirada). Fica aberto até 100% executado; uma obra tem no máximo um pedido aberto |
| `work_schedule_events` | Histórico: cada programação, alteração, reprogramação, execução, cancelamento, envio, proposta, aprovação (com ou sem ajuste), devolução, retirada, informe de execução da parceira e devolução do informe, com usuário, data e o antes e depois |

Quem programa e quem acompanha não tem tabela própria: vem de `service_users` (atividade Programação: Executar programa, só Despachar acompanha), `user_regions` (bases) e `company_user` (empresas).

```bash
./vendor/bin/pest tests/Feature/WorkSchedules
```

**Desempenho.** Medido num banco sintético (225 mil ordens, 1,35 milhão de operações, 7 mil obras na caixa): a tela da Gestão leva cerca de 0,8 s, com 7 consultas, e o número não cresce com as linhas (há teste). Não foi criado índice em tabela existente.

## 7. Decisões em aberto

| Assunto | O que a fatia 1 assume |
|---|---|
| Unidade da programação | Uma linha por obra; a cobertura é por Ordem |
| Obras em andamento na virada | Entram na caixa como qualquer outra, se ainda atendem à regra |
| "Sem retorno" × "volta para sem programação" (RN10 e RN11) | Sem retorno = data passou sem informe da parceira; a obra continua coberta (não volta para a carteira). Execução parcial confirmada devolve a obra à parceira para propor o restante. Validar com a operação |
| Trava do informe (final, parcial ou os dois) | Não existe nesta fatia |
| Programador que também é Gestão | Vê todas as regionais (a Gestão prevalece) |
| Acesso | Revisto em 18/12/2026 (falha de segurança: Gestão, Admin e Responsável entravam sem a atividade): só entra quem tem a atividade no perfil, regra padrão de `docs/PADRAO_ACESSO.md`; Executar programa, só Despachar acompanha. Decisão anterior: programador = atividade Programação (Executar ou Despachar) + bases e empresas sob responsabilidade, de qualquer empresa (EDP e empresa de apoio, inclusive contratado), nunca a parceira; o recorte é o mesmo do responsável; responsável = chave Responsável + bases + empresas sob responsabilidade; o engenheiro só entra com a chave Responsável; a tela de responsáveis é só leitura |
| Obra executada em parte sem nova data | Fica como "Falta programar" na tela da obra e volta para a parceira ("Esperando a sua data", com o % que falta), mas não volta para a caixa "Sem programação" (a ordem continua coberta) |
| Quem informa a execução | Decidido em 16/12/2026: a parceira digita o % executado na mesma grade das programações (tela da obra no portal), sem tela à parte, e o programador confirma na tela da obra dele; só o valor confirmado conta |
| Fim da Programação | Decidido em 16/12/2026: com 100% executado, a obra aguarda o Informe de obra que já existe e sai quando ele é enviado |
| Prazo do "sem retorno" (RN10) | 0 dias, ajustável em `work_schedule.no_return_days` |
| Entrada das datas da parceira | Decidido em 16/12/2026: tudo pelo SICODE (envio, proposta, aprovação e retorno), sem planilha. Ver "Fluxo" |
| Quem classifica a restrição | A equipe interna; a parceira só escreve a explicação (assumido; confirmar) |
| Ajuste na aprovação | Decidido em 16/12/2026: o programador pode ajustar a proposta e aprovar; a proposta original fica no histórico. A parceira vê a data aprovada |
| Prazo da proposta | Comparado com o vencimento da nota (pedido da operação em 16/12/2026). O fim da operação 20 segue como alerta à parte |
| Regra de contagem de equipes | Falta no escopo; é pré-requisito do painel (fatia 4) |
