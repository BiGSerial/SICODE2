# Azure Blob Storage no SICODE2

Os arquivos que estavam no `storage/` do servidor foram copiados para um container do Azure Blob. Este documento explica como o SICODE passa a lê-los de lá, como apontar um ambiente de teste para o Blob, e o que ainda falta ajustar (migração feita aos poucos).

Referência da API: [Blob Storage REST API](https://learn.microsoft.com/en-us/rest/api/storageservices/blob-service-rest-api), [Authorize with Shared Key](https://learn.microsoft.com/en-us/rest/api/storageservices/authorize-with-shared-key), [Create a service SAS](https://learn.microsoft.com/en-us/rest/api/storageservices/create-service-sas).

## 1. Como funciona

| Peça | Onde | O que faz |
|---|---|---|
| Cliente REST | `app/Services/Files/Azure/AzureBlobClient.php` | Put (bloco único ou em blocos de 4 MiB), Get, HEAD, Delete, List Blobs, SAS. Autenticação Shared Key, `x-ms-version: 2021-08-06`, retentativa em 408/429/5xx. Sem SDK (o adaptador oficial depende de `microsoft/azure-storage-blob`, abandonado). Portado do módulo FIL do SICODE2027, que foi revisado contra a documentação da Microsoft e o SDK oficial. |
| Adaptador Flysystem | `app/Services/Files/Azure/AzureBlobAdapter.php` | Faz o Blob funcionar como disco do Laravel (`Storage::disk('azure')->get/put/exists/download/url/temporaryUrl/files/move...`). `prefix` = pasta dentro do container. |
| Driver | `app/Providers/AzureBlobStorageServiceProvider.php` | Registra o driver `azure-blob`. Sem as variáveis, o sistema sobe normalmente e só o disco Azure falha. |
| Discos | `config/filesystems.php` | `azure` (arquivos novos), `azure_local` (o que estava em `storage/app`), `azure_public` (o que estava em `storage/app/public`). |
| Apelidos | `config/sicode.php` → `storage.disk_aliases` | Os registros antigos têm `disk` = `null`/`local`/`public`. Com `SICODE_STORAGE_ALIAS_LOCAL=azure_local` e `SICODE_STORAGE_ALIAS_PUBLIC=azure_public`, o `FileStorageService` (e o `EvidenceFileService`) passam a procurá-los no Blob, **sem mudar nada no banco**. |
| Fallback | `SICODE_STORAGE_LOCAL_FALLBACK=true` | Durante a migração, o que não estiver no Blob ainda é procurado no disco local do servidor. Desligar quando tudo estiver no Blob. |
| Diagnóstico | `php artisan sicode:storage-probe` | Confere a conexão e uma amostra de `files`, `evidence_files` e `legal_demand_files`. Ver §3. |

Regra no `FileStorageService`: `diskName($nomeDoBanco)` aplica o apelido; `disk($nomeReal)` recebe o nome real (o que `resolvedDiskName()` e `putUploadedAs()` devolvem). Quem tiver um nome vindo do banco faz `$storage->disk($storage->diskName($x))`.

URLs: o container é privado. `Storage::disk('azure*')->url($path)` devolve uma URL assinada (SAS) de leitura válida por `AZURE_STORAGE_URL_TTL` segundos (padrão 3600); `temporaryUrl()` usa a validade pedida.

## 2. Variáveis (`.env`)

```
AZURE_STORAGE_ACCOUNT=minhaconta          # nome da conta de armazenamento
AZURE_STORAGE_KEY=...                     # Chaves de acesso > key1 (base64)
AZURE_STORAGE_CONTAINER=sicode            # container onde os arquivos foram copiados
AZURE_STORAGE_ENDPOINT=                   # vazio = https://<conta>.blob.core.windows.net
AZURE_STORAGE_LOCAL_PREFIX=               # pasta no container do que era storage/app
AZURE_STORAGE_PUBLIC_PREFIX=public        # pasta no container do que era storage/app/public
SICODE_STORAGE_ALIAS_LOCAL=azure_local
SICODE_STORAGE_ALIAS_PUBLIC=azure_public
SICODE_STORAGE_LOCAL_FALLBACK=true
# arquivos novos também no Blob (opcional, depois de validar a leitura):
# SICODE_FILES_DISK=azure
```

Pré-requisitos na conta: **Shared Key habilitado** (a autenticação por Entra ID/identidade gerenciada não está implementada; se a TI desligar o Shared Key, nem o cliente nem a SAS funcionam) e relógio do servidor sincronizado (NTP): o Azure recusa pedido com mais de 15 min de diferença (403).

Os prefixos dependem de como a cópia foi feita. Exemplos: se `storage/app` inteiro foi copiado para a raiz do container, `LOCAL_PREFIX` vazio e `PUBLIC_PREFIX=public`; se foi copiado com a pasta `app`, `LOCAL_PREFIX=app` e `PUBLIC_PREFIX=app/public`. O `--discover` do diagnóstico diz qual é.

## 3. Apontar um ambiente de teste para o Blob

1. Preencher as variáveis do §2 no `.env` do ambiente (worktree: `.env` da stack Orca; o banco `sicode_upgrade` é cópia da produção, então os caminhos do banco batem com os arquivos copiados).
2. `php artisan config:clear`
3. Conexão + amostra + descoberta do prefixo:
   ```
   php artisan sicode:storage-probe --sample=40 --discover
   ```
   Saída: a raiz do container, quantos arquivos da amostra foram achados em cada disco e, para os que faltam, em que pasta do container eles estão (`prefixo 'app/public': 12 arquivo(s)`). Ajustar `AZURE_STORAGE_*_PREFIX` e repetir até não faltar nada.
4. Teste de gravação (só mexe em `_sicode-probe/` do container): `php artisan sicode:storage-probe --write`
5. No navegador: abrir notas com anexos (download e visualização), evidências de cancelamento/reclamação e documentos do Jurídico. Para ter certeza de que veio do Blob, rodar com `SICODE_STORAGE_LOCAL_FALLBACK=false`.

Stack Orca (comandos dentro do container): `DC="docker compose -f docker-compose.orca.yml --env-file .env.orca"; $DC exec -T app php artisan sicode:storage-probe --discover`.

### Emulador local (Azurite)

```
docker run -d --name sicode-azurite --network <rede-da-stack> --network-alias azurite \
  mcr.microsoft.com/azure-storage/azurite azurite-blob --blobHost 0.0.0.0 --skipApiVersionCheck --loose
```
Conta `devstoreaccount1`, chave pública do emulador (documentação do Azurite), `AZURE_STORAGE_ENDPOINT=http://azurite:10000/devstoreaccount1`. O container é criado com `Storage::disk('azure')->getAdapter()->client()->ensureContainer()`.

Testes: `tests/Unit/Files/AzureRestAuthTest.php` (assinaturas Shared Key e SAS contra os exemplos da Microsoft e o SDK oficial, sem rede) e `tests/Feature/Files/AzureBlobStorageTest.php` (apelidos e fallback sem rede; disco de verdade só com `AZURE_TEST_ENDPOINT=http://azurite:10000/devstoreaccount1`).

## 4. O que ainda acessa o disco local direto (corrigir aos poucos)

Esses pontos chamam `Storage::`, `storage_path()` ou `asset('storage/...')` sem passar pelo `FileStorageService`, então **não enxergam o Blob**. Com o fallback ligado eles continuam funcionando para o que ainda estiver no servidor. Corrigir trocando pelo serviço de domínio (regra do CLAUDE.md, "Armazenamento de arquivos").

**Prioridade alta (o usuário vê imagem/arquivo quebrado):**
- Evidências de cancelamento com `Storage::disk($file->disk)->url(...)` direto: `dispatchs/payment/cancellation/queue-show` (288, 291), `history-index` (260), `services/payment/cancellation/my-requests-index` (300), `execution-show` (397), `execution-history` (263), `engineers/cancellation-approvals/show` (370). Com o apelido, `disk` = `local`/`public` continua sendo o disco local; trocar por `$storage->disk($storage->diskName($file->disk))->url(...)` ou, melhor, pela rota de visualização da evidência.
- `asset('storage/...')` (link simbólico `public/storage`, que não existe no Blob): `components/files/attachments.blade.php` (81, 84), `protest/print.blade.php` (284), logos de empresa em `pdf/novo.blade.php` (154, 156) e `pdf/chk_list_fiscal.blade.php` (154). Para PDF (dompdf), embutir a imagem em base64 lendo pelo serviço.
- `App\Models\Legal\LegalDemandFile::storageUrl()` (98): `Storage::disk('public')->url(...)` direto.

**Prioridade média (tamanho/existência na tela, sem quebrar o download):**
- `Storage::exists/size($file->path)` em `partner/actions/worked-return-form` (258), `btzero/actions/worked-return-form` (260), `services/oexterno/actions/confirm-work-return` (175, 195), `exports/files/fileslist` (20, 34). Trocar por `$file->size` (já usa o serviço) e `FileStorageService::exists`.
- Candidatos montados à mão com `Storage::exists` + `storage_path()`: `partner/actions/responserviab` (19–28), `engineers/actions/check-partial` (20–29), `responsible/actions/reject-project` (33–42), `services/oexterno/protocols/main` (815).
- `App\Http\Livewire\Partner\Forms\ReceiveAdsfomrm` (229): apaga com `Storage::delete` direto.
- `App\Jobs\Files\GenerateFileDownloadBatchJob` (61): `->path()` do disco local para montar o ZIP; trocar por `temporaryLocalCopy()`.
- `App\Models\File::getSizeAttribute()` (173): só no `catch`, usa `Storage::disk` direto.

**Fica no disco local (não migrar):** exportações (`app/Jobs/*Export*`, `ExportStorage`, `ClearOldExports`), ZIP temporário (`FilesController` 210), logs e ferramentas de console (`app/Console/Commands/Tools`).

**Legado inofensivo:** os fallbacks finais de `FilesController::preview()` (78–113) só rodam quando o serviço não achou o arquivo.

## 5. Histórico

| Data | O que |
|---|---|
| 2026-12-01 | Driver `azure-blob`, discos `azure`/`azure_local`/`azure_public`, apelidos e fallback no `FileStorageService`/`EvidenceFileService`, `sicode:storage-probe`, testes (26 unitários + 7 de feature, validados contra o Azurite: gravar, ler, listar, mover, apagar, download e SAS 200/403). Falta: credenciais reais e o inventário do §4. |
