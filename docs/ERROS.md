# Catálogo de códigos de erro

Toda mensagem de erro mostrada ao usuário leva um código no formato **`D{UF}-NNN`**:

- `DSP-…` = veio do deployment de **São Paulo**
- `DES-…` = veio do deployment do **Espírito Santo**

A sigla sai de `SicodeRules::ruleset()` (`SICODE_RULESET`). O número é o mesmo nas duas regiões.

## Como usar (suporte)

1. Leia o código no print. A sigla diz o ambiente (SP ou ES) e o número diz a causa (tabela abaixo).
2. Erro **9xx** (não previsto) vem com uma referência: `Erro inesperado (DES-900 · ref K3X9QA)`.
   No servidor da região, ache o erro pela referência:
   ```bash
   grep -n "ref=K3X9QA" storage/logs/laravel-$(date +%F).log
   ```
   A linha traz a exceção completa, o usuário, a nota, o serviço e o destino.
3. Erros com código de regra (001–899) **não são bug**: a mensagem já diz o motivo. Eles também ficam no log com `error_code`.

## Regras para o código (dev)

- Erro de regra de negócio é uma exceção que estende `App\Support\Errors\CodedException`. Lance com `::of(ErrorCode::X, 'mensagem')`, **nunca com `new`**. Há teste que barra `new DispatchException(`.
- A tela mostra `$e->userMessage()` (mensagem + código), nunca `getMessage()` sozinho.
- Um `catch (\Throwable)` em tela **não** exibe texto genérico. Ele chama `UnexpectedError::report($e, ErrorCode::…Unexpected, $contexto)` e mostra o retorno, que já traz o código e a referência.
- Número publicado nunca muda de significado. Regra nova ganha número novo, e todo número novo entra nesta tabela (há teste que confere).
- Faixas: `001–099` despacho · `100–199` Qualidade · `900–999` não previstos.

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
| D{UF}-199 | Regra da Qualidade sem código específico (a mensagem diz o motivo). | Ler a mensagem. |

## Não previstos (900–999)

| Código | Onde | O que fazer |
|---|---|---|
| D{UF}-900 | Despacho, atribuição e desatribuição (modais e listas de despacho). | Buscar a `ref` no log do dia e tratar como bug. |
