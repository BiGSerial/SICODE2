# Busca de telas (Ctrl+K)

Responde a "onde fica…?". Ctrl+K em qualquer tela, ou a lupa do topo: a pessoa escreve do jeito dela e recebe telas, funcionalidades ("transferir obra") e tutoriais, com o caminho no menu. Não procura obra: isso é em Consultas → Notas/OVs.

> **Regra: tela, botão ou rotina nova entra na busca na mesma entrega.** Item de menu sem frase e página sem entrada fazem o teste falhar.

## Peças

| Peça | Onde |
|---|---|
| O que a pessoa pode abrir (lê os `*Nav`, o topo e o middleware das rotas) | `App\Support\Search\ScreenIndex` |
| Frase e apelidos, telas fora do menu, funcionalidades e o que fica de fora | `App\Support\Search\ScreenCatalog` |
| Palavras vazias, expressões e sinônimos gerais | `App\Support\Search\SearchVocabulary` |
| Ordem dos resultados (sem DOM, roda no Node) | `resources/js/search/rank.js` |
| Janela, teclado e registro | `resources/js/search/index.js`, `<x-search.launcher>` nos três layouts, `resources/sass/ops/_screen-search.scss` |
| Índice e registro | `GET` e `POST /busca-de-telas` (`ScreenSearchController`), tabela `screen_searches` |
| Levantamento completo | `docs/BUSCA_LEVANTAMENTO.md`, gerado por `php artisan screens:inventory` |
| Testes | `tests/Feature/Search/ScreenSearchTest.php` |

O índice vem uma vez por página, quando a janela abre; cada letra é resolvida no navegador.

## Acrescentar

- **Tela no menu:** uma linha em `SCREENS`: `'rota' => ['O que ela faz.', 'apelido, apelido']`. Tela que muda só pelo parâmetro: `rota:parâmetro`.
- **Tela fora do menu:** `EXTRA`, com nome, caminho, ícone e o gate. O gate tem de ser o mesmo que a rota ou o controller exige.
- **Funcionalidade** (o que se faz dentro de uma tela): `ACTIONS`, com as telas onde ela existe e, se não for em todas, as atividades (pastas). Confira no código em que telas o botão existe.
- **Página que não é destino** (detalhe, formulário, arquivo, endereço antigo): `OUT`, com o motivo.
- Depois: `php artisan screens:inventory` e, se for algo que se pergunta muito, mais uma pergunta no teste.

**Frase:** até 90 letras, diz o que a pessoa faz ou vê ali. **Apelido:** como o pessoal fala, sem acento. Palavra que vale para o sistema inteiro (obra = nota = OV) vai nos sinônimos, não em cada tela.

## Como ordena

| Combinação | Pontos |
|---|---|
| A pergunta é igual ao nome | 100 |
| A pergunta é igual a um apelido | 90 |
| Cada palavra no nome · no apelido · no caminho · na frase | 40 · 30 · 25 · 15 |
| Começo da palavra · sinônimo · letra trocada | 85% · 70% · 50% desses pontos |
| O nome completo da tela aparece na pergunta | +30 |
| Atividade em que a pessoa está · papel (despacho ou serviço) | +25 · +15 |
| Telas que ela mais abre pela busca (90 dias) | até +20 |
| Tutorial · portal da parceira visto pela EDP · Administração | −5 · −20 · −60 |

Palavra que não casa com nada derruba a nota; menos da metade casando, ou nota abaixo de 20% da primeira, elimina. O mesmo nome aparece no máximo 3 vezes.

## Acesso

A busca nunca mostra o que daria 403: vale o gate do menu, o da área e o middleware da rota. Usuário só da parceira vê apenas o portal. Superadmin vê todas as atividades.

## O que fica registrado

Uma linha por busca, ao abrir um resultado ou fechar sem achar: termo (número de 4 dígitos ou mais vira `#`), quantos resultados, o que foi aberto e em que tela a pessoa estava. Guardado por 6 meses (`model:prune`, todo dia à 00:40). Em visão de outro usuário não registra. Sem a tabela, a busca funciona e só não aprende.

Para saber que apelido falta:

```sql
SELECT term, COUNT(*) AS vezes FROM screen_searches WHERE chosen IS NULL GROUP BY term ORDER BY vezes DESC;
```

## Próxima etapa (não feita)

Apelidos cadastrados pelo administrador (tabela `screen_aliases` e tela), se o registro mostrar que muda com frequência.
