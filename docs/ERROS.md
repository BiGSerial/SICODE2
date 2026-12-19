# Catálogo de códigos de erro

Toda mensagem de erro mostrada ao usuário leva um código no formato **`D{UF}-NNN`**:

- `DSP-…` = veio do deployment de **São Paulo**
- `DES-…` = veio do deployment do **Espírito Santo**

A sigla sai de `SicodeRules::ruleset()` (`SICODE_RULESET`). O número é o mesmo nas duas regiões.

O que ainda não tem código (por área, com a lista arquivo:linha) está em `docs/ERROS_LEVANTAMENTO.md`, que é regerado por `python3 scripts/errors/levantamento.py`.

## Identificador único de cada ocorrência

Toda mensagem de erro sai com o **código seguido de um identificador único**, um token só:

```
DES-307-261210143205-K3XQ
└──┬──┘ └─────┬────┘ └─┬┘
 código   AAMMDDhhmmss  aleatório (não repete no mesmo segundo; sem 0/O/1/I/L)
```

O mesmo id vai numa linha do log, no momento em que a mensagem é mostrada (`App\Support\Errors\ErrorRef`). Vale para regra (código < 900, log `notice`) e para erro não previsto (9xx, log `error`, com a exceção completa). A mesma ocorrência mostrada duas vezes mantém o mesmo id.

## Como usar (suporte)

1. Copie o id do alerta (botão **Copiar** na faixa "Código do erro") ou leia no print.
2. A sigla diz o ambiente (DSP = SP, DES = ES), o número diz a causa (tabelas abaixo) e `AAMMDD` diz o dia do log.
3. No servidor da região, vá direto na linha:
   ```bash
   grep -n "DES-307-261210143205-K3XQ" storage/logs/laravel-2026-12-10.log
   ```
   A linha traz a mensagem, o usuário, a URL, o arquivo e a linha onde a regra foi disparada (`thrown_at`) e, nos 9xx, a exceção completa com o stack.
4. Código de regra (001–899) **não é bug**: a mensagem já diz o motivo. 9xx é bug, ou regra antiga que ainda não ganhou código (o log marca `legacy_rule`).

## Como a tela mostra o erro (padrão SweetAlert2)

Layout único para todo erro com código (`resources/js/ops/error-alert.js` + `resources/sass/ops/_alert.scss`, cores em `_tokens.scss`):

- **Título**: o da tela, ou "Não foi possível concluir" (regra) / "Erro inesperado" (9xx).
- **Texto**: a mensagem, sem o id.
- **Faixa "Código do erro"**: o id único, a região e a data/hora, o botão **Copiar** e uma dica (regra: "o código identifica a regra"; 9xx: "copie o código e informe ao suporte").
- **Botão "Entendi"**, sem timer: dá tempo de ler e copiar. Faixa de topo amarela para regra e vermelha para 9xx.

Como entra no padrão:

- **Telas existentes**: automático. Todo `Swal.fire` cujo título ou texto traga `(D{UF}-NNN-…)` é convertido para esse layout (eventos `swal` e `notification:toast` e alertas antigos). Mensagem sem código (sucesso, confirmação) não muda.
- **Código novo (Livewire)**: use o trait `App\Http\Livewire\Concerns\ShowsErrorAlert`:
  ```php
  } catch (\Throwable $e) {
      $this->errorAlert($e, 'Não foi possível despachar', ErrorCode::DispatchUnexpected, ['note_id' => $note->id]);
  }
  ```
  Ele dispara o evento `ops-error` (`title`, `message`). Em JS: `window.opsError({ title, message })`.
- Não monte HTML de erro à mão no `swal` (cards, cores inline): passe título e mensagem e deixe o padrão desenhar.

## Despacho (001–099)

| Código | Causa | O que fazer |
|---|---|---|
| D{UF}-001 | Usuário com contrato tentou enviar para a pilha. | Atribuir direto a um usuário. |
| D{UF}-002 | A pilha da empresa não está habilitada neste ambiente. | Atribuir a um usuário. A configuração é por região. |
| D{UF}-003 | A atividade não usa pilha própria do parceiro. | Selecionar um usuário. |
| D{UF}-004 | A atividade já foi encerrada. | Atualizar a lista: alguém concluiu antes. |
| D{UF}-005 | A atividade já tem usuário atribuído. | Atualizar a lista. |
| D{UF}-006 | O usuário não tem permissão sobre a empresa atual da atividade. | Verificar a hierarquia ou a empresa do usuário. |
| D{UF}-007 | O usuário não tem permissão para a empresa de destino. | Verificar a hierarquia ou a empresa do usuário. |
| D{UF}-008 | O usuário destino não pertence à empresa selecionada. | Escolher um usuário da empresa ou corrigir o cadastro. |
| D{UF}-009 | A D5 selecionada não pertence à Nota/OV ou não está disponível para o serviço. | Atualizar a lista. Conferir a D5. |
| D{UF}-010 | O informe parcial não está disponível para o serviço. | Conferir o andamento do parcial. |
| D{UF}-011 | O informe não pertence à Nota/OV ou foi cancelado. | Atualizar a lista. |
| D{UF}-012 | A Medição exige Informe Final ou Parcial explícito. | Despachar pela linha do informe. |
| D{UF}-013 | Os escopos selecionados pertencem a informes diferentes. | Despachar um informe por vez. |
| D{UF}-014 | Falta a Nota DD. | Associar a DD antes de despachar. |
| D{UF}-015 | A DD já está associada a outra Nota/OV. | Conferir o número da DD. |
| D{UF}-016 | Não há atividade aberta na pilha da empresa para atribuir. | Pedir o despacho para a pilha à EDP. |
| D{UF}-017 | Há atividade em andamento que bloqueia o despacho. | Aguardar a conclusão ou ver o bloqueio na linha. |
| D{UF}-018 | Já existe atividade aberta para a Nota/OV neste serviço. | Atualizar a lista. Não duplicar. |
| D{UF}-019 | Regra da Medição impede o despacho (ex.: informe já tem Medição de ciclo 1). | Ler a mensagem. |
| D{UF}-099 | Regra de despacho lançada sem código específico (legado). | Abrir chamado para dar código próprio. |

## Qualidade (100–199)

| Código | Causa | O que fazer |
|---|---|---|
| D{UF}-101 | A Nota está em processo de Qualidade, inclusive aguardando o despacho do N1: só o N1 despacha a atividade (Levantamento/Desenho). Nas listas comuns a linha aparece travada com o selo "Em Qualidade". | Despachar pela Qualidade, não pela lista comum. |
| D{UF}-102 | Só a gestão da Qualidade despacha Notas do Pool para o N1. | Pedir à gestão da Qualidade. |
| D{UF}-103 | A atividade do ciclo (1º/2º) não está configurada. | Configurar em Qualidade > Critérios e atividades. |
| D{UF}-104 | A empresa não tem N1 cadastrado. | Cadastrar em Qualidade > Equipe. |
| D{UF}-105 | A Nota não é elegível para a Qualidade. | Conferir os critérios do Pool. |
| D{UF}-106 | O usuário não é da empresa do processo ou não está habilitado na atividade do ciclo. | Habilitar o usuário no serviço ou escolher outro. |
| D{UF}-107 | A atividade já está com este usuário. | Nada a fazer. |
| D{UF}-108 | A Nota já tem atividade aberta no serviço do ciclo. | Encerrar ou transferir a atividade antes de despachar pela Qualidade. |
| D{UF}-109 | Motivo de rejeição/devolução ausente, inativo, fora do ciclo ou sem subcategoria. | Escolher motivo e subcategoria válidos. |
| D{UF}-110 | A ação não vale para a etapa atual do processo (etapa antiga ou já tratada). | Atualizar a tela. |
| D{UF}-111 | Só o N1 da empresa do processo executa a ação. | Pedir ao N1. |
| D{UF}-112 | Só o N2 executa a ação. | Pedir ao N2. |
| D{UF}-113 | A atividade foi despachada a outro usuário. | Atualizar a tela. |
| D{UF}-114 | Comentário recusado: texto vazio, processo encerrado ou usuário fora do processo. | Ler a mensagem. |
| D{UF}-115 | O arquivo não pertence à Nota da atividade. | Anexar o arquivo da própria Nota. |
| D{UF}-116 | Checklist com apontamento sem descrição, ainda não resolvido ou não validado. | Tratar os apontamentos do checklist. |
| D{UF}-117 | Informe do Levantamento incompleto (conclusão, postes, órgão externo, vegetação, não executado). | Completar o formulário. |
| D{UF}-118 | Ordens de orçamento ausentes, duplicadas ou com valor inválido. | Corrigir as ordens indicadas. |
| D{UF}-199 | Regra da Qualidade sem código específico (a mensagem diz o motivo). | Ler a mensagem. |

## Encerramento (200–299)

| Código | Causa | O que fazer |
|---|---|---|
| D{UF}-201 | Nenhuma Ordem selecionada para o despacho. | Selecionar ao menos uma Ordem. |
| D{UF}-202 | O usuário escolhido não pertence à empresa de destino. | Escolher um usuário da empresa. |
| D{UF}-203 | A Nota/OV está cancelada. | Não despachar. |
| D{UF}-204 | Obra travada: há RI (Retorno Interno) em aberto com outra atividade. | Aguardar o encerramento do RI (ou a gestão cancelar). |
| D{UF}-205 | O serviço técnico de Encerramento não está provisionado. | Abrir chamado (configuração). |
| D{UF}-206 | A Ordem não existe mais. | Fechar e selecionar de novo. |
| D{UF}-207 | Ordem cancelada, encerrada no SAP, fora da meta, não elegível (LIB, Nota válida, 0020 CONF) ou de outra Nota. | Ler a mensagem. |
| D{UF}-208 | A Ordem já foi despachada e está com alguém. | Usar a Transferência. |
| D{UF}-209 | Conflito com Produção de Encerramento aberta (mais de uma, destino diferente ou Ordem em outra Produção). | Abrir chamado: dado inconsistente. |
| D{UF}-210 | O status usuário já pertence a outra área no mapa de acompanhamento. | Liberar o status na outra área antes. |
| D{UF}-211 | O serviço não tem caixa de acompanhamento. | Escolher uma área com caixa. |
| D{UF}-290 | Regra da Ordem de Encerramento (status, assumir, devolver, depósito). | Ler a mensagem. |
| D{UF}-291 | Regra de pendência do Encerramento (caixa de pendências). | Ler a mensagem. |
| D{UF}-292 | Regra de transferência do Encerramento. | Ler a mensagem. |
| D{UF}-293 | Regra de prioridade do Encerramento. | Ler a mensagem. |
| D{UF}-294 | Regra da obra de Encerramento. | Ler a mensagem. |
| D{UF}-295 | Regra do RI (Retorno Interno). | Ler a mensagem. |
| D{UF}-296 | Regra da ação em massa do Encerramento (seleção vazia, mais de 100 itens, ação ou destino inválido). | Ler a mensagem. |
| D{UF}-297 | Regra da configuração do Encerramento sem código específico. | Ler a mensagem. |
| D{UF}-299 | Regra de despacho do Encerramento sem código específico. | Abrir chamado para dar código próprio. |

## Cancelamento (300–349)

| Código | Causa | O que fazer |
|---|---|---|
| D{UF}-301 | A Nota já está cancelada. | Conferir a Nota. Não há o que cancelar. |
| D{UF}-302 | Já existe solicitação de cancelamento em aberto para a Nota ou para o informe. | Seguir a solicitação aberta. |
| D{UF}-303 | Nenhuma ordem ou informe selecionado. | Selecionar o escopo. |
| D{UF}-304 | Quantidade mínima de evidências não atendida. | Anexar as evidências. |
| D{UF}-305 | Ordem ou informe já cancelado, ou de outra Nota. | Ajustar a seleção. |
| D{UF}-306 | A solicitação não está na situação que a ação exige (rascunho, pausada, pendente…). | Atualizar a tela. |
| D{UF}-307 | A solicitação já foi assumida por outro usuário. | Atualizar a fila. |
| D{UF}-308 | Ação só do responsável, do executante ou do engenheiro designado. | Pedir a quem é o responsável. |
| D{UF}-309 | Motivo ou justificativa obrigatório. | Preencher o motivo. |
| D{UF}-310 | A finalização depende da aprovação do engenheiro. | Aguardar o engenheiro ou cancelar o pedido de aprovação. |
| D{UF}-311 | O usuário escolhido (ou quem decide) não é engenheiro. | Escolher um engenheiro. |
| D{UF}-312 | Decisão de aprovação inválida. | Abrir chamado. |
| D{UF}-313 | A Nota não tem WorkForm para cancelar. | Conferir o informe da Nota. |
| D{UF}-349 | Regra do cancelamento sem código específico. | Ler a mensagem. |

## Descancelamento (350–379)

| Código | Causa | O que fazer |
|---|---|---|
| D{UF}-351 | A solicitação já foi assumida por outro usuário. | Atualizar a fila. |
| D{UF}-352 | A solicitação não está na situação que a ação exige. | Atualizar a tela. |
| D{UF}-353 | Ação só do responsável (ou supervisor, para desfazer). | Pedir ao responsável. |
| D{UF}-354 | Motivo obrigatório. | Preencher o motivo. |
| D{UF}-355 | Nada cancelado ou em cancelamento para descancelar. | Conferir a Nota, as Ordens ou o informe. |
| D{UF}-356 | Nenhuma ordem ou informe selecionado. | Selecionar o escopo. |
| D{UF}-357 | O informe selecionado é de outra Nota. | Ajustar a seleção. |
| D{UF}-358 | Já existe descancelamento em aberto para o mesmo escopo. | Seguir a solicitação aberta. |
| D{UF}-379 | Regra do descancelamento sem código específico. | Ler a mensagem. |

## Retorno Interno (400–499)

Módulo único do RI (`App\Services\InternalReturn`, plano em `docs/ri/PLANO_RI.md`).

| Código | Causa | O que fazer |
|---|---|---|
| D{UF}-401 | Pedido, complemento ou entrega com dado faltando (Nota/OV, solicitante, destino, mensagem) ou anexo inválido. | Preencher o que a mensagem pede. |
| D{UF}-402 | A ação não vale na situação atual do RI (ex.: validar um RI que ainda não foi entregue). | Atualizar a tela. |
| D{UF}-403 | A origem do RI não está registrada no código. | Abrir chamado. |
| D{UF}-404 | O solicitante já tem RI ativo desta atividade para o mesmo serviço na Nota/OV. | Complementar o RI aberto. |
| D{UF}-405 | A atividade não está habilitada para abrir RI. | Administração → Configurações → Retorno interno. |
| D{UF}-406 | A origem não pode devolver para este serviço. | Administração → Configurações → Retorno interno (rotas). |
| D{UF}-407 | Tipo de solicitação inválido. Não é mais emitido: o motivo do RI é a categoria do catálogo. | — |
| D{UF}-408 | Ação só do solicitante do RI (validar, devolver, complementar). | Pedir ao solicitante. |
| D{UF}-409 | Ação só do executor do RI (iniciar, entregar). | Pedir ao executor ou ao despachante. |
| D{UF}-410 | O executor escolhido está excluído ou sem movimento recente na atividade. | Escolher um executor ativo. |
| D{UF}-411 | O RI não existe mais. | Atualizar a tela. |
| D{UF}-412 | O tipo de solicitação exige anexo (ou comentário). | Anexar o arquivo. |
| D{UF}-413 | Ação só do despachante (do destino ou da origem). | Pedir ao despachante. |
| D{UF}-414 | Configuração do RI inválida (prazo, janela ou rota). | Ler a mensagem. |
| D{UF}-415 | A categoria escolhida não vale para a atividade que recebe o RI. | Escolher outra, ou marcar a atividade na categoria (Categorias e motivos). |
| D{UF}-499 | Regra do RI sem código específico. | Ler a mensagem. |

## Contratação (500–549)

Telas `construction.*` (menu da Contratação). Exceção `App\Services\Hiring\HiringException`. Sub-faixas: 500–509 retorno interno · 510–519 lista de contratação e envio à viabilidade · 520–529 à contratar · 530–539 obras contratadas · 540–548 consulta e responsável.

| Código | Causa | O que fazer |
|---|---|---|
| D{UF}-500 | O serviço escolhido não recebe retorno interno da Contratação. | Escolher outro; as rotas ficam em Administração → Configurações → Retorno interno. |
| D{UF}-501 | O retorno interno não está mais na lista "Aguardando retorno interno" (já decidido ou excluído). | Atualizar a tela. |
| D{UF}-502 | O retorno interno ainda está em resolução: só depois de resolvido dá para enviar à viabilidade ou devolver. | Aguardar o serviço resolver. |
| D{UF}-503 | Atualizar o pedido de um RI já entregue, ou devolver um RI já encerrado ou cancelado. | Devolver para correção (entregue) ou abrir novo retorno interno (encerrado). |
| D{UF}-508 | A obra não tem ordem aberta (fora ENT/ENC) para a viabilidade. | Conferir as ordens no SAP. |
| D{UF}-509 | Nenhuma obra ou retorno interno selecionado. | Marcar as linhas. |
| D{UF}-510 | Lista de Contratação: obra marcada para viabilidade ou retorno interno não está mais disponível (já tem viabilidade, está em retorno interno ou saiu das regras da lista). | Atualizar a tela. |
| D{UF}-511 | Envio à viabilidade: a obra não tem ordem aberta (fora ENT/ENC) para vincular. | Conferir as ordens no SAP. |
| D{UF}-520 | À contratar: "Contratar" sem nenhuma obra marcada. | Marcar as obras e repetir. |
| D{UF}-521 | À contratar: obra marcada saiu da lista (já contratada, concluída ou inexistente). | Atualizar a tela; conferir em Obras contratadas. |
| D{UF}-522 | À contratar: viabilidade não aprovada ou rejeitada não pode ser contratada. | Aguardar a aprovação da viabilidade. |
| D{UF}-523 | Usuário sem vínculo de serviço com a Contratação tentou agir na tela (À contratar ou modal de edição). | Pedir o acesso ao administrador. |
| D{UF}-524 | Editar/recontratar: viabilidade inexistente ou fora das listas da Contratação. | Atualizar a tela. |
| D{UF}-525 | Editar: trocar parceira/responsável de viabilidade já concluída. | Usar "Recontratação" (cria novo envio). |
| D{UF}-526 | Editar em massa sem nenhuma viabilidade selecionada. | Marcar as viabilidades e repetir. |
| D{UF}-530 | Obras contratadas: a obra pedida (editar, excluir, baixar arquivo) não está na lista (inexistente, já excluída ou não contratada). | Atualizar a tela. |
| D{UF}-531 | Obras contratadas: exclusão depois de 24 h da criação do registro (só o superadm exclui depois disso). | Pedir ao superadm. |
| D{UF}-549 | Regra da Contratação sem código específico. | Ler a mensagem. |

## Usuários (550–569)

Administração → Cadastros → Usuários (`Admin\User\Table`, editor `Admin\User\Actions\Usuario`). Exceção `App\Services\Users\UserAdminException`. Busca por contexto e duplicidade: `docs/admin/USUARIOS.md`.

| Código | Causa | O que fazer |
|---|---|---|
| D{UF}-550 | "Novo usuário": há cadastro que provavelmente é a mesma pessoa e ele não foi conferido (nem reativado, nem descartado com justificativa). | Conferir os parecidos; reativar o antigo ou justificar por que é outra pessoa. |
| D{UF}-551 | O usuário pedido não está no alcance de quem age (empresa fora das visíveis do perfil contrato) ou não existe mais. | Atualizar a tela; pedir à administração EDP. |
| D{UF}-552 | Remover a si mesmo ou o administrador principal. | Pedir a outro administrador. |
| D{UF}-553 | O e-mail já pertence a outro cadastro, ativo ou removido. | Usar "Conferir" do assistente e reativar o cadastro antigo. |
| D{UF}-554 | Reativar ou trazer para a sua empresa um cadastro de empresa que você não administra. | Pedir à administração EDP a transferência. |
| D{UF}-569 | Regra do cadastro de usuários sem código específico. | Ler a mensagem. |

## Empresas e contratos (570–589)

Administração → Cadastros → Empresas (`Admin\Company\Table`, editor `Admin\Company\Action\Update`). Exceção `App\Services\Admin\Company\CompanyAdminException`; regras em `CompanyAdminService` (as mesmas da planilha em massa). Ver `docs/admin/EMPRESAS.md`.

| Código | Causa | O que fazer |
|---|---|---|
| D{UF}-570 | Desativar empresa que ainda tem usuário com acesso. | Transferir ou remover os usuários e repetir. |
| D{UF}-571 | Desativar matriz que ainda tem unidade ativa. | Desativar ou desassociar as unidades antes. |
| D{UF}-572 | Remover contrato ligado a usuários. | Trocar o contrato dos usuários e repetir. |
| D{UF}-573 | Já existe contrato com o mesmo número na empresa. | Editar o contrato existente ou usar outro número. |
| D{UF}-574 | A empresa, o contrato, o endereço ou o centro pedido não existe mais ou é de outra empresa. | Atualizar a tela. |
| D{UF}-575 | Associar como unidade uma empresa que já é unidade de outra ou que tem unidades próprias. | Desassociar antes, ou escolher outra empresa. |
| D{UF}-589 | Regra do cadastro de empresas sem código específico. | Ler a mensagem. |

## Carta de pagamento (590–599)

Encerramento da Medição/Pagamento (`Services\Payment\Forms\Jobform`) portal da parceira → Carta de pagamento (`Partner\PaymentLetters`) e Engenharia → Cartas de pagamento (`Engineers\PaymentLetters`). Exceção `App\Services\Payment\Letters\PaymentLetterException`; regras em `PaymentLetterService`. Ver `docs/pagamento/CARTA_DE_PAGAMENTO.md`.

| Código | Causa | O que fazer |
|---|---|---|
| D{UF}-590 | Encerrar a medição sem anexar a carta e sem marcar "Não há carta" com o motivo. | Anexar a carta ou descrever por que ela não existe. |
| D{UF}-591 | O motivo de não haver carta tem menos de 20 caracteres. | Descrever o motivo com mais detalhe (fica na auditoria). |
| D{UF}-592 | A carta não é PDF, JPG ou PNG, ou passa de 20 MB. | Anexar o arquivo no formato e tamanho aceitos. |
| D{UF}-593 | A parceira tentou baixar carta ainda retida (D5 aberta), sem arquivo ou de outra empresa. | Aguardar a Medição encerrar a D5; conferir a empresa do usuário. |
| D{UF}-594 | Recebimento sem o nome completo (nome e sobrenome) de quem recebe. | Escrever o nome completo. |
| D{UF}-595 | Recebimento sem marcar a declaração de recebimento. | Ler e marcar a declaração. |
| D{UF}-596 | O arquivo guardado não confere com a assinatura (sha256) gravada no anexo: foi alterado depois. | Não baixar; avisar a Medição/TI com o id (o log registra a divergência). |
| D{UF}-597 | Engenharia tentou baixar carta retida, sem arquivo ou que a parceira ainda não assinou. | Aguardar o aceite da parceira (a lista mostra a situação). |
| D{UF}-599 | Regra da carta de pagamento sem código específico (ex.: mais de 1.000 cartas num ZIP). | Ler a mensagem. |

## Componentes da ADS (600–619)

Leitura da aba "ADS" do informe final (parceira no envio do informe, fiscal na aba "Entrega da ADS" da Fiscalização) e
comparação na Medição/Pagamento. Exceção `App\Services\Ads\AdsComponentsException`; regras em `AdsExtractionService`.
Ver `docs/ads/COMPONENTES_ADS.md`.

| Código | Causa | O que fazer |
|---|---|---|
| D{UF}-600 | O arquivo não tem a aba "ADS" com o cabeçalho esperado (Oper., Código, Planejado, Aplicado…). | Enviar a planilha de ADS no modelo padrão. |
| D{UF}-601 | A aba "ADS" não tem ordem e a Nota/OV do "Check-list" não é a do informe. | Conferir se é a ADS da obra certa. |
| D{UF}-602 | A aba "ADS" tem ordem que não é do informe (nem da Nota, quando o informe não lista ordens). | Conferir as ordens da ADS com as do informe. |
| D{UF}-603 | A aba "ADS" não tem nenhuma linha de material preenchida. | Conferir se a planilha foi salva com os materiais. |
| D{UF}-604 | "Vale a mesma" sem justificativa com pelo menos 20 caracteres. | Descrever por que a ADS anterior continua valendo. |
| D{UF}-605 | O informe está cancelado ou rejeitado, ou ainda não tem a ADS necessária (parceira ou fiscal). | Atualizar a tela; conferir o informe. |
| D{UF}-606 | O arquivo da ADS não foi encontrado no armazenamento. | Reenviar o arquivo; avisar a TI com o id. |
| D{UF}-619 | Regra dos componentes da ADS sem código específico. | Ler a mensagem. |

## Manutenção programada e avisos do sistema (620–629)

Manutenção (aviso com contagem regressiva e down automático) e avisos do sistema, pelo superadm em Administração → Sistema → Avisos e
manutenção. Exceção `App\Services\Maintenance\MaintenanceException`; regras em `MaintenanceService` e `SystemNoticeService`. Ver `docs/admin/MANUTENCAO_PROGRAMADA.md`.

| Código | Causa | O que fazer |
|---|---|---|
| D{UF}-620 | O início está a menos de 30 minutos (ou no passado): a contagem fixa não teria tempo de avisar. | Escolher um horário com pelo menos 30 minutos de antecedência. |
| D{UF}-621 | Já existe manutenção agendada ou em andamento nesta região. | Cancelar a agendada ou liberar a em andamento antes. |
| D{UF}-622 | Mensagem com menos de 10 ou mais de 500 caracteres, ou duração fora de 15 a 480 minutos. | Ajustar a mensagem ou a duração. |
| D{UF}-623 | A ação não serve à situação da manutenção (cancelar a que já começou, liberar a que não está em andamento). | Atualizar a tela. |
| D{UF}-624 | Aviso do sistema com título (5 a 120), mensagem (10 a 1.000), link (http/https) ou período (fim depois do início e no futuro, até 90 dias) fora da regra. | Ajustar o campo indicado. |
| D{UF}-625 | Aviso do sistema já encerrado ou cancelado. | Atualizar a tela. |
| D{UF}-629 | Regra da manutenção programada sem código específico. | Ler a mensagem. |

## Não previstos (900–999)

| Código | Onde | O que fazer |
|---|---|---|
| D{UF}-900 | Despacho, atribuição e desatribuição (modais e listas de despacho). | Buscar o id no log do dia e tratar como bug. |
| D{UF}-901 | Encerramento (despacho, assumir, controle, ações em massa). | Buscar o id no log do dia e tratar como bug. |
| D{UF}-902 | Qualidade. | Buscar o id no log do dia e tratar como bug. |
| D{UF}-903 | Medição, Cancelamento, Descancelamento e D5. | Buscar o id no log do dia. |
| D{UF}-904 | Reclamações. | Buscar o id no log do dia. |
| D{UF}-905 | Telas de serviço (Levantamento, Desenho, Oexterno, Publicação…). | Buscar o id no log do dia. |
| D{UF}-906 | Portal do parceiro. | Buscar o id no log do dia. |
| D{UF}-907 | Contratação. | Buscar o id no log do dia. |
| D{UF}-908 | Arquivos e evidências. | Buscar o id no log do dia. |
| D{UF}-909 | Engenharia e Responsável. | Buscar o id no log do dia. |
| D{UF}-910 | Administração e Configuração. | Buscar o id no log do dia. |
| D{UF}-911 | Retorno Interno (pedido, despacho, entrega, validação, configuração). | Buscar o id no log do dia. |
| D{UF}-912 | Armazenamento de arquivos indisponível (Azure Blob ou configuração). Qualquer tela que abra, liste ou grave documento. | Não é bug da tela: buscar o id no log, que traz a natureza (configuração, autenticação, autorização, comunicação), e rodar `php artisan sicode:storage-probe --auth`. |
| D{UF}-999 | Outras telas (Project Review, relatórios, componentes…). | Buscar o id no log do dia. |

Nos 9xx a mensagem pode trazer o texto da regra legada (`Nota já cancelada. (DSP-903-261210143205-K3XQ)`). Nesse caso não é bug: é regra que ainda não ganhou código próprio, registrada no log como *warning*. Sem texto de regra (`Erro inesperado (…)`, ou o texto fixo da tela com o sufixo), é bug: o log traz a exceção como *error*.
