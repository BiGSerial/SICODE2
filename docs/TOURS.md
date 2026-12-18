# Tutoriais (tour)

> **Regra: todo recurso novo sai com tutorial.** Tela nova, botão novo ou mudança de rotina só está pronta com a entrada no `TourRegistry`, e com simulação quando houver lista, formulário ou encerramento.

> **Regra: toda modificação revê o tutorial.** Mexeu numa tela, modal ou fluxo que tem tutorial, atualize-o na mesma entrega:
> 1. Procure os tutoriais da tela no `TourRegistry` (pela rota ou pelo `modal`) e os `data-tour` do trecho alterado.
> 2. Confira cada passo: o elemento ainda existe, o texto ainda é verdade, a ordem ainda é a do trabalho.
> 3. Atualize a simulação para ficar igual à tela nova (campos, botões, resultado).
> 4. Mudou o que o usuário faz? Suba a `version`: volta a ser "Novo" para todos. Ajuste de texto ou visual não sobe versão.
> 5. O recurso saiu? Tire o tutorial e os `data-tour` dele.

Na primeira visita a uma tela com recurso novo, o sistema escurece a página, destaca os elementos um a um e explica cada um. Cada usuário vê uma vez; depois, o botão **?** do topo abre, à direita, a lista de tutoriais daquela tela, para rever quando quiser.

## Peças

| Peça | Onde |
|---|---|
| Tours (textos, telas, validade, versão) | `App\Support\Tours\TourRegistry` |
| O que a página oferece e o registro do que foi visto | `App\Support\Tours\TourService`, tabela `user_tours` (`App\Models\UserTour`) |
| Simulação (registro de exemplo, formulário e encerramento fictícios) | `resources/views/tours/<chave>.blade.php`, com `<x-tour.demo>`, `<x-tour.scene>`, `<x-tour.demo-note>` e `<x-tour.done>` |
| Botão "?", lista da direita e entrega dos passos à página | `<x-tour.launcher>` nos layouts `padrao`, `padrao_ext` e `company` |
| Comportamento | `resources/js/tours/index.js` (biblioteca driver.js, MIT) |
| Aparência | `resources/sass/ops/_tour.scss`, cores em `ops/_tokens.scss` |

## Criar um tutorial

1. Marque os elementos da tela com `data-tour="area.nome"`. Itens do menu lateral já têm: `nav.<chave do item>`. Nunca use classe CSS como âncora.
2. Acrescente um `new Tour(...)` no `TourRegistry`: chave, tema (constante `TOPIC_*`, agrupa a lista), título, resumo (a frase da lista), rotas, último dia em que abre sozinho (`null` = só pela lista) e passos.
3. Se a tela tiver lista, formulário ou encerramento, crie a simulação (abaixo).
4. Confira no navegador com perfis diferentes.

**Claro e objetivo, com as restrições.** Cada passo diz o que a pessoa faz ali. O que limita a ação vai em `rule`, que aparece destacado como "Atenção:": campo obrigatório, quem pode, prazo, limite, quando o botão não aparece, o que acontece depois que não dá para desfazer. Tire a restrição do código (validação, permissão, exceção do serviço), nunca de memória; mudou a regra, mude o `rule`. Passo sem restrição não leva `rule`.

Textos curtos (um título e uma ou duas frases), 3 a 5 passos por tutorial (até 7 com simulação); assunto diferente é outro tutorial, dizendo o que a pessoa faz ali.

## Simulação

Serve para o usuário que ainda não tem nenhum registro e para mostrar o que não dá para clicar de verdade (preencher, encerrar, validar).

- **Nunca vai ao banco.** É HTML dentro de um `<template>`, sem `wire:*`, rota, link ou `<form>` (há teste que barra). Não crie registro de exemplo em tabela: ele entraria em lista, contador e relatório.
- Obra, pessoas e datas são claramente fictícias: nota `0000000000`, "Ana Exemplo", "Cidade Exemplo". Nunca copie dado real.
- Cada `<x-tour.scene>` é uma tela (lista → formulário → resultado). A cena certa aparece sozinha conforme a âncora do passo.
- **Âncora igual à da tela** (`ri.nota`) = registro de exemplo: só é usado se a página não tiver um de verdade. **Âncora `demo.*`** = só existe na simulação.
- Os campos aceitam digitação. Botão com `data-tour-next` avança, como se a ação tivesse acontecido.
- Passo da simulação que só vale para quem tem a permissão leva `needs` com uma âncora da página (ex.: `nav.ris-solicitados`).

## Modal

Novidade dentro de um modal é um tutorial próprio, que abre na primeira vez em que a pessoa abrir aquele modal.

1. Dê um nome ao modal: `<x-ops.modal tour="nome">` ou, em modal do Bootstrap, `data-tour-modal="nome"` no elemento `.modal`.
2. Marque os elementos de dentro com `data-tour="…"`, na mesma view.
3. No registro, acrescente `modal: 'nome'` ao `Tour`. Modal global (ex.: detalhe do RI) usa a rota `'*'`.

O "?" entra sozinho no cabeçalho (`.modal-header`) e lista só os tutoriais daquele modal. Os passos só olham dentro dele, e Esc fecha o tutorial sem fechar o modal.

## Janela inteira, depois cada ponto

Ao entrar numa janela, o primeiro passo destaca a janela **inteira**, com um balão que diz o que ela é; nos passos seguintes o véu fecha em cada ponto. O balão fica ao lado da janela, sem cobri-la (em tela estreita, vai para junto do elemento).

- **Simulação:** `intro="…"` na `<x-tour.scene>`. Obrigatório em lista e formulário; a cena final, que é só o resultado, não leva.
- **Modal:** `intro: ['title' => …, 'text' => …]` no `Tour`. Obrigatório.

O passo entra sozinho na contagem. Há teste que cobra os dois.

## Regras

- **Passo sem elemento na tela nem na simulação é pulado** (sem permissão, menu desligado). Sem nenhum passo, o tutorial some da lista; sem nenhum tutorial, o "?" não aparece. Por isso o mesmo tour serve a perfis diferentes.
- **Novo:** o tutorial que a pessoa ainda não abriu (nesta versão) leva o selo "Novo" na lista, e o "?" ganha um ponto amarelo. Concluir ou pular tira o selo.
- **Abre sozinho** só se: está na validade, o usuário não viu esta versão, não há modal aberto e não é visão de outro usuário (impersonate). Um por página, com uma exceção: o tutorial do próprio "?" (`tutoriais`), que vale em todas as telas e vem logo depois do primeiro que a pessoa vir ou pular.
- **Recurso sistêmico** (está no topo, vale em toda tela): rota `'*'` e tema `TOPIC_HELP` ("Em todas as telas"). Pode ser revisto de qualquer tela pelo "?".
- **Pela busca (Ctrl+K)** a pessoa acha o tutorial de qualquer tela que possa abrir: ele começa na própria página ou leva à tela dele (`?tutorial=<chave>`).
- **Mudou a novidade:** suba `version`; reaparece para todos. Nunca troque a `key`.
- **Passou da validade:** só pelo "?". Novidade que deixou de existir sai do registro.
- Concluir ou pular grava em `user_tours` (`done`/`skipped` e até que passo foi). Rever não rebaixa quem já concluiu.
- Antes da migration a tela funciona normalmente; o tour só não abre sozinho.

## Testar de novo

`php artisan tours:reset email@do.usuario` (ou `--tour=ri-resolver`) faz abrir outra vez.

## Tours atuais

| Chave | Tela |
|---|---|
| `ri-menu` | Listas de serviço e de despacho: os itens do menu |
| `ri-abrir` | Serviço → Acompanhamento: abrir um RI |
| `ri-resolver` | Serviço → Meus RIs |
| `ri-solicitados` | Serviço → RIs solicitados |
| `ri-despacho` | Despacho → RIs recebidos |
| `ri-pedidos` | Despacho → RIs pedidos pela atividade |
| `ri-painel` | Painel do RI |
| `encerramento-antecipar` | Despacho → Encerramento → Em acompanhamento |
| `contratacao-lista` | Contratação → Lista de Contratação |
| `contratacao-retorno` | Contratação → Aguardando retorno interno |
| `contratacao-contratar` | Contratação → À contratar |
| `contratacao-contratadas` | Contratação → Obras contratadas |
| `contratacao-consulta` | Contratação → Consulta de notas/OV e Consultas → Situação de contratação |
| `usuarios-gestao` | Administração → Usuários |
| `empresas-cadastro` | Administração → Empresas e contratos |
| `modal-empresa` | Modal do cadastro da empresa |
| `busca-telas` | Todas: a busca de telas (Ctrl+K) |
| `tutoriais` | Todas: onde fica o "?" e como ler a lista |
| `modal-ri-detalhe` | Modal do detalhe do RI, em qualquer tela |
| `modal-ri-pedir` | Modal "Abrir RI", em qualquer tela |
| `modal-obra-linha` | Modal da linha do tempo da obra |
| `modal-pendencias` | Aviso diário de pendências, em qualquer tela |
| `modal-enc-antecipar` | Modal "Despachar para antecipar" |
| `carta-pagamento` | Parceira → Informes de conclusão / Informes parciais → Carta de pagamento |
| `modal-carta-recebimento` | Modal do recebimento da carta (parceira) |
| `engenharia-cartas` | Engenharia → Informes → Carta de pagamento |
| `modal-carta-termo` | Modal do termo de recebimento (Engenharia) |
| `modal-medicao-encerrar` | Modal de encerramento da Medição/Pagamento: passo a passo e carta de pagamento (substitui `modal-medicao-carta`) |
| `modal-pep-tratado` | Modal "Marcar informe como tratado" (Engenharia → Informes sem saldo no PEP) |
| `modal-arquivo-editar` | Modal "Editar arquivo" (Consulta de nota → Arquivos → lápis; superadm) |
| `modal-arquivo-enviar` | Modal "Enviar arquivos" (Consulta de nota → Arquivos → + Novo; admin) |
| `modal-arquivo-revisar` | Modal "Revisão de arquivos" (Meu histórico do serviço → Revisar) |
| `modal-desenho-encerrar` | Modal de encerramento do Desenho (lista e "Meus RIs"): passo a passo "Para encerrar" |
| `modal-<atividade>-encerrar` | Encerramento de Fiscalização, Análises, Pré-análise, Cadastro, Incorporação, Fluxo reverso, Comissionamento, Levantamento, Publicação, RI e da rodada da Qualidade (`modal-qualidade-encerrar`): `TourRegistry::finishTour`, versão 2 (rodapé fixo `<x-ops.finish-bar>`, PADRAO_TELAS §9.1) |
| `modal-viab-prazo` | Modal "Adicionar prazo" da viabilidade (Em viabilidade, Engenharia e Responsável) |
| `programacao-carteira` | Programação → Sem programação |
| `programacao-enviadas` | Programação → Enviadas à parceira |
| `programacao-obra` | Programação → Tela da obra |
| `programacao-parceira` | Parceira → Programação → Obras para programar |
| `programacao-parceira-obra` | Parceira → Programação → Tela da obra |
