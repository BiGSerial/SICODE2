# Deploy do upgrade (Laravel 13 + Livewire 4)

O deploy de hoje (`/home/will/bin/deploy-sicode2`, WinSCP/SFTP para `edpbr1204.edp.pt`) **derrubaria a produção** se fosse usado com a versão nova. A versão para o upgrade fica versionada nesta branch: `scripts/deploy/deploy-sicode2`. O script do `/home/will/bin` continua como está até o merge.

## Por que o deploy de hoje não serve

| Hoje | Problema com a versão nova |
|---|---|
| Exclui `vendor/` e não roda `composer` | O código novo espera outro Livewire/Laravel e o `vendor/` do servidor continua o antigo: todas as telas quebram. O servidor **não tem acesso ao GitHub**, então `composer install` lá não é confiável. |
| `synchronize remote` sem `-delete` | Arquivo apagado no repo fica no servidor. O `config/octane.php` antigo, com o vendor novo (sem Octane), dá **500 em todas as telas**. Isso aconteceu na stack de provas em 2026-11-17. |
| `fast` só manda `app`, `resources`, `routes` | O upgrade muda `composer.json/lock`, `config/`, `bootstrap/` e `public/build`. |
| Nenhum comando no servidor | A versão nova precisa de `package:discover`, limpeza de caches (objetos serializados com o Carbon 2), `queue:restart` e, quando houver, `migrate`. |

## Perfil `upgrade`

```bash
scripts/deploy/deploy-sicode2 qa upgrade database --dry   # gera e confere o pacote, sem enviar
scripts/deploy/deploy-sicode2 qa upgrade database         # envia para QA
ALLOW_UPGRADE_PROD=1 scripts/deploy/deploy-sicode2 prod upgrade database   # só depois de validado em QA
```

1. **Recusa** se houver código não commitado: o pacote sai do commit (`git archive HEAD`), não da pasta de trabalho.
2. **`vendor/` de produção** (`composer install --no-dev --optimize-autoloader`), gerado no container **PHP 8.4**, a mesma versão do servidor. Usa `--no-blocking` porque o Laravel 10 tem alertas sem correção; ver o §5 do `LARAVEL13_LIVEWIRE4.md`.
3. **Boot de verdade** do Laravel na cópia limpa (`package:discover` + leitura de config). Se faltar pacote para algum config, como aconteceu com o Octane, **nada é enviado**.
4. **Assets** (`npm ci && npm run build`) na mesma cópia.
5. **Envio** de tudo, inclusive `vendor/` e `public/build`. Ficam fora `.env`, `storage/`, `tests/` e `node_modules/`.
6. **Remoção** no servidor dos arquivos listados em `scripts/deploy/removidos.txt`.
7. **Comandos para rodar à mão por SSH**, impressos no fim, nesta ordem:

```bash
php artisan down --retry=60
php artisan queue:restart          # espere a fila esvaziar: jobs serializados da versão antiga
rm -f bootstrap/cache/packages.php bootstrap/cache/services.php bootstrap/cache/config.php
php artisan package:discover
php artisan migrate --force        # só com "database"
php artisan optimize:clear
php artisan cache:clear            # Carbon/models da versão antiga guardados no cache
php artisan view:cache
php artisan up
php artisan about --only=environment
```

`fast` e `full` continuam iguais aos de hoje, para deploys que não trocam versão.

## Regra para cada passo do upgrade

- Todo arquivo **apagado** no repo durante o upgrade entra em `scripts/deploy/removidos.txt` no mesmo commit.
- Passo que muda `composer.lock` só vai para o servidor pelo perfil `upgrade`.
- Antes de produção: QA com `upgrade`, a prova de atividades (`PROVAS_ATIVIDADES.md`) apontando para o QA quando possível e o checklist manual (`CHECKLIST_NAVEGADOR.md`).
- **Rollback:** guardar uma cópia do `vendor/` e do código do servidor antes do envio (`cp -a` da pasta, por SSH). O upgrade não muda o banco nas fases 1 e 2.

## Teste do perfil (2026-11-17, `--dry`, commit `3762a9a6`)

Pacote gerado em 1 min 13 s:
- `vendor/` de produção com 84 pacotes, sem os de dev, no PHP 8.4.27;
- boot do **Laravel 10.50.4** na cópia limpa;
- `public/build` gerado;
- script do WinSCP com as 5 remoções do Octane.

Nada foi enviado.

**Achado do `--optimize-autoloader` (bug que já existe hoje, não é do upgrade):** 4 classes ficam fora do autoload porque a caixa do caminho não bate com o namespace. No servidor Linux, que diferencia maiúsculas, elas **não são encontradas**:

| Arquivo | Classe |
|---|---|
| `app/Exports/oexterno/ExternalReclaimsExport.php` | `App\Exports\Oexterno\ExternalReclaimsExport` (existem as pastas `oexterno` **e** `Oexterno`) |
| `app/Http/Livewire/Partner/RejectedList.php` | `...\Partner\Rejectedlist` (código morto, sem view) |
| `app/Console/Commands/Fix/ViabilityValues.php` | `App\Console\Commands\fix\ViabilityValues` |
| `app/Console/Commands/Tools/uploadExcelTool.php` | `...\Tools\UploadExcelTool` |

**Corrigido em 2026-12-02** (com `git mv`, sem `exclude-from-classmap`): classe `RejectedList` (e a view chamada com `Livewire.` maiúsculo), namespace `App\Console\Commands\Fix`, arquivo `UploadExcelTool.php`, e `app/Exports/oexterno/` consolidado em `app/Exports/Oexterno/` (com o `ProtocolsList`, que estava em `App\Exports\oexterno`). A auditoria `scripts/upgrade/case-audit.php` (teste `tests/Unit/Upgrade/CaseAuditTest.php` e `check-incoming.sh`) achou ainda: `use App\Models\edp_cipqa\…` em 2 comandos (pasta real `Edp_cipqa`), a classe `BulkResult` dentro de `LegalDemandBulkService.php` e uma classe auxiliar de teste no mesmo arquivo do teste; também corrigidos. Os caminhos antigos estão em `scripts/deploy/removidos.txt` (apagar no servidor).
