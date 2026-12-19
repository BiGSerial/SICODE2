# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

### Frontend
```bash
npm run dev        # Vite dev server (hot reload)
npm run build      # Build assets for production
```

### Backend
```bash
php artisan serve                  # Local dev server
php artisan queue:work             # Process async jobs
php artisan queue:restart          # Restart workers after code changes
```

### Linting & Formatting
```bash
./vendor/bin/pint                  # Format all PHP (PSR-12 preset)
./vendor/bin/pint --dirty          # Format only changed files
```

### Tests
```bash
./vendor/bin/pest                  # Run all tests
./vendor/bin/pest tests/Feature/CancellationRequestsTest.php  # Single file
./vendor/bin/pest --filter "test name"  # Single test by name
```

### Deploy (WSL)
```bash
deploy-sicode2 qa fast             # QA deploy rápido (sem DB)
deploy-sicode2 qa fast database    # QA deploy + migrations
deploy-sicode2 prod full           # Produção completo
deploy-sicode2-sftp sp deploy --apply   # Deploy do zero: exatamente o repositório (commit atual); no servidor: .env, composer install, npm run build (scripts/deploy/deploy-sicode2-sftp)
```

### Setup de novo dev
```bash
chmod +x scripts/bootstrap_new_dev.sh
./scripts/bootstrap_new_dev.sh     # Menu interativo; opção 1 para setup base
```
Após subir containers Docker: `http://localhost:8080`

### Testar em worktree do Orca (Docker efêmero)
O container `sicode2-app`/`sicode2-nginx` (porta 8000) monta o checkout da **develop** (`/home/will/code/SICODE2`), não o seu worktree. Ele roda php-fpm **8.4** (imagem `sicode2-orca-app:php84`, a mesma da stack de provas do upgrade, igual ao servidor, sem Octane), definido fora do repositório em `~/.local/share/sicode2-dev/docker-compose.yml`. Para validar código de um worktree, suba a stack própria dele — nunca use `:8000` nem `docker exec sicode2-app` para isso.
```bash
scripts/orca-worktree-setup.sh      # sobe a stack, imprime a URL (localhost:81xx); 1ª vez leva alguns minutos
scripts/orca-worktree-teardown.sh   # derruba só este worktree (--purge apaga o .env.orca)
```
- Comandos dentro da stack: `DC="docker compose -f docker-compose.orca.yml --env-file .env.orca"`, depois `$DC exec -T app php artisan ...` e `$DC exec -T -e HOME=/tmp app php artisan tinker` (o `HOME=/tmp` é necessário).
- Browser do Orca: `orca-ide tab create --url http://localhost:<porta>`. O login de `localhost` é compartilhado entre portas.
- O setup grava `APP_URL`/`ASSET_URL` com a porta da stack e roda `npm run build` a cada execução (`ORCA_BUILD_ASSETS=0` pula). O banco é o MariaDB compartilhado do host: migrations não rodam sozinhas.
- Ao terminar a validação, rode o teardown.

---

## Arquitetura

### Stack
- **Backend:** **Laravel 13**, PHP 8.4 (servidor; o Laravel 13/Symfony 8 exigem 8.4 ou mais novo), **Livewire 4** (histórico do upgrade: `docs/upgrade/LARAVEL13_LIVEWIRE4.md`). Model com UUID na chave usa `HasVersion4Uuids` (nunca `HasUuids`, que gera UUIDv7 e ordena os ids novos antes dos antigos). Teste com data provider usa o atributo `#[DataProvider('…')]` (o PHPUnit 12 ignora `/** @dataProvider */`). Cache só com array/escalar em código novo (o `serializable_classes` ainda está `null` por causa de objetos antigos em cache). A API de eventos do Livewire 2 (`emit*`, `dispatchBrowserEvent`, `Livewire.emit`, hooks `message.processed`) ainda funciona por compatibilidade (`LivewireV2CompatServiceProvider` e `resources/js/livewire/v2-compat.js`), mas código novo usa a atual: `$this->dispatch()`, `$dispatch('evento', [args])` no Blade, `Livewire.dispatch`, `Livewire.interceptMessage` (o hook `commit` é legado). Endereços do Livewire são `/livewire-{hash}/…` (nada de `/livewire/` fixo). Em teste, registro de outro dono é `->call(...)->assertNotFound()`, não `expectException`. Toda view de componente tem **um** elemento raiz, fora de `@if`.
- **Frontend:** Vue 3.5, Bootstrap 5.3, **Vite 8** (Rolldown; laravel-vite-plugin 3, Node 20.19+ ou 22.12+ no build do servidor), SASS 1.x (o 2.x tira o `@import`, ainda usado no SCSS)
- **Bancos:** MySQL (primário) + 2 conexões SQL Server (sincronização externa)
- **Cache:** **Redis no servidor** (cliente `phpredis`, `CACHE_DRIVER=redis`; o `config/cache.php` lê `CACHE_DRIVER`, não o `CACHE_STORE` do Laravel 11+). Local e Orca rodam `file`, os testes `array`. Regras em "Tecnologia atual e desempenho".
- **Fila:** driver `database`; jobs assíncronos para exports e sync
- **Sem Octane** (removido no upgrade; produção é php-fpm). Não reintroduzir pacote nem config de Octane.

### Versão do PHP
O **servidor roda PHP 8.4.27**. O `:8000` da develop roda 8.4 como o servidor; as stacks Orca rodam 8.5 por padrão (`ORCA_PHP_VERSION=8.4` no `.env.orca` iguala), então teste verde no Orca não prova compatibilidade. Programe para 8.4 e só use recursos do 8.5 quando a versão do servidor mudar. Query string em componente Livewire é `#[Url]` na propriedade; o `$queryString` antigo não entra em código novo (em trait nunca declare a propriedade `$queryString`).

### Tecnologia atual e desempenho (obrigatório)
Produção roda **Laravel 13, Livewire 4, PHP 8.4, Pest 4/PHPUnit 12, Carbon 3 e Redis (cache)**. Todo código novo ou alterado usa **o que há de mais moderno nessas versões** e escolhe sempre o caminho **mais performático**; a forma antiga só fica no trecho que ninguém tocou, e trecho tocado vem para o padrão atual na mesma entrega. Antes de usar um recurso, confirme no `vendor/` que ele existe na versão instalada (nunca API de memória ou de versão futura). Recurso novo de alguma dessas versões que o projeto ainda não usa: use, e acrescente aqui.
- **PHP 8.4:** enum (com método) em vez de constante solta, `readonly` (propriedade e classe), promoção no construtor, `match`, argumentos nomeados, callable de primeira classe (`$this->metodo(...)`), `new Classe()->metodo()` sem parênteses extras, `array_find`/`array_any`/`array_all`, `#[\Override]`, property hooks e visibilidade assimétrica (`public private(set)`) quando deixam o código mais simples. Nada do 8.5 (`|>`, `clone with` etc.). Exceção: o módulo Azure Blob fica em sintaxe 8.2 (ver Storage).
- **Laravel 13:** atributos em vez de propriedade ou registro à mão. Em model: `#[Table]`, `#[Fillable]`, `#[Hidden]`, `#[Appends]`, `#[ObservedBy]`, `#[ScopedBy]`, `#[UseFactory]`, `#[UsePolicy]`, `#[CollectedBy]`, e `#[Scope]` no método em vez de `scopeX()`; casts no método `casts(): array`, com enum. Em job: `#[Tries]`, `#[Timeout]`, `#[Backoff]`, `#[UniqueFor]`, `#[Queue]`, `#[WithoutRelations]`, `#[DeleteWhenMissingModels]`. Injeção pelo container: `#[Config('…')]`, `#[CurrentUser]`, `#[Cache('…')]`, `#[DB]`, `#[Singleton]`/`#[Scoped]`/`#[Bind]`. `defer(fn () => …)` para trabalho que pode rodar depois da resposta e não precisa de fila (log, contagem, aquecer cache). `Context::add()` para o que deve acompanhar log e job. Validação de enum com `Rule::enum()`.
- **Livewire 4:** atributos em vez de array mágico: `#[Url]` (não `$queryString`), `#[On]` (não `$listeners`), `#[Validate]`, `#[Locked]` em id e estado que o usuário não pode trocar, `#[Computed]` para dado derivado (com `persist: true` ou `cache: true, seconds: …` quando é caro e estável), `#[Renderless]` em ação que não muda a tela, `#[Async]` em ação que não precisa segurar a tela, `#[Lazy]`/`#[Defer]` em bloco pesado que pode chegar depois do resto, `#[Isolate]`, `#[Js]`, `#[Title]`/`#[Layout]`. Formulário grande vira Form Object (`Livewire\Form`). Trecho que atualiza sozinho (contador, cartão, painel) vai em `@island … @endisland`, para não renderizar a tela inteira. `wire:model` sem modificador (é o antigo `.defer`); `.live.debounce.500ms` ou `.blur` só quando precisa ir ao servidor; `wire:loading`, `wire:intersect`, `wire:show`/`wire:text` no lugar de JS próprio. Eventos só pela API atual (`$this->dispatch()`); a compatibilidade com o v2 é só para o legado.
- **Redis (cache):** sempre pela fachada `Cache` (nunca `Redis::` direto, que quebra local, Orca e testes) e sempre com TTL. Leitura cara que pode ficar um pouco velha: `Cache::flexible($chave, [frescor, validade], fn …)` (stale-while-revalidate nativo; o `Wall\Support\CacheLockTrait` é anterior e não deve ser copiado). Várias chaves de uma vez: `Cache::many()`/`putMany()` (um ida e volta), nunca `get` em laço. Mesmo valor lido várias vezes na requisição: `Cache::memo()->…`. Exclusão mútua entre workers ou usuários: `Cache::lock()` / `Cache::withoutOverlapping()`; limite de tentativas: `RateLimiter`. Chave com prefixo de módulo (`modulo:entidade:id`); invalide por chave conhecida ou por versão na chave (`…:v{n}`), nunca varrendo chaves (`KEYS`/`SCAN`). Sem `Cache::tags()` nem `#[Computed(tags: …)]`: o driver `file` local não tem tags. Valor guardado é array ou escalar, pequeno (ver `serializable_classes` na Stack).
- **Banco:** a consulta faz o trabalho, não o PHP. Só as colunas usadas (`select`), relações com `with()` depois da paginação, `withCount`/`withExists`/`withSum` em vez de contar em laço, `exists()` em vez de `count() > 0`, `chunkById`/`lazyById` em lote grande, `insert`/`upsert` em lote em vez de `save()` em laço, índice em migration para coluna nova de filtro, junção ou ordenação. Consulta nova de lista ou painel é medida (`DB::listen`/debugbar) antes de dar como pronta.
- **Frontend:** o Alpine do Livewire 4 já vem no bundle (não importar outro); JS em módulo do Vite carregado só onde a tela usa; nada de biblioteca nova sem checar se o que já existe resolve.

### Datas: diffIn do Carbon (padrão para o upgrade Laravel 13)
Toda chamada `diffIn*()` em `app/` e nas views tem o 2º argumento explícito e `(int)`: `(int) $a->diffInDays($b, true)` (absoluto) ou `(int) $a->diffInDays($b, false)` (com sinal). Sem isso o Carbon 3 devolve valor negativo e fracionado sem erro nenhum. Com nullsafe, teste o null antes (`$x ? (int) $x->diffInDays(now(), true) : null`), porque `(int) null` vira 0. O teste `tests/Unit/Upgrade/CarbonDiffUsageTest.php` barra o que estiver fora do padrão, e `php scripts/upgrade/carbon-diffin-explicit.php --write <arquivo>` corrige. Ver `docs/upgrade/LARAVEL13_LIVEWIRE4.md` §4.1.

### Camadas principais

**Livewire (`app/Http/Livewire/`)** — ~457 componentes reativos que constituem a maior parte da UI. Cada componente é uma classe PHP com state público e uma view Blade correspondente. É o padrão principal para interatividade.

**Services (`app/Services/`)** — lógica de negócio por domínio. Subdivisões relevantes:
- `Wall/` — sistema de monitoramento em tela cheia (Wall V2); ver `docs/WALL_V2_Documentacao_Tecnica.md`
- `HiringStatus/Rules/` — padrão Strategy para status de contratação
- `Reports/` — lógica de exportações Excel/PDF

**Jobs (`app/Jobs/`)** — processamento assíncrono; padrão obrigatório para exportações Excel pesadas que notificam o usuário via `SystemNotification` ao concluir.

**Repositories (`app/Repositories/`)** — abstração de query para dados de produção (`PublishRepository`, `SupervisionRepository`, `SurveyRepository`).

**Models (`app/Models/`)** — 93 models Eloquent. Hierarquia organizacional gerenciada pela tabela `user_closure` via `HierarchyService`.

### Controle de acesso
RBAC baseado em hierarquia. Permissões verificadas via `can:gate_name` (middleware) ou `auth()->user()->can('gate_name')` (Blade/código). A tabela `user_closure` define a árvore organizacional usada pelo `HierarchyService`.

#### Área ou atividade nova: acesso só pelo perfil (obrigatório)
Antes de criar ou migrar área, módulo ou atividade, leia `docs/PADRAO_ACESSO.md`. Em resumo:
- **Só entra quem tem a autorização no perfil de acesso**: a atividade em "Atividades liberadas" (`service_users`, Executar ou Despachar), a permissão do portal (`PartnerPermissionCatalog`) ou uma chave própria da área. Sem ela: 403 e a área **não aparece** no topo, no menu lateral, na busca nem nos tutoriais.
- Superadm entra sem o vínculo (regra do `CheckServiceOrDispatchPermission`). `admin`, `management`, `responsible` e `engineer` **não dão entrada**: só refinam o que se faz dentro. Parceira nunca entra em área interna.
- Regra num lugar só (`<Area>Roles`) e gates `<area>.view`/`<area>.manage` no `AuthServiceProvider`; o mesmo gate na rota, no `mount` e em cada ação do Livewire, no `can` do `TopbarNav`/`<Area>Nav`, no `handle()` de Jobs e no recorte de dados. Flag do módulo (`SicodeRules`) fica dentro do gate.
- Teste `*AccessTest` com: sem autorização nega (rota, componente, menus); com autorização libera; superadm entra; admin/gestão/responsável/engenheiro sem autorização negados; parceira negada; flag desligada nega a todos.

### Sistema de notificações
Sempre usar `UserNotificationData` em código novo (ver `docs/Notificacoes.md`):
```php
$user->notify(new SystemNotification(
    new UserNotificationData(title: '...', message: '...', status: 'success')
));
```
Não usar o construtor legado com 5 parâmetros soltos.

### Códigos de erro (sem erro genérico)
Toda mensagem de erro ao usuário tem código `D{UF}-NNN` (`DSP-` em SP, `DES-` em ES), definido em `App\Support\Errors\ErrorCode` e documentado em `docs/ERROS.md` (leia antes de criar erro novo).
- Regra de negócio: exceção que estende `CodedException`, lançada com `::of(ErrorCode::X, 'msg')`; a tela mostra `$e->userMessage()`.
- `catch (\Throwable)` em tela nunca mostra texto genérico: usa `UnexpectedError::report($e, ErrorCode::…Unexpected, $contexto)` (código + referência no log).
- Código novo entra no enum e na tabela do `docs/ERROS.md` (teste confere); número publicado não muda de significado.
- Tela antiga com texto próprio no `catch`: cole `UnexpectedError::suffix($e, ErrorCode::…Unexpected, $ctx)` no fim do texto. Nunca exiba `$e->getMessage()` cru nem use `dd()` em `catch` (há teste que barra).
- Toda mensagem sai com o id único `DES-307-261210143205-K3XQ` (código + momento + sufixo), gravado numa linha do log (`ErrorRef`); o suporte faz `grep` pelo id.
- Alerta de erro no padrão SweetAlert2 (`resources/js/ops/error-alert.js`, `_alert.scss`): telas antigas entram sozinhas quando o texto traz o id; código novo usa o trait `ShowsErrorAlert` (`$this->errorAlert($e, 'Título', ErrorCode::…Unexpected)`). Não monte HTML de erro à mão no `swal`.
- Inventário do que ainda falta: `python3 scripts/errors/levantamento.py` regera `docs/ERROS_LEVANTAMENTO.md`.

### Armazenamento de arquivos (Storage)
Toda operação física de storage (gravação, leitura, download/stream, delete, move, URL/preview) é centralizada em `app/Services/Files/`, para funcionar igualmente em disco local, Azure Blob e S3:
- `FileStorageService` — camada base física; opera sobre um model (`File`, ou uma instância transitória `new File(['path' => ..., 'disk' => ...])` para arquivos fora da tabela `files`). Métodos: `exists`, `get`, `stream`, `download`, `delete`, `move`, `mimeType`, `putUploadedAs`, `temporaryLocalCopy` (copia o conteúdo para um arquivo local temporário quando uma lib externa exige caminho físico, ex. `ZipArchive::addFile`; o chamador remove o temporário depois).
- `StorageContextResolver` — resolve disco e contexto SP/ES para novos arquivos (prefixos `sp/...` / `es/...`). Nunca hardcode esse prefixo em componentes.
- Azure Blob: driver próprio `azure-blob` (REST, sem SDK) em `app/Services/Files/Azure/`; autenticação explícita por `AZURE_STORAGE_AUTH_MODE` (`shared_key` | `service_principal_certificate` | `managed_identity`, sem fallback entre modos); `url()`/`temporaryUrl()` em modo `proxy` (rota autenticada `files.blob`) ou `sas`. Arquivos antigos (`disk` local/public) são lidos do Blob pelos apelidos `SICODE_STORAGE_ALIAS_*` do `FileStorageService` (`diskName()` traduz o nome do banco, `disk()` recebe o nome real); com `SICODE_STORAGE_LOCAL_FALLBACK=false` documento nunca vai para o disco local. `AZURE_STORAGE_READ_ONLY=true` = só leitura no Blob (upload novo fica no servidor); container `-es`/`-sp` só abre na própria região. Na fase híbrida a cópia do servidor mais nova que o blob vence; quem procura arquivo usa `FileStorageService::location()` (`[disco, caminho, origem]`), nunca `diskName()` + `exists()`. Teste sem Azurite: `Tests\Unit\Files\FakeAzureBlob`. Azure fora: upload espera em `azure-pending` (`PendingUploads`, envio pelo `sicode:storage-sync`); na renderização use `available()` (null = não deu para saber), nunca `exists()`. Arquivo na tela sai por `respond()` (`FileResponder`: fluxo + Range), nunca `response($storage->get())`. O módulo fica em sintaxe PHP 8.2. Configuração, RBAC, diagnóstico (`php artisan sicode:storage-probe`) e o que falta migrar: `docs/storage/AZURE_BLOB.md` e `docs/storage/IMPLANTACAO_AZURE_BLOB.md`.
- Services de domínio usam os dois acima e cuidam de banco/modelo: `FileUploadService` (tabela `files`), `EvidenceFileService` (`EvidenceFile`, usado por protestos/cancelamentos), `App\Services\Legal\LegalDemandUploadService` (`legal_demand_files`).

#### Regras obrigatórias
- Livewire components e Controllers **nunca** chamam `Storage::store/storeAs/delete/url/exists/download/path`, `storage_path()` ou assumem caminho físico local (`file_exists`, `ZipArchive::addFile($fullPath)`) para um arquivo gerenciado (anexo, foto, evidência, documento jurídico, revisão histórica). Chame o service de domínio, que delega ao `FileStorageService`.
- Compatibilidade legada é obrigatória: registros antigos com `disk = null` continuam resolvendo para o disco `public` (`$file->disk ?? 'public'`). Não reescreva caminhos antigos numa migration só para "padronizar".
- Exceção: exportações/relatórios em `app/Jobs/*Export*` (ou comandos equivalentes) geram output do sistema, não upload de usuário — usar `Storage::disk('local')` ali é aceitável e não deve ser migrado para os services de arquivo.
- Antes de criar um novo fluxo de upload (avatar, logo, planilha temporária, etc.), avalie se o arquivo deve virar um registro `File`/`EvidenceFile`/`LegalDemandFile` ou se é um caso à parte (ex.: coluna string simples tipo `users.avatar`/`companies.logo`) — nesse caso, ainda assim delegue a operação física ao `FileStorageService` (via model transitório) em vez de chamar `Storage::` direto no componente.
- Ao adicionar/mexer em fluxo de arquivo, rode busca por `Storage::`, `storeAs(`, `storage_path(` no arquivo tocado antes de considerar terminado.

### Qualquer tela: comece por `docs/PADRAO_TELAS.md`
Guia único e **obrigatório** antes de criar ou mudar tela, botão, ícone, cor, filtro, lista, modal, aviso ou tutorial. Em resumo:
- **Um assunto, uma tela.** Procure antes (Ctrl+K, `docs/BUSCA_LEVANTAMENTO.md`). Dado que pertence a um cadastro é seção dele (contrato fica na empresa); outra visão do mesmo dado é filtro ou cartão. Ao juntar telas, apague a antiga e deixe a rota redirecionando.
- Lista em `ops-table-wrap` + `colgroup` em px (em `table-responsive` o cabeçalho não fixa); modal só `<x-ops.modal>` aberto por estado (nunca `data-bs-toggle="modal"`, `showModal`/`hideModal` ou modal sobre modal), com `<x-ops.modal-tabs>` quando há vários assuntos; selo só `<x-ops.badge tone>`; ícone só `ri-*` que exista na versão instalada; cor só em token; confirmação por `data-confirm` ou modal.
- **Arquivos (modal e página):** mostrar só com `<x-ops.files>` (imagem e PDF com miniatura, demais em lista que não distorce; imagem abre no carrossel do sistema, que fecha só ele e nunca o modal); enviar só com `<x-ops.dropzone>` (arrastar e soltar, barra de carregamento, remover antes de salvar). Ver §9.
- **Encerramento (passo a passo):** todo formulário que encerra atividade mostra "Para encerrar" (`HasFinishSteps` + `<x-ops.finish-steps>` e rodapé fixo `<x-ops.finish-bar>`), com as mesmas condições do botão, na ordem da tela (`finishScreenOrder()`), layout da Pré-análise (`.ops-finish-form`) e tutorial `TourRegistry::finishTour`. Ver §9.1.
- `tests/Unit/Screens/ScreenPatternGuardTest.php` barra desvio novo. `legacy_baseline.php` (telas antigas) só pode diminuir: mexeu na tela, migre o que tocou e rode `UPDATE_SCREEN_BASELINE=1 ./vendor/bin/pest tests/Unit/Screens`.

### Telas analíticas (dashboards e relatórios gerenciais)
**A Home ("Meu painel") é a referência**, junto com a versão da gerência (Serviços → Relatórios → Painel da equipe) e o Dashboard de atividade (`docs/dashboards/DASHBOARD_ATIVIDADE.md`, Despacho → Dashboard). Antes de criar ou mexer em qualquer tela analítica, leia `docs/PADRAO_DASHBOARDS.md` (camadas, anatomia da tela, gráficos, desempenho, Excel e checklist de PR). Em resumo, é obrigatório:
- Camadas separadas: componente Livewire só com filtros; dados em `*Analytics` (tela e Excel leem o mesmo); configuração de gráficos em `*Charts`; JS e SCSS compartilhados (`.closure-dash`, `my-panel.js`). Sem CSS/JS inline e sem CSS próprio por tela.
- Layout: hero → filtros na URL → estado vazio → seções `mp-section-title` com `<x-home.hero-card>`, painéis e `<x-home.bar-list>`. Cartões da mesma linha com a mesma coluna e `h-100`; uma tabela por bloco com `colgroup`; ações como botão.
- Gráficos pelo contrato `data-my-panel-chart` (in-place, aviso de vazio por cima). **Não usar `<x-grafico.apex>` em tela nova.**
- **Respiro:** texto nunca fica colado na borda de card, painel ou tabela. Conteúdo solto dentro de `.mp-panel` (ex.: `<x-home.bar-list>`) vai em `<div class="mp-panel-body">`; tabelas usam `.mp-table` (primeira/última coluna já respeitam `--mp-edge`). Vale para qualquer tela nova ou alterada, não só dashboards.
- Toda tela exporta Excel por Job (`Controle Exportacao`), textos e status em PT-BR, regras de cálculo documentadas e conferência no navegador antes de dar como pronta.

### Listas operacionais (telas onde se trabalha em cima de linhas)
**A Lista para Pagamento do Despacho é a referência** (`Dispatchs\Payment\Main`); a variante de controle é `Dispatchs\Payment\Stack`. Antes de criar ou mexer em qualquer lista de despacho, serviço ou controle, leia `docs/PADRAO_LISTAS_OPERACIONAIS.md` (anatomia, tabelas de cor, filtros, modais §11, tokens §12, datas §13, situação da migração §14). Em resumo, é obrigatório:
- Wrapper `closure-dash my-panel ops-list` (controle: `ops-control`); hero → ferramentas (busca, tipo, atalhos, filtros, chips) → painel com a tabela → `<x-ops.pager>`; carregamento com `<x-ops.skeleton>`. Sem `<style>`/`<script>` na view.
- **CSS centralizado:** toda cor/degradê/sombra em `resources/sass/ops/_tokens.scss` (`--ops-*`); `_ops.scss` e `_modal.scss` só usam `var()`. Nada de `#hex`, `rgb()` ou `style=` de cor/cursor em view (há teste que barra).
- Filtros só pelo trait `WithListFilters` (via `WithNoteListFilters` para Notas/OVs) + `<x-ops.filters>` (na URL, cascata genérica, uma chamada ao fechar o menu). **Não usar `@livewire('components.filter.filter')` em tela nova ou alterada.**
- Selo, data, valor e nota só por `<x-ops.badge>`, `<x-ops.date>`, `<x-ops.money>`, `<x-ops.note>`; ausência é "—". Data com prazo é selo (`Deadline`), nunca célula colorida. D5 e RI = número da nota dentro do selo (azul 1º ciclo, verde 2º, cinza despachada). Cor de linha só por `RowState` (lista operacional); o controle só pinta prioridade e a finalizada que aguarda o SAP (`ControlSapWaiting`: verde até 24 h, vermelha depois). Atalhos "SAP pendente"/"Não atribuídos" pela cor da linha (`WithRowStateShortcuts`), nunca por SQL paralelo.
- Busca com `wire:model.live.debounce.500ms` (Livewire 3/4: `wire:model` sem modificador é o antigo `.defer`); avaliação cara por linha em memo por requisição; relações carregadas após a paginação; nenhum subcomponente Livewire por linha.
- Modais no padrão `.ops-modal` (cabeçalho em degradê, rodapé branco, uma raiz por componente Livewire).
- Ação de linha é botão com verbo (operacional) ou menu "⋮" (controle); ação em lote na `<x-ops.selection-bar>`. Conferir no navegador antes de dar como pronta. Accompany ainda não segue o padrão (a definir).

### Catálogos (categorias, subcategorias e motivos)
Todo cadastro de categoria/motivo que o admin mantém vive em **uma tela só** (Administração → Catálogos → Categorias e motivos, `Admin\Catalog\Manager`), descrito em `App\Support\Catalog\CatalogRegistry` e servido por `CatalogService`. Antes de criar tela de cadastro de categoria/motivo/tipo, leia `docs/admin/CATALOGOS.md`: catálogo novo é uma entrada no registro (sem tela, sem CSS). Não criar CRUD de categoria à mão; não ligar reordenação onde o consumidor ordena por nome. **Conclusões das atividades** também são catálogo: na view use `<x-conclusion-options list="…">`, nunca `<option>` à mão.

### Menu superior (topbar)
Definição única em `App\Support\Menu\TopbarNav` (ordem do fluxo: Atividades · Ocorrências · Engenharia · Responsável · Jurídico · Consultas · Relatórios · Administração), renderizada por `<x-menu.dynamic-dropdown>` em `resources/views/layouts/menu_itens.blade.php` (só um `@foreach`). Estilo em `resources/sass/nav/_topbar.scss`, comportamento em `resources/js/nav/topbar.js`; nada de `<style>`/`<script>` no menu. Contadores só pelo `TopbarCounts` (`count => 'chave'`), nunca um componente Livewire por item. Cada assunto mora em um menu só. Ver `docs/MenuSuperior.md`.

### Menu lateral (padrão obrigatório)
Todo menu lateral, em qualquer área, segue `docs/PADRAO_MENU_LATERAL.md` (leia antes de criar ou mexer em menu). Em resumo, é obrigatório:
- Uma única definição por área, `App\Support\Menu\<Area>Nav extends SidebarNav` (módulos → grupos → itens, com ícone `ri-*`, `match` de rotas e `counts`). O menu lateral **e** o dropdown do topo leem dela; nunca duas listas.
- Markup só pelo componente `<x-nav.sidebar :nav="<Area>Nav::class" :route="$route" label="…" />`; o Livewire `<Area>\Menu` é fino (só entrega a rota). Proibido HTML de sidebar à mão, `onlySection`, listas de rotas em componente, CSS/JS inline ou estilo de menu por tela (estilo em `resources/sass/nav/_sidebar.scss`, comportamento em `resources/js/nav/sidebar.js`).
- Grupos são dropdowns com cabeçalho de **cor própria** (azul), distinto dos itens. Todos os itens do módulo ficam visíveis; textos em PT-BR; item ativo pela rota.
- Já no padrão: Engenharia (`EngineerNav`, referência), Responsável (`ResponsibleNav`) e as atividades de despacho (`DispatchNav`) e de serviço (`ServiceNav`, com `service` + `variant` no contexto) Reclamações (`ProtestNav`, com `variant`) e Administração (`AdminNav`; o topo sai de `AdminNav::topNodes()`). Os `menu.blade.php` de atividade são só uma chamada ao componente; não escreva HTML de sidebar neles.
- Menu novo ou migrado precisa de testes (`locate()`, rotas existentes, item ativo; o teste genérico varre todo `*Nav`) e de conferência no navegador.

### Tutorial obrigatório em recurso novo (tour)
**Todo recurso novo (tela, botão, mudança de rotina) sai com tutorial**; sem ele não está pronto. É uma entrada no `App\Support\Tours\TourRegistry` e `data-tour="…"` nos elementos (menu lateral já tem `nav.<chave>`). Se houver lista, formulário ou encerramento, crie a simulação em `resources/views/tours/<chave>.blade.php`: registro de exemplo e formulário fictícios, só HTML, **nunca gravados no banco** nem copiados de dado real. Recurso novo dentro de modal também: `<x-ops.modal tour="nome">` + `modal: 'nome'` no registro, e o tutorial abre com o modal. O "?" do topo lista os tutoriais da tela. Textos claros e objetivos, com a restrição de cada passo em `rule` (obrigatório, quem pode, prazo, limite), conferida no código. Sem JS por tela. **Toda modificação em tela, modal ou fluxo exige rever o tutorial dela** (passos, textos e simulação) na mesma entrega; se mudou o que o usuário faz, suba a `version`. Leia `docs/TOURS.md` antes.

### Busca de telas (Ctrl+K): obrigatória em tela ou função nova
Toda tela e toda funcionalidade nova entra na busca na mesma entrega: frase e apelidos em `App\Support\Search\ScreenCatalog` (`SCREENS` = item de menu, `EXTRA` = tela fora do menu, `ACTIONS` = o que se faz dentro da tela, `OUT` = página que não é destino, com o motivo). O acesso sai do menu e do middleware da rota (`ScreenIndex`); nunca crie lista de telas à parte. Há teste que barra item de menu sem frase e página sem entrada. Depois rode `php artisan screens:inventory` (regera `docs/BUSCA_LEVANTAMENTO.md`). Leia `docs/BUSCA_DE_TELAS.md`.

### Aviso diário de pendências
Janela que abre em qualquer tela com o que venceu ou está vencendo com a pessoa, até ela confirmar (`App\Services\PendingAlert`). **Atividade ou módulo que passe a ter prazo entra como fonte** no `PendingAlertService`, lendo o prazo da regra dona dele; nunca calcule prazo no aviso. Leia `docs/AVISO_DE_PENDENCIAS.md`.

### Wall V2 (monitoramento em tela cheia)
Arquitetura em camadas dentro de `app/Services/Wall/`:
- `WallDataOrchestrator` — ponto de entrada único para todas as telas
- `Context/ScreenContextResolver` — resolve o tipo de tela (`production_services` vs `fixed_chart`)
- `Screen/ProductionScreenDataService` — telas dinâmicas com cache de 45 s por item
- `Fixed/*DashboardDataService` — telas fixas (ADS, Project Review, Reclamações)
- `Support/CacheLockTrait` — stale-while-revalidate com lock distribuído

#### Padrão obrigatório para gráficos (Chart.js)
- Nunca substituir `chart.data.datasets` por um novo array (`chart.data.datasets = ...`).
- Sempre atualizar datasets in-place (ex.: `Object.assign` por índice, `push` para novos, `splice` para remover excedentes).
- Em estado "sem dados", mostrar overlay/estado vazio sem limpar datasets do chart.
- Não chamar update com `labels=[]` e `datasets=[]` apenas para "limpar visual"; preserve o último estado por baixo do overlay.
- Aplicar esse padrão em qualquer gráfico novo ou manutenção (incluindo dashboards fixos ADS/Project Review/Reclamações).

### Encerramento — caixas de pendência, RI e padrão de UI
Antes de mexer em pendências entre áreas, RI (Retorno Interno) ou em qualquer tela do Encerramento, leia `docs/encerramento/CAIXAS_PENDENCIAS_E_RI_CHECKLIST.md` (regras de migration, contrato do RI, fases e log de andamento — atualize-o a cada sessão) e `docs/encerramento/PADRAO_UI_ENCERRAMENTO.md` (tokens, componentes `<x-closure.*>`, JS e formulários centralizados; não criar CSS/JS inline novo).

### Regras por região (SP × ES)
Cada região é um deployment/banco próprio (`SICODE_RULESET`). Antes de mexer em **prazo, data, feriado, lista de despacho, formulário do informe ou conclusões de análise**, leia `docs/REGRAS_POR_REGIAO_SP_ES.md` (prazos lado a lado, mapa por serviço, UF do feriado, armadilhas e checklist). Leia a regra sempre por `SicodeRules`, nunca direto de `config('sicode.rules…')`; `system_settings` sobrescreve o `config/sicode.php`. Achou regra regional nova? Acrescente ao documento.

### Barras de rolagem (regra de layout)
Toda barra de rolagem é **fina e complementa o layout onde está**: nunca a barra padrão larga, com setas. A regra global é `resources/sass/_scrollbars.scss` (fina, sem setas, verde-petróleo sobre fundo claro; Chrome/Edge por `::-webkit-scrollbar`, Firefox por `scrollbar-width: thin`). Área com fundo próprio (menu lateral escuro, topo) só troca a cor com `scrollbar-color` no SCSS dela, mantendo `scrollbar-width: thin`. Proibido `<style>` de scrollbar em view, barra mais grossa ou com setas.

### Retorno Interno (RI) — módulo único
Todo RI do sistema passa pelo módulo `app/Services/InternalReturn/` (plano, decisões e fases em `docs/ri/PLANO_RI.md`; leia antes de mexer em RI, `Reclaim` ou produção `d5`). Fora do módulo, **gravar** RI só por `Contracts\InternalReturns` e **ler** só por `Contracts\InternalReturnQuery`; cada origem reage pelo seu `Contracts\InternalReturnOrigin`, no módulo dela, e é registrada em `config/internal_returns.php`. O `ArchitectureGuardTest` barra código novo que toque em `Reclaim`/`reclaims`/`'d5' => true`; a lista de exceções legadas (`tests/Unit/InternalReturn/legacy_baseline.php`) só pode diminuir.

### Pint (formatação)
Preset PSR-12 com regras adicionais: `=` e `=>` alinhados por coluna, imports agrupados, trailing comma obrigatória em multiline. Executar `./vendor/bin/pint --dirty` antes de commitar.
