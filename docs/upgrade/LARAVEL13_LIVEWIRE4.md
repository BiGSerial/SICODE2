# Upgrade: Laravel 10 → 13 e Livewire 2 → 4

Levantamento de 2026-11-16, feito na branch `UPDADE-LARAVEL-13-e-Livewire-4` (commit `bfd3ce9b`).

**Ambiente de validação:** a stack Orca deste worktree (`scripts/orca-worktree-setup.sh`, porta 8103) aponta para o banco `sicode_upgrade`, uma cópia da produção de 2026-11-10 (`sicode_prod-20261110-0000.sql.gz`, 210 tabelas, ~7 GB) já com as migrations da branch aplicadas. Toda fase é conferida nessa stack, com dados reais, antes de ir para QA. Os testes automatizados continuam no `sicode_teste` (`-e DB_DATABASE=sicode_teste`), porque o `RefreshDatabase` apagaria a cópia.

## 1. Conclusão

**Dá para fazer.** Não há dependência que bloqueie, e o servidor (PHP 8.4.27) já atende o Laravel 13, que pede PHP 8.3 ou mais novo. O custo está quase todo no **Livewire 2 → 3**, que mexe em cerca de 590 componentes, 580 views e no JS. O Laravel 10 → 13 sai bem mais barato, e o Livewire 3 → 4 é pequeno.

**Ordem obrigatória:** primeiro o Livewire, depois o Laravel. O Livewire 2.12 não roda no Laravel 11 ou mais novo. Já o Livewire 4 aceita `illuminate ^10|^11|^12|^13` com PHP `^8.1`. Assim, a migração de UI acontece toda ainda no Laravel 10, e o framework sobe depois, com a UI já estável.

```
Fase 0  preparação (rede de testes, inventário)          Laravel 10 + Livewire 2
Fase 1  Livewire 2 → 3  (o grosso)                        Laravel 10 + Livewire 3
Fase 2  Livewire 3 → 4                                    Laravel 10 + Livewire 4
Fase 3  Laravel 10 → 11 → 12 → 13 (um deploy por versão)  Laravel 13 + Livewire 4
Fase 4  limpeza (remover modos legados, docs, CLAUDE.md)
```

Cada fase vai para produção sozinha e fica estável antes da próxima começar. Nunca subir duas fases no mesmo deploy.

## 2. Versões atuais e alvo (resolução real com `composer update --no-install`)

| Pacote | Hoje | Alvo resolvido | Observação |
|---|---|---|---|
| laravel/framework | 10.48.29 | 13.42 | |
| livewire/livewire | 2.12.8 | 4.4.8 | |
| laravel/sanctum | 3.3 | ^4.0 | |
| laravel/tinker | 2.x | ^3.0 | |
| laravel/prompts | 0.1 | 0.3 | Não é usado direto em `app/`. |
| laravel/ui | 4.6.1 | 4.6.3 | |
| backpack/basset | 1.3.9 | **2.0.x** | Major nova; conferir os assets que passam por `@basset`. |
| maatwebsite/excel | 3.1.64 | **3.1.70** (manter `^3.1`) | O composer escolheria a 4.0 + PhpSpreadsheet 5 sozinho. **Travar em `^3.1`** para não somar mais uma migração. |
| phpoffice/phpspreadsheet | 1.29 | 1.30 | Vem com a excel 3.1. |
| nesbot/carbon | **2.73** | **3.x** | Risco alto (ver §4.1). |
| pestphp/pest / phpunit | 2.36 / 10 | ^4.0 / ^12.0 | |
| nunomaduro/collision | 7 | 8 | |
| barryvdh/laravel-debugbar | 3.16 | 4.x | Só em dev. |
| spatie/laravel-ignition | 2.9 | 2.13 | |
| doctrine/dbal | não instalado | — | Ver §4.3. |
| Vite / laravel-vite-plugin | 4 / 0.7 | opcional | Não é obrigatório para o upgrade; fica para depois. |
| laravel/octane | estava fora do `composer.json`, instalado à mão | **removido** (2026-11-17) | **Decisão: o SICODE não usa Octane.** Saíram `config/octane.php`, `docker-compose.octane.yml`, `docker/octane/{Dockerfile,start.sh}`, o store `octane` do `config/cache.php`, o bloco `OCTANE_*` do `.env.example` e o hack do `orca-worktree-setup.sh` que instalava o pacote no vendor. O `php.ini` de upload foi para `docker/php-fpm/php.ini`. **Por que importa para produção:** o `composer update` do passo 2a tirou o Octane do vendor, e o `config/octane.php` que sobrou dava 500 em **todas** as telas (`Class "Laravel\Octane\Octane" not found`). Produção provavelmente tem o mesmo pacote instalado à mão, então o primeiro `composer install` limpo lá teria o mesmo efeito. No deploy, o `composer install` com scripts regera o `bootstrap/cache/packages.php`. Se rodar com `--no-scripts`, apague esse arquivo e rode `php artisan package:discover`. |
| MariaDB (produção) | **10.5.16** (cabeçalho do dump) | sem mudança | O Laravel 13 suporta MariaDB 10.3 ou mais novo. Mas o local/Orca roda **11.8**: teste verde local não prova o SQL de produção. Manter `DB_CONNECTION=mysql`: o driver `mariadb` do Laravel 11 gera tipo `uuid` nativo, que só existe a partir do 10.7. |

## 3. Livewire 2 → 3 → 4: inventário do impacto

Números contados em `app/` e `resources/` nesta branch:

| Item | Ocorrências | Muda para | Automação |
|---|---|---|---|
| Componentes (`app/Http/Livewire`) | 589 | Manter o namespace (`class_namespace` no config) | — |
| `$this->emit/emitTo/emitSelf/emitUp` (PHP) | 686 em 227 arquivos | `dispatch()`, `dispatch()->to()`, `dispatch()->self()` | `livewire:upgrade` faz a maior parte |
| `emitUp(...)` | 218 | `dispatch()` (no v3 o evento sobe por padrão) | **Revisar**: ver §3.1 |
| `dispatchBrowserEvent(...)` | **2.379 em 380 arquivos**, 103 nomes de evento | `dispatch()` com parâmetros nomeados | **Shim** (ver §3.1, item 8) + revisão dos 61 casos com dado escalar |
| `$emit/$emitTo` em Blade (`wire:click`) | 330, sendo **304 com argumentos posicionais** | `$dispatch('x', { nome: valor })` | `livewire:upgrade` troca o nome; os argumentos têm que ser nomeados à mão, batendo com a assinatura do listener |
| `Livewire.emit/emitTo` (JS) | 256 (49 com argumentos) | `Livewire.dispatch('x', { nome: valor })` | Manual (está em 9 arquivos de `resources/js` + ~240 views) |
| `window.livewire.hook` (API v1/v2) | 1 (`resources/js/hierarchy/org.js`) | `Livewire.hook('commit', …)` | Manual |
| `livewire:update` / `livewire:navigated` | 1 + 1 (`schedule-monitor`, `sysspecs`) | hook `commit`/`morph.updated` | Manual |
| `@this.call/.uploadMultiple` | 15 | Continua (`@this` = `$wire`) | Conferir |
| `TemporaryUploadedFile` | 10 arquivos | `Livewire\Features\SupportFileUploads\TemporaryUploadedFile` | sed. **Bug de hoje:** `Protests/Partner/ViewOnly` e `Protests/Services/ViewOnly` já importam a classe do v3, que não existe no v2, por isso o `instanceof` sempre dá falso (ver §3.3) |
| `skipRender()` | 5 | Continua | — |
| `hydrate()` / `hydrateXxx()` | 18 | Continua | — |
| Propriedade e método com o mesmo nome | 41 componentes (`hasFile`, `search`, `hasEvidence`…) | **Nada: não é erro no v3** (corrigido em 2026-11-17, ver §3.1 item 6) | `scripts/upgrade/livewire-collisions.php` fica só como referência |
| `Livewire.hook('message.processed')` etc. | 35 | `commit` hook (no v4, `Livewire.interceptMessage`) | **Manual**, um por um |
| `livewire:load` | 45 | `livewire:init` | sed |
| `wire:model` sem modificador | 934 | `wire:model.live` | `livewire:upgrade` |
| `wire:model.defer` | 1.030 | `wire:model` | `livewire:upgrade` |
| `wire:model.lazy` | 80 | `wire:model.blur` | `livewire:upgrade` |
| `wire:model.debounce.*` | 202 | `wire:model.live.debounce.*` | `livewire:upgrade` |
| `@entangle` | 34 | `@entangle(...).live` quando era imediato | `livewire:upgrade` |
| `wire:model` em atributo de model (`x.y`) | 327 (inclui arrays) | Ligar `legacy_model_binding => true` na fase 1 | Config |
| Props públicas tipadas como Model | 12 componentes | Funciona; conferir serialização | — |
| `protected $listeners` | 309 arquivos | Continua suportado (v3 e v4) | — |
| `$queryString` (propriedade) | 160 arquivos | Continua suportado; no v3 só aparece na URL depois de mudar (`'keep' => true` para manter o v2) | Revisar filtros na URL |
| `getXxxProperty()` (computed legado) | 442 | Continua suportado no v4 (`SupportLegacyComputedPropertySyntax`) | — |
| `WithPagination` + `$paginationTheme = 'bootstrap'` | 197 | Continua; `$page`/`$this->page` some → `getPage()`/`setPage()` | 15 usos de `$page` |
| `WithFileUploads` | 51 | Compatível; testar upload com o limite de 30 MB | — |
| `$this->id` | 8 | `$this->getId()` | sed |
| `Livewire::test` nos testes | 252 | `assertEmitted*` (79) → `assertDispatched*`; `->emit(` (4) → `->dispatch(` | sed + revisão |
| `@livewireScripts/Styles` | 10 layouts | O v3 injeta sozinho; manter as diretivas é inofensivo | — |
| **Alpine via CDN** (`alpinejs@3.x.x`, `@alpinejs/focus`) | 3 layouts | **Remover**: o Livewire 3 já traz Alpine + Focus. Carregar dois Alpines quebra a tela | Manual |
| Rotas full-page | 1 (`Partner\Forms\Viability`) | Funciona; no v4 o recomendado é `Route::livewire()` | — |
| Config `config/livewire.php` | — | Tirar `app_url`, `asset_url`, `middleware_group`, `manifest_path`, `back_button_cache`; manter `temporary_file_upload` | Manual |

### 3.1 Pontos de risco do Livewire 3

1. **Defer passa a ser o padrão.** Hoje 934 `wire:model` mandam requisição a cada tecla. Se não virarem `.live`, filtros, cascatas e totais param de atualizar sozinhos. O `livewire:upgrade` converte, mas é preciso conferir as telas de filtro (`WithListFilters`, `<x-ops.filters>`) e a busca com `debounce.500ms` (`.live.debounce.500ms`).
2. **Eventos.** No v2, `emitUp` só chegava ao pai. No v3 o `dispatch` sobe pela árvore **e também** chega a qualquer listener da página. Os 59 `emitUp('refresh_list')` podem passar a recarregar várias listas de uma vez, o que muda o comportamento e pesa no desempenho. Para cada nome genérico (`refresh_list`, `refresh`, `update_list`, `refreshComponent`), decidir entre `->to(Componente::class)` e manter o global.
3. **Parâmetros nomeados.** No v3, `dispatch('evento', $id)` vira `dispatch('evento', id: $id)`, e o listener recebe pelo nome. Nos 2.379 `dispatchBrowserEvent` o JS recebe `event.detail` com outro formato: no v2 era um objeto; no v3 os parâmetros nomeados chegam como objeto em `event.detail`. Os listeners do SweetAlert (`sweetalertcustom.js`), dos modais e de `closure/*.js` precisam ser conferidos.
4. **Hooks JS.** `message.processed` (32 usos) é como gráficos, tooltips e o ajuste de tabelas (`ops/table-fit.js`, `ops/sticky-head.js`, `home/my-panel.js`) se reaplicam depois de cada render. Se o hook não for portado, a tela até carrega, mas o gráfico ou a tabela some na primeira interação. Isso afeta o contrato `data-my-panel-chart` e o Wall V2.
5. **Morph mais estrito.** O v3 compara o DOM de outro jeito. Componente com mais de uma raiz, `wire:key` faltando em loop ou `wire:ignore` mal posicionado (são 436) dão erro visível. O padrão já exige uma raiz por componente; é preciso varrer o resto.
6. **~~Nome igual para propriedade e método passa a ser erro~~: falso (corrigido em 2026-11-17).** Lido no código do Livewire 3.8.11 (`HandleComponents::callMethods`): o v3 só confere se o método chamado existe entre os métodos públicos da subclasse. Não há validação de colisão com propriedade. Os 41 casos não precisam de mudança. **O risco real que existe ali é outro:** o v3 compara o nome do método **sensível a maiúsculas/minúsculas** (`in_array`), e o v2 usava `method_exists`, que ignora a caixa. `wire:click="Save"` chamando `save()` funciona hoje e quebra no v3. O `scripts/upgrade/livewire-method-case.php` conferiu as 2.139 chamadas das views (`wire:click/submit/change/init/poll`, `@this.call`, `$wire.x()`): **0 com caixa diferente**. Limite: a comparação é contra os métodos de todos os componentes juntos, não componente a componente.
7. **Rota `/livewire/`.** No v4 ela vira `/livewire-{hash}/`. Conferir nginx, proxy reverso e o WAF/firewall do cliente (EDP), se existirem.
8. **`dispatchBrowserEvent` por shim, não por reescrita.** Cinco eventos são 93% do total: `swal` (1.430), `alertar` (271), `hideModal` (207), `showModal` (160) e `torrada` (138). No v2, `dispatchBrowserEvent('x', ['a' => 1])` chega no JS como `event.detail = {a: 1}`. No v3, `dispatch('x', a: 1)` chega **no mesmo formato**. Então um método `dispatchBrowserEvent($nome, $dados = [])` num componente base (ou trait), que chama `$this->dispatch($nome, ...$dados)`, mantém os 2.318 usos com array sem mexer no JS. A troca de `extends Component` para `extends BaseComponent` é um sed só. Revisar à mão só os **61** que passam escalar (`dispatchBrowserEvent('swal', $msg)`, `copyToBoard`): no v3 o dado precisa de nome, e o listener JS passa a ler `event.detail.<nome>`. O shim sai na fase 4, quando cada tela for mexida.
9. **Argumentos posicionais.** No v2, `$emit('abrir', {{ $id }})` chamava `abrir($id)` pela posição. No v3, o `$dispatch` do Blade e o `Livewire.dispatch` do JS só passam **objeto com nome**, e o Livewire casa as chaves com os nomes dos parâmetros do listener. São 304 chamadas em Blade e 49 em JS: cada uma precisa do nome certo (`$dispatch('abrir', { id: {{ $id }} })`). Se o nome não bater, o parâmetro chega nulo e não aparece erro nenhum. É o ponto que mais precisa de teste de evento (Fase 0, item 2).
10. **Nomes de evento.** `refresh_list` (113 emits), `refreshComponent` (79), `refresh_dispatch` (27), `refresh` (23) e `update_list` (18) são os genéricos do item 2. Os `emitTo('files.manager.create-gen-files', …)` usam o nome do componente: mantendo `class_namespace = App\Http\Livewire`, os nomes não mudam.

### 3.3 Achados que valem já, independente do upgrade

- `Protests/Partner/ViewOnly.php` e `Protests/Services/ViewOnly.php` fazem `use Livewire\Features\SupportFileUploads\TemporaryUploadedFile`, que é a classe do v3. No v2 ela não existe, por isso o `instanceof` nunca é verdadeiro e o código protegido por ele nunca roda. A correção na develop é usar `Livewire\TemporaryUploadedFile`. Na fase 1 volta a ser o nome do v3.

### 3.2 Livewire 3 → 4 (pequeno)

- `wire:model` não escuta mais eventos de filhos: em contêiner, usar `.deep`. Nenhum caso encontrado por grep, mas confirmar.
- `wire:model.blur/.change` passa a controlar também o sync no cliente: usar `wire:model.live.blur` se quiser o comportamento do v3.
- Tag `<livewire:x>` sem fechar não renderiza mais: conferir que todas terminam em `/>`.
- Config: `layout` → `component_layout`; `smart_wire_keys` passa a ser `true`.
- O hook `commit` fica deprecado (ainda funciona) em favor de `Livewire.interceptMessage`: migrar quando der.
- Não existe `livewire:upgrade` no v4. Ele só existe no v3, por isso passar pelo v3 é obrigatório.

## 4. Laravel 10 → 13: pontos de impacto

O esqueleto antigo (`app/Http/Kernel.php`, `RouteServiceProvider`, providers) **continua funcionando** no 11, no 12 e no 13. **Não migrar** para o `bootstrap/app.php` enxuto agora; isso fica para a limpeza, se for o caso.

### 4.1 Carbon 3 (Laravel 11) — risco alto

Hoje há 390 chamadas de `diffIn*()` em 212 arquivos: **173 em `app/`** e **217 em views Blade**. As das views são as mais perigosas, porque nenhum teste passa por elas. As que mais aparecem em view: `protests/services/accompany` (9), `protest/common/note-overview` (8), `protests/dispatch/view` (8), `responsible/approval-control`, `protests/dispatch/monitoring`, `legal/controller/demand-detail` e `engineers/analises/approval-control` (6 cada). Só 55 das 173 de `app/` já passam `abs()` ou o argumento `absolute` explícito. No Carbon 3:
- o resultado **tem sinal** (é negativo se a data já passou);
- o resultado é **float** (`diffInDays` pode devolver `2.5`).

Prazo, aderência, TMEP, `DueWindow` e `Deadline` dependem disso. Se nada for feito, os números mudam **sem erro nenhum**. Arquivos com mais usos: `Protests/Analytics/UserSlaDashboard`, `Reports/AdsRequestedReportService`, `Partner/Main` e os `*ListRowPresenter`.

#### Resolvido antes do upgrade (2026-11-16)

**O padrão do SICODE passa a ser:**

```php
(int) $a->diffInDays($b, true)    // absoluto: o que o diffInDays($b) do Carbon 2 fazia
(int) $a->diffInDays($b, false)   // com sinal
```

As duas formas dão o mesmo resultado no Carbon 2 e no Carbon 3. No Carbon 2 o 2º argumento já é `true` por padrão e o retorno já é inteiro, então escrever `true` e `(int)` não muda nada hoje.

O que foi feito:
- **Conversão:** `scripts/upgrade/carbon-diffin-explicit.php --write` converteu **363 chamadas em 200 arquivos**. Foram 287 com `true` acrescentado e 286 com `(int)`. O script não usa regex por linha: ele segue os parênteses, então trata chamadas em várias linhas, `->{$campo}`, `($a ?: now())->…` e argumentos que faltam (`diffInDays()` vira `diffInDays(null, true)`).
- **Prova de que nada mais mudou:**
  1. tirando o `(int) ` e o `true` acrescentados, as 371 linhas alteradas são idênticas às originais;
  2. `php -l` passa em todos os arquivos de `app/` e nas **1.168 views compiladas**. Essa checagem pegou um `(int)` mal posicionado em `exportdd.blade.php`, já corrigido; o `view:cache` sozinho não pega, porque não valida o PHP;
  3. a suíte inteira roda contra a baseline (resultado abaixo).
- **Prova de que fica certo no Carbon 3:** o mesmo roteiro de 45 casos rodou no Carbon 2.73.0 e no 3.15.1 com saída idêntica. Ele cobre dias, horas, minutos, segundos, semanas, meses, anos, `diffInDaysFiltered` e `floatDiffInSeconds`, nas duas direções e com virada de mês.
- **Trava para código novo:** `tests/Unit/Upgrade/CarbonDiffUsageTest.php` falha se aparecer `diffIn` sem o 2º argumento ou sem `(int)` em `app/` ou nas views, e mostra arquivo e linha. O `scripts/upgrade/check-incoming.sh` aplica a mesma regra no que entra da develop.

**Nullsafe `?->` (resolvido em 2026-11-16):** 22 chamadas. Eram as 20 listadas pelo conversor, mais 2 em `protests/dispatch/monitoring` que a 1ª versão deixava passar porque já tinham o `true`. Em nenhuma dava para pôr `(int)` direto, porque `(int) null` vira `0`. Ficaram em duas formas, as duas idênticas ao comportamento de hoje:
- onde o código já fazia `?? 0`: `(int) ($x?->diffInDays(now(), true) ?? 0)` (8 chamadas);
- onde a tela mostrava vazio sem data: `$x ? (int) $x->diffInDays(now(), true) : null` (14 chamadas).

O conversor e a trava passaram a **exigir** isso: um nullsafe sem cast conta como fora do padrão e o teste falha. Hoje `php scripts/upgrade/carbon-diffin-explicit.php` dá **0 chamadas fora do padrão** em `app/` e nas views.

Os 2 `floatDiffIn*` ficaram sem `(int)` de propósito, porque o valor é fracionado mesmo. Os testes em `tests/` não foram convertidos: o contrato (`CarbonDiffContractTest`) usa a forma antiga de propósito, para quebrar no Carbon 3.

Outras mudanças do Carbon 3 que aparecem no código:
- `Carbon::createFromTimestamp()` passa a criar a data em **UTC**, não mais no fuso da aplicação. São 6 usos. Dois deles (`Tools/uploadExcelTool`, `Tools/ExpurgoParcialExecel`) já compensam com `->addHours(3)` e mudam de resultado. Passar o fuso explícito: `createFromTimestamp($ts, config('app.timezone'))`.
- **Carbon dentro do cache:** `Cache::remember(... fn () => Note::...->first()->dt_status)` guarda um objeto Carbon 2 serializado no cache em arquivo. Depois do deploy, o Carbon 3 lê esse objeto. Rodar `php artisan cache:clear` no deploy da fase 3 (Laravel 11) e não confiar no TTL.
- `Carbon::setTestNow` (107 usos nos testes) continua igual.

### 4.2 Outras mudanças do Laravel 11

- PHP 8.2 ou mais novo: ok.
- Sanctum 4: publicar as migrations novas se houver alguma.
- Rate limit passa a ser por segundo (só afeta limiter customizado).
- Tipos `float`/`double` em migration nova mudam de semântica (não afeta as migrations antigas).

### 4.3 Migrations com `->change()` sem doctrine/dbal

No Laravel 11, `->change()` precisa repetir **todos** os modificadores da coluna, senão eles se perdem. Isso só importa quando as migrations rodam do zero, como no **banco de teste** e em ambiente novo. São 3 arquivos: `2024_10_09_143344_modify_order_id_on_viabilities_table`, `2026_06_01_182030_add_uuid_to_legal_demand_assignments` e `2026_06_10_170000_change_external_poolpayments_pool_id_to_string`. Pela regra do projeto, migration já mergeada não se edita. Conferir se o schema final sai igual (`schema:dump` antes e depois). Se não sair, a correção vai numa migration nova.

### 4.4 Laravel 12

- Carbon 2 deixa de ser suportado.
- A regra `image` deixa de aceitar SVG (usar `image:allow_svg` se precisar).
- `HasUuids` passa a gerar UUIDv7 (conferir se algum código depende da ordem/formato v4).
- O disco `local` padrão muda para `storage/app/private` **só se o config não definir**. O `config/filesystems.php` já existe; conferir o root do `local`, porque os Jobs de export usam `Storage::disk('local')`.

### 4.5 Laravel 13

- **CSRF:** `VerifyCsrfToken` vira `PreventRequestForgery` e passa a checar `Sec-Fetch-Site`. O alias continua; 3 testes usam `withoutMiddleware(VerifyCsrfToken::class)`. Testar o fluxo da API externa e do `/partner` atrás do proxy.
- **Cache `serializable_classes = false`** no config novo: só se o `config/cache.php` for sincronizado. Há 58 arquivos com `Cache::remember/put`, incluindo o Wall V2 com `CacheLockTrait`. **Confirmado que há objetos no cache:** `Payment/Main` (tanto `Services` quanto `Dispatchs`) guarda um model `Bancoupdate`, e `Reverse/Main`, `Desenho/Stack` e os dois `Payment/Main` guardam um Carbon (`dt_status`). O `GovernanceAnalytics` (painel da Análise de Projeto, veio da develop em 2026-11-23) guarda `'updated_at' => now()` no snapshot. Com `serializable_classes = false`, essas telas recebem `__PHP_Incomplete_Class`. Manter o config atual ou trocar esses valores por array/string.
- **Session `serialization`:** manter `php`. Trocar para `json` derruba todas as sessões.
- **Prefixos de cache/sessão:** o `config/cache.php` já define o prefixo, então nada muda. Ainda assim, fixar `CACHE_PREFIX` e `SESSION_COOKIE` no `.env` de QA e de produção.
- **`upsert` com `uniqueBy` vazio** passa a lançar exceção. São 34 chamadas de `upsert(`, contando o `upsert()` privado do `ManualRecordImportService`, que não é o do Eloquent. Nenhuma passa array vazio literal. Conferir as que montam o `uniqueBy` em variável (`OvPhaseDurationService`, `OvStatusHistoryService`).
- **`DELETE ... JOIN` com `ORDER BY/LIMIT`** passa a falhar no MySQL/MariaDB < 11.8.1, e produção é 10.5. A busca por statements com `join(` … `->delete()` não achou nenhum: **sem impacto hoje**. Fica como regra para código novo.
- `array_first()`/`array_last()` globais vêm de um polyfill: nenhum helper próprio conflita.
- Pagination: `pagination::default` muda de nome; o projeto usa `bootstrap`, então não há impacto.

### 4.6 SQL Server (sync externo)

São 2 conexões `sqlsrv`. Cada major do Laravel mexe na grammar do SQL Server. Rodar os jobs de sync em QA contra o SQL Server real antes de cada deploy de fase 3.

### 4.7 Fila e deploy

A fila é `database`, e os jobs ficam serializados na tabela `jobs` com as classes da versão anterior (Carbon 2, models, closures). Em todo deploy de fase 3: `php artisan queue:restart` **depois de esvaziar a fila** (no retrato de 10/11 havia 0 jobs pendentes e 0 em `failed_jobs`), `cache:clear` e `view:clear`. As sessões ficam em arquivo e o formato não muda enquanto `serialization` continuar `php`.

## 5. Plano de execução

### Fase 0: rede de segurança (antes de mexer em versão)

1. **Suíte verde e medida:** rodar a suíte inteira (1.981 testes) e guardar o resultado como base.
2. **Testes de caracterização** onde a quebra é silenciosa:
   - cálculo de prazo, SLA e aderência (Carbon), com datas fixas e o valor esperado de hoje;
   - render de cada tela de referência: Home, Painel da equipe, Lista para Pagamento (Main/Stack), Fiscalização, Medição, Encerramento, Jurídico e Wall;
   - um teste por evento crítico (`refresh_list`, seleção em lote, modal de confirmação).
3. **Smoke test genérico:** um teste que monta (`Livewire::test`) cada componente sem parâmetros obrigatórios e só espera "não lançou exceção". Ele pega as quebras em massa das fases 1 e 2.
4. **Checklist manual de navegador** (planilha), com as ~30 telas mais usadas e uma ação de cada (filtrar, paginar, abrir modal, salvar, exportar Excel, upload).
5. **Congelar features grandes** no período da fase 1, ou combinar o rebase diário com a develop. É a fase que dá mais conflito.

#### Andamento da Fase 0 (2026-11-16)

| Item | Entregue | Resultado |
|---|---|---|
| 1. Baseline | `docs/upgrade/baseline-falhas-fase0.txt` | 1.981 testes: **1.919 ok, 52 falhas, 10 pulados**. As 52 já falhavam antes do upgrade. Depois de cada fase, falha fora dessa lista é regressão. |
| 2. Carbon | `tests/Unit/Upgrade/CarbonDiffContractTest.php`, `scripts/upgrade/carbon-diffin-audit.php` | O contrato passa no Carbon 2 e **tem que quebrar no Carbon 3**, para lembrar da regra. A auditoria classifica as 388 chamadas: **277 implícitas** (mudam de sinal no v3; 159 em view), 75 com sinal, 2 absolutas, 25 já seguras e 9 para revisar à mão. |
| 2. Eventos | `scripts/upgrade/livewire-event-map.php` | Das 317 chamadas `$emit`/`Livewire.emit` com argumento, **271 têm conversão mecânica** (todos os listeners do evento têm a mesma assinatura), 45 são ambíguas (mesmo evento, nomes de parâmetro diferentes: usar `->to()`) e 1 não tem listener. |
| 3. Smoke | `tests/Feature/Upgrade/LivewireSmokeTest.php` + `livewire-smoke-known-failures.php` | **351 componentes montam sem erro.** 10 já falham hoje: 2 são código morto (sem view), 4 dependem de contexto, 3 dão 403/404 e 1 depende da tabela `jobs`. Ficam de fora os ~228 componentes que exigem parâmetro no `mount()`: esses só são cobertos pelos testes de tela e pelo checklist. |
| 4. Checklist | `docs/upgrade/CHECKLIST_NAVEGADOR.md` | 34 telas, na ordem de uso real (`audits` de produção, 90 dias). |
| Ambiente | banco `sicode_teste_upgrade` | O `sicode_teste` é compartilhado entre worktrees: uma rodada simultânea deu 1.111 falhas falsas. Suíte do upgrade sempre com `-e DB_DATABASE=sicode_teste_upgrade`. |

Achados de quebra silenciosa no Carbon 3, além do sinal: `LegalDemandSubdemandMetricsService` faz `max(0, finished->diffInSeconds(started))`, e com sinal negativo a métrica vira 0. Em `IsActivityNoteList`, `now()->diffInDays(dt_created)` passa a dar a idade negativa.

**Feito (2026-11-16):** as chamadas `diffIn` implícitas viraram `(int) $a->diffInX($b, true)`, sem mudar comportamento: 363 chamadas em 200 arquivos. Detalhes, provas e as 20 pendentes com nullsafe estão no §4.1. Assim o risco do Carbon saiu da fase 3 e virou um PR próprio, com deploy isolado.

Achados de infraestrutura:
- A tabela `jobs` não é criada por nenhuma migration: existe nos bancos em uso, mas não num banco novo. É a causa de 5 falhas da baseline e de 1 do smoke. Criar com uma migration nova (`queue:table`), protegida por `Schema::hasTable`.
- `ChangePass` e `Partner\RejectedList` não têm view: podem ser removidos.

#### Passo 2b executado (2026-11-17): Livewire 2.12.8 → 3.8.11

Só o Livewire mudou no `composer.lock`. As decisões abaixo vêm do **código do 3.8.11**, não do guia de upgrade, e em vários pontos divergem do `livewire:upgrade` oficial, que **não foi rodado**.

| O quê | Como | Por quê |
|---|---|---|
| `config/livewire.php` | Só chaves do v3; `class_namespace = App\Http\Livewire`, `layout = layouts.app`, `legacy_model_binding = true`, upload de 30 MB, `pagination_theme = tailwind` | Mesmo padrão do v2 (sem `$paginationTheme` era tailwind; as 194 telas com `bootstrap` continuam iguais). |
| `emit/emitTo/emitSelf/emitUp` e `dispatchBrowserEvent` em PHP | **Macros** em `App\Providers\LivewireV2CompatServiceProvider` (o `Component` do v3 é `Macroable`) | Cerca de 3.000 chamadas sem mexer em 380 arquivos. `dispatchBrowserEvent` usa o `js()` do v3 para disparar o `CustomEvent` no elemento raiz com `bubbles` e `detail = data \|\| {}`, idêntico ao v2. Com `dispatch()` o JS receberia `detail = [{…}]`. `emitUp` virou global: o v3 não tem "up". |
| API JS do v2 | **Shim** `resources/js/livewire/v2-compat.js`, primeiro import do `app.js` | `Livewire.emit/emitTo` → `dispatch` com a **lista** de parâmetros (o listener PHP faz `metodo(...$params)`: ordem preservada); `Livewire.on` espalha lista; `window.livewire`; hooks do v2 (`message.processed` → `commit`+`succeed`+microtask, `element.updated` → `morph.updated` etc.) com `component.fingerprint` e `message.updateQueue` no formato antigo. Os módulos do Vite rodam antes do `Livewire.start()` (DOMContentLoaded). |
| Blade/JS/PHP/testes | `scripts/upgrade/livewire3-convert.php` (461 arquivos) | `wire:model` → `.live` (1.168); `.defer` → nada (1.016); **`.lazy` mantido** (o v3 ainda sincroniza no `change`; o oficial troca por `.blur`, que muda o comportamento dos selects); `.debounce` → `.live.debounce`; `@entangle` → `.live`/sem `.defer`; `wire:submit.prevent` → `wire:submit`; **`$emit('x', a)` → `$dispatch('x', [a])`** (lista: o v3 entrega o `detail` ao `__dispatch`, que espalha; número solto quebraria); **`livewire:load` → `livewire:initialized`** (o v2 disparava depois de iniciar os componentes; o oficial usa `init`, que é antes); `TemporaryUploadedFile`; `$this->id` → `getId()` só em componentes; asserções de teste. |
| Alpine via CDN | Removido dos 5 layouts | O `@livewireScripts` do v3 já carrega Alpine + Focus, e os 5 layouts têm a diretiva. |
| Subpasta (`/es_qa`, `/sp`) | `AppServiceProvider::configureLivewireBaseUrl()` passa a URL **completa** do `livewire.js` | No v3, `livewire.asset_url` é a URL do script (no v2 era a base). O endpoint de update não precisa de ajuste: o v3 usa `url()->toRoute(..., false)`, que mantém a subpasta. Sem essa correção, todas as telas davam `Unexpected token '<'` e 0 chamadas Livewire. |
| Um elemento raiz | `scripts/upgrade/livewire-roots-fix.php` (22 views) + `construction/responser/main` à mão | O v3 conta como raiz todo elemento menos `<script>` e lança exceção com debug; sem debug quebra em silêncio. Os extras (`<style>`, `@livewire` filho) foram para dentro da raiz; com duas raízes reais, tudo foi envolvido. O `responser/main` já tinha um `</div>` a mais no original (51/52). **Lição:** a 1ª versão do fixer moveu `<style>` de dentro de `@push` e quebrou arquivos; foi refeito com `@push` mascarado, a partir do commit + conversão. |
| `$this->page` (8 componentes), `$this->id` em view (5), `$this->tacitcount` | `getPage()`, `getId()`, `$this->tacitCount` | O v3 não tem `$page`/`$id`. A propriedade computada procura o método **sensível a caixa** (`getTacitCountProperty`). |

Resultado do smoke no v3: **351/351 componentes montam** (igual ao v2).

**1ª rodada completa no v3 (2026-11-17): o que a prova pegou e como foi resolvido**

| Achado | Causa (no código do v3) | Correção |
|---|---|---|
| Desenho → 500 "multiple root" sem raiz dupla no arquivo | O detector do v3 (só com debug) usa o **libxml** (HTML4), que fecha o `<script>` no primeiro `</`. Um `<script>` inline com HTML dentro de string JS (`` `<p>…</p></div>` ``) fechava a raiz do componente. No navegador (HTML5) a tela estava certa. | `</` → `<\/` dentro de `<script>` inline em `resources/views/livewire` (8 views, 84 trechos). Para o JS é a mesma string. |
| Todo menu lateral (`x-nav.sidebar`) → `RootTagMissingFromViewException` | A raiz `.snav` ficava **dentro de `@if`**. O v3 põe o marcador `<!--[if BLOCK]>` na mesma linha, antes dela, e a regex de raiz (`(?:\n\s*\|^\s*)<tag`) não acha nada. **Lança mesmo sem debug**: derrubaria telas em produção. | Raiz aberta antes do `@if` em `components/nav/sidebar.blade.php` (os dois ramos já usavam a mesma raiz; DOM idêntico). Conferido que nenhuma outra view de componente começa por Blade component com `@if`. |
| Despacho de Encerramento → JS "reading 'querySelectorAll'" | Componentes Alpine (`closureDispatchSelection`, `opsSelection`, filtro do Encerramento) registravam `Livewire.hook` no `init()` e nunca soltavam. O morph do v3 recria o Alpine, e a instância velha rodava sem `$root`. | Guardar o retorno do `Livewire.hook` (no v3 é a função que desfaz), chamar no `destroy()`, e `if (!this.$root) return`. |
| "página 2" e "ver" sumindo em muitas telas | **Instrumento:** o template de paginação do v3 tem a navegação de celular (escondida) antes; e `$dispatch` caía na lista de verbos que gravam. | Crawler pega o link **visível** e normaliza `$dispatch` → `$emit` antes do critério. |
| Rótulo "Next »" em inglês na paginação | Igual no v2 (`@lang('pagination.next')` sem tradução no projeto). **Não é regressão.** | Melhoria à parte: traduzir `pagination.*`. |
| ~110 testes | API de teste do v2: `assertDispatchedBrowserEvent`, `->payload`, `->lastRenderedDom`, `Livewire::getClass`; testes que conferem a sintaxe antiga no fonte; fake de PDF sem conteúdo (o v3 detecta o tipo pelo conteúdo); chamada depois de 403 no mesmo componente; `assertSeeInOrder` sobre a resposta JSON. | `tests/Support/LivewireV2Testing.php` (macros `assertDispatchedBrowserEvent`, `assertNotDispatchedBrowserEvent`, `v2Effects()`, `v2Payload()` no `Testable` do v3, que é `Macroable`); `->html()`; testes de sintaxe atualizados para `.live`/`$dispatch(…, [..])`; PDF fake com cabeçalho `%PDF`; um componente por ação no teste de 403; conferência no `html()`. |

**2ª rodada (2026-11-17)**
- **Navegador:** 97 telas, 4 falhas, as mesmas da referência v2 ou já explicadas. **2 telas consertadas** pelo v3 (`to_accompany` de Desenho e Pagamento), 325 chamadas Livewire sem falha.
- **Suíte:** 7 falhas novas, resolvidas assim:
  - **Componentes com `_` no caminho** (`Services\Analises_pre\*`, 4 componentes): o v3 resolve nome → classe com `Str::studly` (`analises_pre` → `AnalisesPre`) e não achava a pasta `Analises_pre`. **As telas de Pré-análise davam 500.** Agora têm nome registrado em `LivewireV2CompatServiceProvider::ALIASES`, e `tests/Feature/Upgrade/LivewireComponentNamesTest.php` barra casos novos.
  - **PDF falso vazio nos testes:** a triagem `AttachmentPolicy` confere o conteúdo, e o v3 detecta o tipo pelo conteúdo, então o PDF vazio é recusado como deve. Foi criado `LivewireV2Testing::fakePdf()` (PDF real do tamanho pedido) nos 16 usos.
  - **Regex de teste e marcadores de morph** (`<!--[if BLOCK]>`) entre as tags.
- **Diferença de linhas entre rodadas:** aparece também entre duas rodadas **no v2** (Painel da equipe 45 × 2; Fiscalização 24 × 30). São listas que terminam de carregar em momentos diferentes: ruído do instrumento, não regressão. A comparação de linhas só vale para tela estável nas duas rodadas de referência.
- **Comportamento novo observado:** o **Relatório de Produção** carrega em partes encadeadas por `wire:init` (`loadNext`). No v2 o `wire:init` de elemento que aparecia depois de um update não disparava, então a tela parava na 1ª parte (52 linhas nas duas rodadas). No v3 dispara e a tela carrega as partes seguintes, como o código pretendia (75 linhas). **Conferir no navegador.**

#### Rotina de paridade com a develop (vale para todas as fases)

A develop continua recebendo features em paralelo. A cada commit nesta branch:
1. `git merge develop` (a develop **local**, `/home/will/code/SICODE2`, que fica à frente do `origin/develop`). Se der conflito, parar e resolver junto com o time.
   **Depois do passo 2b (Livewire 3), use `scripts/upgrade/merge-develop.sh` em vez do `git merge develop` direto.** A develop continua em sintaxe do v2, e um `wire:model="x"` novo mudaria de comportamento em silêncio (no v2 manda a cada tecla; no v3 só na próxima ação). O script converte os arquivos que a develop mudou **antes** do merge, num worktree temporário, porque o conversor não é idempotente e não pode rodar no resultado. A develop não é alterada. Simulado em 2026-11-17 com um commit falso: `wire:model` → `.live`, `.defer` → padrão, `$emit('salvar', 5)` → `$dispatch('salvar', [5])`, merge limpo.
2. `scripts/upgrade/check-incoming.sh <commit-antes-do-merge>`: confere só as linhas que entraram. `[AJUSTAR]` = corrigir já na branch (ex.: `diffIn` implícito, `livewire:load`, Alpine via CDN, colisão propriedade/método). `[REVISAR]` = olhar com cuidado. `[ok-plano]` = coberto pela conversão automática ou pelo shim.
3. Rodar os testes que entraram mais o smoke (`tests/Feature/Upgrade`) no `sicode_teste_upgrade`. Falha que não está em `baseline-falhas-fase0.txt` é regressão.

Registro:

| Data | Commits da develop | Arquivos | `[AJUSTAR]` | Testes |
|---|---|---|---|---|
| 2026-11-16 | 5 (até `9a7a56ac`) | 28 PHP/JS | nenhum (`diffIn` novo já veio na forma `(int) …, false`) | ok; 2 falhas já estavam na baseline |
| 2026-11-16 | 2 (até `c16efd01`) | 1 (`Update/Integridade`) | nenhum | trava do `diffIn` ok |
| 2026-11-17 | 2 (ADS: custo das ordens e prazo, até `a5113bdc` convertido) | 14 | nenhum; 1 conflito em `AdsSituationService` (a develop trocou o `diffIn` por `Deadline::daysFromNow()`, que já está no padrão): ficou a versão da develop | `AdsSituationListTest` + grupo upgrade: 373 ok |
| 2026-11-17 | 1 (D5: desvincular nota, `FiveNoteUnlinker`), já no Livewire 4 | 4 | nenhum | `AdminD5EditTest` + grupo upgrade: 369 ok |
| 2026-11-18 | 8 (pilha esperando o SAP, `<x-ops.sap-wait>`, relatório de produção, até `0233d76b`), já no Laravel 11 | 41 | nenhum; 3 conflitos de uma linha (`desenho`, `payment/accompany`, `supervision`): a develop acrescentou o selo do SAP onde a branch não mexeu, ficou a versão da develop | 6 arquivos que entraram + grupo upgrade: 430 ok, 10 pulados |
| 2026-11-23 | Análise de Projeto reescrita (fila, histórico e painel com `ReviewModal`/`HistoryModal`, `GovernanceAnalytics`), selo do SAP nas listas, prazo da Medição vencido em dias corridos, até `7c1ae9cf`, já no Laravel 12 | 13 testes + código | 8 arquivos em conflito: a develop reescreveu os trechos, ficou a versão dela (convertida). Conferido que o lado da branch só tinha a conversão automática e o escape `<\/` em `<script>`; raízes ok (`livewire-roots-fix`: 0). `[AJUSTAR]` em `resources/js/ops/selection.js`: só o comentário citava `wire:model.defer` (o comportamento é o do `wire:model` sem `.live`), ajustado. `[REVISAR]` cache do `GovernanceAnalytics` com Carbon: anotado na §4.5 | 13 arquivos que entraram + grupo upgrade: 485 ok, 10 pulados. As 3 telas da Análise de Projeto entraram no roteiro do crawl: abrem sem erro (`passo3b-m2`, 100 telas, 0 regressões). Na 1ª rodada a fila deu `pageChecked is not defined`: o `public/build` era de 17/11 e não tinha o JS novo da develop. Recompilado; o `merge-develop.sh` agora roda `npm run build` quando entra JS/SCSS |
| 2026-11-23 | 1 (`acee8338`: informe cancelado nos controles e na Publicação, Relatório de Produção, filtro de empresa no Controle de Pagamento), já no **Laravel 13** | 22 | 1 conflito de uma linha (`publication/accompany/table`: a develop acrescentou `:canceled` no selo), ficou a versão dela. **Quebra achada pelos testes, não pelo `check-incoming`:** o Relatório de Produção usa `$this->forgetComputed('snapshot')` e o teste novo `getPublicPropertiesDefinedBySubClass()`, os dois do Livewire 2 (`BadMethodCallException` no 3/4). Corrigido com macros na camada de compatibilidade (`unset($this->x)` e `$this->all()`) e regra nova no `check-incoming` | 3 arquivos de teste que entraram + grupo upgrade: 47 ok. Crawl `passo3c-m` × `passo3c-b`: **0 regressões**; o Relatório de Produção abre e pagina (6 chamadas Livewire ok); 1 diferença (passo "página 2" do Despacho do Encerramento, oscilação de rodada) |
| 2026-11-24 | Pedido de pull da `main`: ela (`48726640`, igual ao `origin/main`) já estava inteira na branch, nada a trazer. Da develop, 2 (`2b83e296` Base OV agendada às 07:05 e 08:05; `ea25c114` Parcial em medição com Informe Final ainda não pronto), no Laravel 13 | 3 | nenhum; merge limpo. Agendamento novo confere no `schedule:list` (`5 7,8 * * *`) | `PartialWithFinalInformeListedTest` + testes do `NoteFilter` + grupo upgrade: 56 ok; 1 falha (`PublicationWorkReportDispatchList › opens shared dispatch modal`), que está na baseline desde a Fase 0 |
| 2026-12-01 | 28 (até `f239a699`: Qualidade no padrão do projeto, Encerramento com central de transferência, calendário de feriados em Administração, auto-atribuição por atividade, prazos do pós-obra na Home/Painel, tratamento do 419, informe parcial em abas, nomes de download), já no Laravel 13 + Livewire 4 | 232 | 21 conflitos (a base comum é a develop **sem** conversão, então todo trecho que a develop mexeu de novo conflita com a versão convertida): ficou a versão da develop já convertida em todos, só com `$this->page` → `$this->getPage()` em `Closure\Inbox\Index` e `PostWorkProcessReport` e o `(int)` do `diffIn` em `Oexterno\Main`. **Ajustes:** `resources/js/livewire/page-expired.js` usava `Livewire.onPageExpired` (não existe no v3/v4; o tratamento do 419 nunca rodaria) → `Livewire.interceptRequest` + `onError`; `history-modal` da Análise de Projeto com `@if` inline no meio do texto (o v4 põe marcadores `<!--[if BLOCK]>` e quebra "1 pendência · 2 conformes") → expressão; paginação bootstrap do Livewire 3/4 mostrava "Showing X to Y of Z results" em inglês ao lado do "Exibindo" do `<x-ops.pager>` em todas as telas com `$paginationTheme = 'bootstrap'` (falha antiga do upgrade, pega pelo teste novo da Qualidade) → `resources/views/vendor/livewire/bootstrap.blade.php` com o layout do v2. O `check-incoming.sh` passa a barrar `onPageExpired` e `$this->page`. | 22 testes que entraram + `tests/*/Upgrade`: 3 falhas que também ocorrem na develop (`ClosureStatusMapInboxTest › renders…`, `PepBudgetWatchTest › painel de viabilidade…` e `› todo menu lateral…`) e 1 intermitente nas duas (`PepBudgetWatchTest › menus de atividade…`: a `UserFactory` sorteia `admin`, que libera `closure.manage`); 0 regressões |
| 2026-12-04 | 9 (até `3c81f652`: SAP pendente pela cor da linha nas listas e controles, controles com dias úteis/corridos pela parametrização e modal de atribuição no padrão ops-modal com seleção em massa, export Excel do Despacho, Status das OVs e Relatório geral SICODE no padrão de dashboards, evidência do engenheiro no Parcial) | 121 | 16 conflitos: ficou a versão da develop já convertida em todos (o `days()` do `SupervisionControlRowPresenter` passou a usar o `ProcessClock`, então o `(int) diffInDays` da branch saiu junto); no CLAUDE.md, a regra nova do controle (SAP/`WithRowStateShortcuts`) com a busca `wire:model.live.debounce.500ms` da branch. **Ajustes:** `reports/general-sicode` tinha `@if` inline no meio do texto ("Atualizado às") → expressão; comentário com `wire:model.defer` em `Reports\OvStatusAging`; `PartialEngineerEvidenceTest` usava `UploadedFile::fake()->create('x.pdf')` (bytes nulos: no v3/v4 o tipo vem do conteúdo e o `mimes:pdf` recusa) → `LivewireV2Testing::fakePdf`. `[REVISAR]` de cache: só arrays (o `generated_at` volta como string ISO). | 11 testes que entraram + `tests/*/Upgrade`: 67 ok, 0 falhas |
| 2026-12-15 | 19 (até `e1279d2e`: códigos de erro `D{UF}-NNN` com alerta padrão, Qualidade (configuração e relatório gerencial), D5 aguardando resolução em tela única para Engenharia e Responsável, listas de Responsável/Engenharia no padrão ops, linha do tempo dos parciais, barras de rolagem finas) | 369 | 43 conflitos: 19 arquivos que a develop removeu (telas unificadas; do nosso lado só havia conversão) e 24 alterados, em que ficou a versão da develop já convertida, reaplicando `getId()` em `files/evidence/upload-evidence`. Nenhum `[AJUSTAR]`. 2 migrations novas. **Testes adaptados à API do Livewire 4:** `payload['effects']['dispatches']` → `browserEvents()`, `lastResponse` → `assertForbidden()`, `emitTo`/`wire:model.debounce` esperados no HTML → `dispatchTo`/`wire:model.live.debounce`, `assertSeeLivewire` → `wire:name`. | 26 arquivos de teste que entraram + `tests/*/Upgrade`: 6 falhas conhecidas (5 da baseline e `ClosureStatusMapInboxTest › renders…`, que também falha na develop); 0 regressões |
| 2026-12-16 | 19 (até `30d85ad0`: módulo de Retorno Interno, Contratação no padrão de listas, usuários, tutoriais, busca Ctrl+K, aviso diário) | 550 | 53 conflitos, 44 resolvidos convertendo também a base comum (a rotina `merge-develop.sh` agora faz isso) e 9 à mão: `Kernel` com as duas rotinas; `Closure\Inbox\Index`, `Category` e `Reclaim` na versão da develop; 5 arquivos removidos. **Ajustes:** `}}` perdido na conversão da lista do Desenho, `wire:model.defer` montado em PHP (usuários), `$this->page` em 2 listas da Contratação, `@php(...)` com colchetes nas evidências do parcial, tela de tecnologias na busca. Regra nova no `check-incoming` para atalhos de teste do v2. 14 migrations novas | 1.211 views compilam; prova de telas (100) sem regressão; suíte completa em 8.4 (com o Azurite): 2.889 casos, 39 falhas, 37 da baseline + `ReportsSearchInformes › Partial timeline` (já falhava antes) e `SupervisionPartnerVisibility` (da develop, dependente da ordem, ver acima) |

**Suíte depois da conversão do `diffIn` (2026-11-16):** 1.996 testes, 1.931 ok, 55 falhas e 10 pulados. Comparando com a baseline: 1 teste foi consertado e 4 falhas são novas, **nenhuma causada pelo upgrade**:
- `SupervisionPartnerVisibility › partner only sees its own eligible work report on a shared note` falha também **sem** a conversão (conferido revertendo o patch). Veio com o merge da develop, provavelmente `fe582dcc` ("Contagem dos dias" na Lista para Fiscalização). Corrigir na develop.
- `SicodeContractDispatchVisibility › completed activity is not visible…`, `PartnerAccessGate › blocks all items when the configured group is disabled` e `PartnerWorkreportsCompanyResolution › one active btzero ep work report…` passam isolados e só falham na suíte inteira. Dependem da ordem dos testes (estado vazando entre testes); não são regressão.

### Fase 1: Livewire 2 → 3 (Laravel 10)

Branch longa, rebaseada todo dia na develop, com commits pequenos por tipo de mudança:

1. `composer require livewire/livewire:^3.0` e ajustar o `config/livewire.php`: manter `class_namespace`/`layout`; `legacy_model_binding => true`; remover as chaves extintas.
2. Rodar `php artisan livewire:upgrade` e commitar **só** o que ele fez, separado do resto, para facilitar a revisão.
3. Converter `dispatchBrowserEvent` → `dispatch` com parâmetros nomeados (script + revisão) e ajustar os listeners JS de `event.detail`.
4. Revisar os `emitUp` e os eventos genéricos (§3.1, item 2).
5. Portar `Livewire.emit*`, `livewire:load` e os 35 `Livewire.hook` em `resources/js` e nas views.
6. Remover o Alpine/Focus via CDN dos 3 layouts.
7. Trocar `$this->id` e `$page`; resolver as colisões de nome propriedade/método.
8. Ajustar os testes (`assertEmitted*` → `assertDispatched*`).
9. Rodar a suíte e o smoke test, depois o checklist manual em **stack Orca** e em QA (`deploy-sicode2 qa fast`), com uso real por alguns dias.
10. Produção. Deixar uma semana de observação (log de erros JS e PHP) antes da fase 2.

**Rollback:** a fase 1 não mexe em banco. Voltar é redeploy do commit anterior + `php artisan view:clear` + rebuild dos assets.

#### Execução da Fase 1 nesta branch (passo a passo com prova)

**Segurança: produção roda hoje com 69 alertas conhecidos nas dependências** (`composer audit` do lock da develop em 2026-11-17): 3 críticos, 25 altos. Entre eles:
- **bypass de autenticação do `TokenGuard` do Laravel** (crítico; corrigido no 10.50.4);
- 2 críticos no PhpSpreadsheet (usado nos Excel);
- 9 altos no CommonMark;
- 9 no Guzzle;
- **CRLF injection na regra `email` padrão**, sem correção em nenhum 10.x/11.x, só no 12.60+ e no 13.

O Composer 2.11 passou a **bloquear** a instalação de versões com alerta. Por isso, no Laravel 10, qualquer `composer require/update` precisa de `--no-blocking`. Use a flag só no comando: não ligue `policy.advisories.block=false` no `composer.json`. O passo 2a sozinho já é um ganho de segurança independente do resto do upgrade. Os 5 alertas que sobram (todos do `laravel/framework` 10) só saem na Fase 3.

Cada passo é um commit. Depois de cada um, rodar na stack de provas (PHP 8.4 + cópia da produção) e comparar com a baseline:

1. `vendor/bin/pest` no `sicode_teste_upgrade`: falha fora de `baseline-falhas-fase0.txt` é regressão;
2. `scripts/upgrade/provas/run.sh <passo>` e `compare.py baseline <passo>`: nenhuma regressão e nenhuma diferença de linhas, status ou redirecionamento ([PROVAS_ATIVIDADES.md](PROVAS_ATIVIDADES.md));
3. merge da develop e `check-incoming.sh`.

Os passos **1a–1c funcionam ainda no Livewire 2** e reduzem o tamanho do passo 2, que é o único que troca a versão:

| Passo | O quê | Funciona no v2? |
|---|---|---|
| ~~1a~~ | ~~Renomear as 41 colisões propriedade/método~~: **cancelado**, não é erro no v3 (§3.1 item 6) | — |
| 1b | `TemporaryUploadedFile` com o namespace certo (corrige o bug de hoje nos 2 `ViewOnly`) | sim |
| 1c | `config/livewire.php`: deixar só as chaves que o v3 entende (`class_namespace`, `view_path`, `layout`, `temporary_file_upload`, `render_on_redirect`) | sim (o v2 ignora as que faltam e usa o padrão) |
| 2a | **Rodada de segurança** (2026-11-17): `composer update --no-blocking` dentro das versões que o `composer.json` já permite. Livewire continua em 2.12.8. Laravel 10.48.29 → **10.50.4**, PhpSpreadsheet 1.29 → 1.30.8, maatwebsite/excel 3.1.64 → 3.1.70, Guzzle 7.9 → 7.16.2, CommonMark 2.7 → 2.10.7, Symfony 6.4.23 → 6.4.50 (89 pacotes). `composer audit`: **de 69 alertas (3 críticos) para 5 (0 crítico)** | sim |
| 2b | `composer require livewire/livewire:^3` (só o Livewire) + `livewire:upgrade` com as respostas abaixo | não: é a troca |

**Cuidado com o `livewire:upgrade` (lido no código do 3.8.11, `ReplaceEmitWithDispatch`):** ele pede confirmação passo a passo, e alguns passos **não podem ser aceitos**:
- **Recusar** `dispatchBrowserEvent → dispatch`. A regra é `/\$this->dispatchBrowserEvent\((.*)\)/ → $this->dispatch($1)`: o array vira **um parâmetro posicional** e o JS passa a receber `event.detail = [{…}]` em vez de `{…}`. Os 1.430 `swal`, os `showModal`/`hideModal` e o `torrada` parariam sem erro nenhum. Fica com a macro (passo 3), que espalha o array como parâmetros nomeados e mantém `event.detail = {…}`.
- **Recusar** `$this->emit/emitTo/emitSelf → dispatch` em PHP. A macro mantém essas chamadas funcionando. O listener do v3 chama `metodo(...$params)`, então um parâmetro posicional enviado do PHP continua chegando na ordem (confirmado em `SupportEvents::__dispatch`). Assim os 686 `emit*` não precisam de mudança.
- **Aceitar** os passos de `wire:model` (`.live`, `.defer`, `.lazy`→`.blur`), `@entangle`, `wire:load`→`wire:init`, `TemporaryUploadedFile` e as asserções de teste.
- O `$emit(...)` do Blade vira `$dispatch(...)`, mas o argumento posicional do Blade **não funciona** no v3: o `$dispatch` do Alpine manda o valor como `event.detail`, e o `__dispatch` espera uma lista de parâmetros. Esses 304 casos são convertidos pelo `livewire-event-map.php` (passo 4), com o nome do parâmetro do listener.
- O v3 não tem `emitUp`: no v3 todo `dispatch` sobe pela árvore e chega a qualquer listener da página. A macro `emitUp` vira `dispatch` (o mesmo alcance global já descrito no item 2 do §3.1).
| 3 | Shim por **macro no `Component`** (confirmado: no v3.8.11 o `Livewire\Component` usa `Macroable`). Um service provider registra `dispatchBrowserEvent`, `emit`, `emitTo`, `emitUp` e `emitSelf` chamando o `dispatch` do v3, e as chamadas em PHP (686 `emit*` e 2.379 `dispatchBrowserEvent`) continuam funcionando sem mexer nos 380 arquivos. Macro não pode ser chamada pelo front, porque o v3 só aceita métodos da subclasse, mas isso não muda nada aqui: essas chamadas são todas em PHP. | — |
| 4 | Eventos com argumento posicional → nomeados (`livewire-event-map.php`: 271 automáticos, 45 à mão) | — |
| 5 | JS: `livewire:load` → `livewire:init`, `Livewire.hook('message.processed')` → `commit`, `Livewire.emit` → `dispatch`; tirar o Alpine via CDN dos **5** layouts (`padrao`, `padrao_ext`, `company`, `login_new`, `forms/viability`) | — |
| 6 | `$this->id`, `$page`, testes (`assertEmitted*`) | — |
| 7 | Rodada completa: suíte + prova de atividades + checklist manual | — |

#### Rodapé com as versões (2026-11-17)
Os layouts internos (`padrao`, `company`, `padrao_ext`, `forms/viability`) mostram no rodapé, por `<x-layout.tech-stack />`, as principais tecnologias com a versão lida da identificação oficial de cada uma: `PHP_VERSION`, `Application::VERSION` (Laravel), `Composer\InstalledVersions` (Livewire), `VERSION()` do banco (cache de 1 h, por conexão) e, no navegador, `Alpine.version`, `bootstrap.Tooltip.VERSION` e `Chart.version` (`resources/js/layout/tech-stack.js`). Assim cada passo do upgrade aparece sozinho na tela, sem editar layout. Teste: `tests/Unit/Upgrade/TechStackTest.php`. As telas de login (públicas) ficam como estavam: não expõem versão de banco sem autenticação.

### Fase 2: Livewire 3 → 4 (Laravel 10)

Alvo: `livewire/livewire` 4.4.x (aceita `illuminate ^10–^13`, PHP `^8.1`). Levantamento feito no guia oficial (`docs/upgrading.md` do pacote) **e no código-fonte do v4**, cruzado com o SICODE (2026-11-17):

| Mudança do v4 | No SICODE | Ação |
|---|---|---|
| `layout` → `component_layout`, `lazy_placeholder` → `component_placeholder` | 1 rota full-page (`Partner\Forms\Viability`) | renomear as chaves; `component_layout` continua `layouts.app` |
| `smart_wire_keys` passa a `true` por padrão | config já fixa `false` | manter `false` (mesmo comportamento; rever na Fase 4) |
| `wire:model` ignora evento de filho (precisa `.deep` em contêiner) | 2.128 `wire:model` em `input/select/textarea`; 128 via `<x-ops.search>`, `<x-ops.segmented>`, `<x-survey.select>`, que repassam o atributo para o próprio `input/select` | nenhuma |
| `.blur`/`.change` passam a atrasar também o estado no cliente | 0 usos (`.lazy` continua igual) | nenhuma |
| Tag `<livewire:x>` precisa fechar | 0 sem fechar (as 2 multilinha fecham com `/>`) | nenhuma |
| `wire:transition` com modificadores | 0 | nenhuma |
| `wire:model` com `[` vira acesso a índice | 0 (os 6 casos usam `.{{ id }}`) | nenhuma |
| `stream()` muda a ordem dos parâmetros | 0 (os `stream(` são do `FileStorageService`) | nenhuma |
| URLs `/livewire/*` → `/livewire-{hash}/*` (hash do `APP_KEY`) | `AppServiceProvider::configureLivewireBaseUrl()` fixava `/livewire/livewire.js` | remover o override: o v4 monta a URL com `url()`, que já leva a subpasta (`/es_qa`, `/sp`). Liberar `/livewire-*` em proxy/firewall |
| Hooks JS `commit`/`request` "deprecated" | shim `v2-compat.js` e 5 módulos usam `commit`, `morph.*`, `element.init`, `component.init` | continuam no v4 (`js/request/legacy.js`, mesma assinatura; `succeed` roda depois do morph). Migrar para `interceptMessage` na Fase 4 |
| `ComponentRegistry` removido (virou `livewire.finder` + `livewire.factory`) | `LivewireComponentNamesTest` | reescrever o teste com a API nova |
| **Limites novos de requisição** `payload.max_size` (1 MB), `max_components` (200), `max_calls` (50), `max_nesting_depth` (10). **Não estão no guia** | o v3 não limitava | medido no crawl (`crawl.cjs` grava o maior payload por tela): no máximo 13 KB, 3 componentes, 1 chamada. Ficaram os valores do pacote, explícitos em `config/livewire.php` |
| Upload em partes (chunk) acima de 1 MB (no guia) | **não existe no 4.4.8** (só no `main` do pacote, sem versão lançada) | nada; o upload continua num POST, agora em `/livewire-{hash}/upload-file`. Conferido no navegador: PDF de 3 MB enviado em `/admin/company/list` |

Mais duas diferenças que só apareceram na execução:
- **Teste de componente com registro de outro dono.** No v4, o harness (`RequestBroker`) entrega `ModelNotFoundException`, `AuthorizationException` e `HttpException` ao handler do Laravel: o teste recebe a resposta 404/403, como numa requisição real, e não a exceção. A proteção do app é a mesma (`firstOrFail`). Teste novo usa `->call(...)->assertNotFound()` / `->assertForbidden()`, não `expectException`. Ajustados: `OpsReverseListsTest` e `ClosurePartnerSignalTest`.
- **`make:livewire`** gera componente de arquivo único com ⚡ por padrão. Config fixa `make_command.type = class` e `emoji = false`, além de `class_path = app/Http/Livewire`.

#### Execução (2026-11-17)
| Prova | Resultado |
|---|---|
| Pacotes | `livewire/livewire` 3.8.11 → **4.4.8**; guzzle 7.16.2 → 7.16.3 e psr7 2.13.3 → 2.13.4 (patch, vieram no `-W`) |
| Suíte (PHP 8.4) | 2.032 testes: 54 falhas, todas da baseline ou já conhecidas (`PartnerWorkreportsCompanyResolution` só falha na suíte inteira, `SupervisionPartnerVisibility` veio da develop). As 2 novas eram a mudança do harness acima, corrigidas |
| Grupo upgrade | 384 ok: 351 componentes montam, nomes resolvem (`livewire.finder`/`livewire.factory`), URLs na subpasta (`LivewireSubfolderUrlsTest`) |
| Navegador, 97 telas | `passo2c` × `ref-2c`: **0 regressões**, 1 consertada (Publicação), 2 que já falhavam |
| Upload | PDF de 3 MB pelo navegador em `/livewire-{hash}/upload-file`: ok |

Passos:
1. `composer require livewire/livewire:^4.4 --no-blocking` e `php artisan optimize:clear`.
2. Config e `AppServiceProvider` como na tabela; teste de nomes na API nova.
3. Suíte + crawl comparado com `ref-2c` (referência no v3, já com o merge da develop de 2026-11-17).
4. Liberar `/livewire-*` em proxy e firewall; QA e depois produção.

### Fase 3: Laravel 10 → 11 → 12 → 13

Um passo por major, cada um com deploy próprio em QA → produção. Dá para usar o Rector (`driftingly/rector-laravel`, `LaravelSetList` do 11, 12 e 13) só como **dry-run** para listar as mudanças, aplicando à mão o que fizer sentido.

- **11:** subir o framework e os pacotes (sanctum 4, collision 8, basset 2, pest 3 / phpunit 11). Revisar o Carbon 3 (§4.1) e as migrations com `->change()` (§4.3). Rodar o sync SQL Server.
- **12:** SVG em `image`, UUIDv7, disco `local` (§4.4). Executado: ver "Passo 3b".
- **13:** tinker 3, pest 4 / phpunit 12. CSRF, cache, sessão, `upsert`, `DELETE JOIN` (§4.5). Fixar `CACHE_PREFIX` e `SESSION_COOKIE`. Executado: ver "Passo 3c".

Em cada passo: `composer update` no container com **PHP 8.4** (o mesmo do servidor; o local 8.5 não prova compatibilidade), suíte, smoke, checklist curto, QA e produção.

#### Passo 3a executado (2026-11-18): Laravel 10.50.4 → 11.57.1

**Preparo, commit separado (`edab77d0`):** no Carbon 3, `createFromTimestamp()` sem fuso devolve **UTC**, 3 h adiantado, sem erro nenhum. As 6 chamadas (`QueueMonitorService` ×2, `AdsImportRaw`, `uploadExcelTool`, `ExpurgoParcialExecel`, `ClearOldExports`) passaram a receber `config('app.timezone')`. A trava `tests/Unit/Upgrade/CarbonTimestampUsageTest.php` barra chamada nova sem fuso.

| Item | O que mudou |
|---|---|
| Pacotes | `laravel/framework` 10.50.4 → **11.57.1**; `nesbot/carbon` 2.73 → **3.15.1**; `laravel/sanctum` 3 → **4.4**; `nunomaduro/collision` 7 → 8.5; `laravel/prompts` 0.1 → 0.3; `laravel/tinker` 2.11; Symfony 6 → 7.4; `laravel/serializable-closure` 2. Pest 2 / PHPUnit 10 e basset 1.3 continuam (são compatíveis com o 11) |
| Estrutura | Mantida a estrutura antiga (`Kernel`s, `RouteServiceProvider`, middlewares em `app/Http/Middleware`). O Laravel 11 aceita as duas, e a nova não traz ganho que justifique o risco |
| `config/sanctum.php` | A chave `verify_csrf_token` virou `validate_csrf_token` (a antiga continua sendo lida como reserva). `authenticate_session` **não** foi adicionado, para manter o comportamento |
| `diffIn*` | Sem mudança de código: as chamadas já estavam na forma explícita da Fase 0 (§4.1). O `CarbonDiffContractTest` agora fixa o contrato do Carbon 3: sem o 2º argumento dá número com sinal e fração; a forma explícita dá os valores de antes |
| `->change()` | As 3 migrations já repetem todos os modificadores da coluna: o schema sai igual, sem migration nova (§4.3) |
| Outros itens do guia | Sem `casts()`, sem Doctrine DBAL, sem `Authenticatable` próprio, só um limiter `perMinute` (não muda). As migrations do Sanctum já estão no app |
| Teste | `ClosurePartnerIssueDetailTest`: o helper `isNotFoundOrForbidden` passa a aceitar também a resposta 404/403 do harness do Livewire 4 (no Laravel 11 a exceção do `mount` deixou de chegar ao teste) |

| Prova | Resultado |
|---|---|
| Suíte (PHP 8.4) | 2.037 testes: 1.977 ok, 10 pulados, 50 falhas. Fora da baseline só ficaram o `CarbonDiffContractTest` (reescrito, agora passa), o `ClosurePartnerIssueDetailTest` (corrigido) e o `SicodeContractDispatchVisibility`, que só falha na suíte inteira (já conhecido) |
| Navegador, 97 telas | `passo3a` × `ref-3a` (Laravel 10, mesmo dia, mesmo banco): **0 regressões**, 2 que já falhavam (dashboard do despacho, `/engineers`). Contra o `passo2c` de 17/11 apareceram diferenças de contagem de linhas que vêm da data (prazos), não do upgrade: somem no `ref-3a`. Uma 2ª rodada no 11 (`passo3a-r2`) também deu 0 regressões. As diferenças de 1 a 2 linhas que sobram (`to_accompany`, fiscalização, reclamações) variam entre duas rodadas na mesma versão, então são ruído de rodada |

**Ambiente:**
- O Docker desta máquina ficou sem DNS (encaminha para 1.1.1.1/8.8.8.8, bloqueados nesta rede). O `composer` rodou num container da mesma imagem PHP 8.4 com `--network host`.
- A primeira rodada da suíte deu 1.784 falhas "No route to host": a rede do compose de provas pegou 192.168.0.0/20, que colide com a rede da máquina (192.168.0.x). A sub-rede agora fica fixa em `docker-compose.provas.yml` (10.211.110.0/24).

**Deploy do 11 (além do de sempre):** esvaziar a fila, depois `php artisan cache:clear`, `view:clear`, `config:cache`, `route:cache` e `queue:restart` (§4.7). Jobs serializados com Carbon 2 não podem ficar na tabela `jobs`. Conferir o sync SQL Server em QA (§4.6).

#### Passo 3b executado (2026-11-23): Laravel 11.57.1 → 12.73.0

| Item | O que mudou |
|---|---|
| Pacotes | `laravel/framework` → **12.73.0**. Junto, por exigência: `nunomaduro/collision` 8.9 (a 8.5 não aceita o 12), que pede **PHPUnit 11.5** e **Pest 3.8** (antes 10.5 e 2.36); `backpack/basset` 1.3 → 2.0 (a 1.3 não aceita o 12). Atualizei só esses e o que eles arrastam (`composer update <pacotes> -W`): o Livewire ficou em 4.4.8. Vieram ainda o guzzle 7.17, paratest 7.8 e phpdotenv 5.8.1 |
| `backpack/basset` | **Não é usado** (nenhum `@basset` no código). Candidato a remoção na Fase 4 |
| UUIDv7 | `HasUuids` passou a gerar UUIDv7. **`User`, `Company`** e mais 8 models (parceira, delegação, observação, auditoria) usam UUID como chave primária: os ids atuais começam com `a3…` (`Str::orderedUuid()`), e os v7 começariam com `01…`. Todo usuário ou empresa novo apareceria como o mais antigo em qualquer ordenação por id. **Os 10 models passaram a usar `HasVersion4Uuids`**, que gera exatamente o formato de antes. `tests/Feature/Upgrade/Laravel12BehaviorTest.php` confere o formato e barra `HasUuids` direto; o `check-incoming.sh` aponta `HasUuids` que vier da develop |
| Regra `image` | Deixou de aceitar SVG (avatar em `Home/Profile` e fotos em `Admin/Company/Action/Update`). Nenhum SVG gravado (`users.avatar` e `files.path` conferidos). **Fica o comportamento novo**: SVG pode carregar script. O teste registra a decisão |
| Disco `local` | Sem mudança: o `config/filesystems.php` já define `root => storage_path('app')`, então os exports continuam no mesmo lugar |
| Sem impacto | `Concurrency`, `mergeIfMissing`, `DatabaseTokenRepository`, grammar/Blueprint próprios e consultas de schema com nome qualificado: nenhum uso |
| JUnit do Pest 3 | O XML de `--log-junit` pode sair com caractere de controle; quem ler o arquivo precisa limpar antes (`[\x00-\x08\x0b\x0c\x0e-\x1f]`) |

| Prova | Resultado |
|---|---|
| Suíte (PHP 8.4, PHPUnit 11) | 2.055 testes: 2.003 ok, 10 pulados, 42 falhas. Fora da baseline só o `SicodeContractDispatchVisibility`, que só falha na suíte inteira (já conhecido) |
| Navegador, 97 telas | `passo3b` e `passo3b-r2` × `ref-3b` (Laravel 11, mesmo dia, mesmo banco): **0 regressões**; as 2 que já falhavam continuam iguais (dashboard do despacho, `/engineers`). As telas de pagamento deram timeout de 60 s na referência e abriram no 12 (lentidão, não erro). As contagens de linhas das listas de serviço (`/services/{s}` e `to_accompany`) variam até ~15 linhas **entre duas rodadas no próprio 12**, tanto quanto contra o 11: ruído do crawl nessas telas, não mudança de dado (banco parado desde 17/11) |

**Deploy do 12:** o mesmo do 11 (esvaziar a fila, `cache:clear`, `view:clear`, `queue:restart`). Não há migration nem mudança de dado.

#### Passo 3c executado (2026-11-23): Laravel 12.73.0 → 13.43.0

Conferido contra o guia oficial (laravel.com/docs/13.x/upgrade), item por item.

| Item do guia | Situação no SICODE |
|---|---|
| Pacotes | `laravel/framework` **13.43.0**, `laravel/tinker` 3.2, **PHPUnit 12.5**, **Pest 4.7**, `barryvdh/laravel-debugbar` 3.16 → 4.4 (a 3.x não aceita o 13; só dev, não é chamado no código), **Symfony 8.1** (exige **PHP 8.4**: o servidor, em 8.4.27, não pode mais descer de versão). Também brick/math 1.0, paratest 7.20. Livewire, Sanctum e Excel não mudaram. Rotas: 396 (eram 397; o debugbar 4 junta as 2 rotas de assets da versão 3 numa só, as do sistema são as mesmas) |
| CSRF → `PreventRequestForgery` | `App\Http\Middleware\VerifyCsrfToken` passa a herdar de `PreventRequestForgery` (o nome da classe do app não muda: Kernel, `config/sanctum.php` e testes a referenciam). **O que muda:** POST com `Sec-Fetch-Site: same-origin` passa mesmo sem token; qualquer outro continua pela conferência do token, como antes. Não bloqueia nada novo, nem atrás de proxy (o cabeçalho é calculado pelo navegador). `Laravel13BehaviorTest` prova os dois casos com a checagem ligada |
| Cache `serializable_classes` | O framework, sem a chave, desserializa tudo (igual ao 12). Ficou **explícito `null`** no `config/cache.php`, com a lista dos objetos em cache (§4.5). Endurecer (`false` ou lista de classes) é trabalho da Fase 4, depois de trocar esses valores por array/string |
| Sessão `serialization` | Explícito `'php'` no `config/session.php` (`json` derrubaria todas as sessões abertas) |
| Prefixos de cache, Redis e cookie da sessão | Já definidos no config do app (`sicode_cache_`, `REDIS_PREFIX`, `SESSION_COOKIE`): não mudam. Mesmo assim, deixar `CACHE_PREFIX` e `SESSION_COOKIE` fixos no `.env` de QA e produção |
| `upsert` com `uniqueBy` vazio | Varredura de todas as chamadas: o 2º argumento é sempre array literal preenchido (os 3 casos com variável são o `upsert()` privado do `ManualRecordImportService`, não o do Eloquent). Sem impacto; regra nova no `check-incoming.sh` |
| `DELETE … JOIN` com `ORDER BY/LIMIT` | Varredura de novo, já com o código da develop: nenhum caso |
| `Container::call` com classe anulável | Só `UploadEvidence::mount(?FiveNote $five = null, string $type, …)` se encaixaria, e é montado sem `five` pelos formulários de Fiscalização e Pagamento. Conferido no 13: continua recebendo um `FiveNote` vazio, porque o PHP trata o `$five` como obrigatório (vem antes de parâmetros obrigatórios); o componente usa `?->` em tudo |
| PHPUnit 12 | Ignora anotações em docblock: os 3 `/** @dataProvider */` (`OpsServicesActivityListsTest`, `SicodeSpFiscalizationPaymentRulesTest`) viraram `#[DataProvider]`. Regra no `check-incoming.sh` |
| Sem uso no SICODE | `JobAttempted`/`QueueBusy`, `extend` de manager, `array_first/array_last` próprios, nomes de view de paginação, rotas com domínio, `Js::from`, fábricas do `Str`, contratos implementados à mão (Store, Queue, Dispatcher), `new static` no boot de model, assunto do e-mail de senha. Pivot polimórfico: os `morphToMany` não usam pivot próprio (`->using`) |

| Prova | Resultado |
|---|---|
| Suíte (PHP 8.4, PHPUnit 12) | 2.099 testes: 42 falhas, **todas da baseline** (0 novas). O PHPUnit 12 marcou 362 como "deprecated": todos pelo mesmo aviso do PHP 8.4 em `Engineers\Analises\AnaliseDashboard::updateData()` (`string $chartId = null` sem `?`), já obsoleto no servidor hoje. Corrigido para `?string` |
| Navegador, 100 telas | `passo3c-b` × `ref-3c` (Laravel 12, mesmo dia, mesmo banco): **0 regressões e 1 diferença** (o passo "página 2" de `/engineers/notas_d5`, que também falta no `passo3b-m2`, do 12: oscila entre rodadas). Na 1ª rodada (`passo3c`) todas as telas vinham com 1 ou 2 linhas a menos: o crawler contava as linhas das tabelas do **debugbar**, que mudou da 3 para a 4. O `crawl.cjs` agora ignora `.phpdebugbar`, e com isso as listas de serviço pararam de oscilar entre rodadas |

**Deploy do 13:** o mesmo dos anteriores (esvaziar a fila, `cache:clear`, `view:clear`, `config:cache`, `route:cache`, `queue:restart`), mais conferir o sync SQL Server em QA (§4.6) e liberar `/livewire-*` no proxy (Fase 2). O servidor precisa de **PHP 8.4** ou mais novo.

### Fase 4: limpeza

- **Avisos do PHP 8.4 que o PHPUnit 12 passou a mostrar** (não quebram, já existem em produção): parâmetro anulável implícito (`Tipo $x = null` sem `?`) em `View/Components/grafico/{LineChart,MixedChart,multistackbar,pieChart,stackBar}`, `Files/Manager/Fileedit`, `Models/Viability`; parâmetro opcional antes de obrigatório em `Files/Manager/GenericFileUploader::mount` e `Files/Evidence/UploadEvidence::mount`. A suíte marca ~360 testes como "deprecated" por causa deles. `AnaliseDashboard::updateData` já foi corrigido no passo 3c. Listar de novo: `find app -name '*.php' -print0 \| xargs -0 -n1 php -d error_reporting=E_ALL -l 2>&1 \| grep -i deprecated`. Nos dois `mount`, conferir antes que o Livewire continua recebendo o mesmo valor (hoje o container injeta um model vazio quando o parâmetro não é passado).

- Desligar o `legacy_model_binding` aos poucos, migrando as telas para propriedades soltas ou Form Objects.
- Trocar `getXxxProperty` por `#[Computed]` e `$listeners` por `#[On]` quando cada tela for mexida (sem big-bang).
- Atualizar o `CLAUDE.md`: a stack passa a ser Laravel 13 + Livewire 4; a regra "trait sem `$queryString`" é do v2 e deve ser revista; o `wire:model.debounce.500ms` do padrão de listas passa a ser `wire:model.live.debounce.500ms`. Atualizar também `docs/PADRAO_LISTAS_OPERACIONAIS.md` e `docs/PADRAO_DASHBOARDS.md`.

## 6. Estimativa grosseira

| Fase | Esforço (1 dev com IA) | Risco |
|---|---|---|
| 0 Rede de testes | 3–5 dias | — |
| 1 Livewire 2 → 3 | 2–3 semanas + 1 semana em QA | **Alto** (UI inteira) |
| 2 Livewire 3 → 4 | 2–3 dias | Baixo |
| 3 Laravel 10 → 13 | 1–1,5 semana (3 deploys) | Médio (Carbon) |
| 4 Limpeza | contínuo | Baixo |

## 7. O que não fazer

- Não subir Laravel e Livewire no mesmo deploy.
- Não deixar o composer escolher a `maatwebsite/excel` 4: travar em `^3.1`.
- Não sincronizar `config/cache.php` e `config/session.php` com o esqueleto novo sem ler a §4.5.
- Não editar migrations antigas para "consertar" o `->change()`.
- Não migrar o esqueleto (`Kernel` → `bootstrap/app.php`) junto com o upgrade.
- Não considerar uma fase pronta só com teste verde: conferir no navegador, porque o grosso das quebras do Livewire é JS e DOM.
