# Azure Blob Storage no SICODE2

Os arquivos que estavam no `storage/` do servidor foram copiados para o Azure Blob (AzCopy, estrutura relativa preservada). Este documento descreve como o SICODE lê e grava no Blob, os três modos de autenticação, as permissões RBAC, o diagnóstico e o que ainda falta migrar.

- Implantação passo a passo (on-premises e Azure App Service): [IMPLANTACAO_AZURE_BLOB.md](IMPLANTACAO_AZURE_BLOB.md)
- Decisão de arquitetura: [ADR-001-armazenamento-azure-blob.md](ADR-001-armazenamento-azure-blob.md)

Referências da Microsoft: [Blob REST API](https://learn.microsoft.com/en-us/rest/api/storageservices/blob-service-rest-api), [Authorize with Microsoft Entra ID](https://learn.microsoft.com/en-us/rest/api/storageservices/authorize-with-azure-active-directory), [Certificate credentials](https://learn.microsoft.com/en-us/entra/identity-platform/certificate-credentials), [Client credentials flow](https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-client-creds-grant-flow), [User delegation SAS](https://learn.microsoft.com/en-us/rest/api/storageservices/create-user-delegation-sas), [Get User Delegation Key](https://learn.microsoft.com/en-us/rest/api/storageservices/get-user-delegation-key), [Managed identity no App Service](https://learn.microsoft.com/en-us/azure/app-service/overview-managed-identity), [Authorize with Shared Key](https://learn.microsoft.com/en-us/rest/api/storageservices/authorize-with-shared-key).

## 1. Arquitetura

```
FileStorageService / EvidenceFileService        (apelidos local/public → Blob, trava do disco local)
        │  Storage::disk('azure' | 'azure_local' | 'azure_public')
        ▼
AzureBlobAdapter (Flysystem)                     prefixo no container, MIME, listagem, mover/copiar, url()/temporaryUrl()
        │
AzureBlobClient (REST, x-ms-version 2021-08-06)  put (bloco único/blocos), get, HEAD, delete, list, SAS, User Delegation Key
        │  AzureBlobAuth (estratégia, escolhida por AZURE_STORAGE_AUTH_MODE)
        ├─ SharedKeyAuth                         chave da conta (dev/Azurite)
        └─ BearerTokenAuth + TokenProvider       token em cache (Laravel Cache, criptografado), renovação antecipada, trava
             ├─ ClientCertificateCredential      Entra ID, client credentials + client assertion (PS256/RS256, x5t#S256)
             └─ ManagedIdentityCredential        App Service (IDENTITY_ENDPOINT/HEADER) ou IMDS da VM
```

| Peça | Arquivo |
|---|---|
| Driver `azure-blob` | `app/Providers/AzureBlobStorageServiceProvider.php` |
| Discos | `config/filesystems.php` (`$azureBlob` + `azure`, `azure_local`, `azure_public`) |
| Cliente REST | `app/Services/Files/Azure/AzureBlobClient.php` |
| Adaptador | `app/Services/Files/Azure/AzureBlobAdapter.php` |
| Autenticação | `app/Services/Files/Azure/Auth/*` (fábrica: `AzureBlobAuthFactory`) |
| SAS | `AzureSas.php` (serviço e delegação de usuário), `UserDelegationKeys.php` (cache da chave) |
| Rota do modo proxy | `FilesController::blob` (`files.blob`, `routes/web.php`) |
| Diagnóstico | `app/Console/Commands/Files/StorageProbe.php` (`sicode:storage-probe`) |

Sem SDK e sem dependência nova: só Guzzle e OpenSSL (já no projeto). Sem Azure CLI e sem Redis obrigatório.

## 2. Modos de autenticação

Escolhido por `AZURE_STORAGE_AUTH_MODE`, **sem fallback**: configuração incompleta é erro explícito que cita só o nome das variáveis faltantes, nunca troca silenciosa para a chave da conta.

| Modo | Uso | Variáveis |
|---|---|---|
| `shared_key` | Desenvolvimento, Azurite, compatibilidade | `AZURE_STORAGE_KEY` |
| `service_principal_certificate` | On-premises (servidor da EDP) | `AZURE_TENANT_ID`, `AZURE_CLIENT_ID`, `AZURE_CLIENT_CERTIFICATE_PATH`, opcionais `AZURE_CLIENT_PRIVATE_KEY_PATH`, `AZURE_CLIENT_PRIVATE_KEY_PASSPHRASE`, `AZURE_CLIENT_ASSERTION_ALG` (PS256), `AZURE_AUTHORITY_HOST` |
| `managed_identity` | Azure App Service (ou VM) | opcional `AZURE_MANAGED_IDENTITY_CLIENT_ID` (user-assigned); `IDENTITY_ENDPOINT`/`IDENTITY_HEADER` são definidos pela plataforma |

**Service principal com certificado.** OAuth 2.0 client credentials no endpoint `https://login.microsoftonline.com/{tenant}/oauth2/v2.0/token`, escopo `https://storage.azure.com/.default`, `client_assertion_type=urn:ietf:params:oauth:client-assertion-type:jwt-bearer`. O client assertion é um JWT com:
- cabeçalho `alg=PS256` (RSA-PSS, o que a documentação normativa pede), `typ=JWT` e `x5t#S256` (SHA-256 do certificado DER). Com `AZURE_CLIENT_ASSERTION_ALG=RS256` vai também o `x5t` (SHA-1);
- claims `aud` (endpoint de token v2.0), `iss`=`sub`=client id, `jti` único, `nbf`=`iat`=agora e `exp`=agora+10 min.

O PHP não tem RSA-PSS no `openssl_sign`, então a codificação EMSA-PSS (RFC 8017) é feita em PHP (`RsaPss.php`) e a operação RSA usa o OpenSSL. Conferido com a biblioteca `cryptography` (Python): 210 de 210 assinaturas válidas com chaves de 2048, 3072 e 4096 bits. Também conferido contra o Entra ID real, que aceitou a asserção e respondeu `AADSTS90002` (tenant de teste inexistente).

O certificado pode ser PEM separado (certificado + chave), um PEM único ou PFX/P12. É recusado se estiver dentro de `public/`, se a chave não for do certificado ou se não for RSA. O diagnóstico avisa se estiver dentro da pasta da aplicação ou se vencer em menos de 30 dias.

**Identidade gerenciada.** App Service: `GET {IDENTITY_ENDPOINT}?resource=https://storage.azure.com/&api-version=2019-08-01[&client_id=…]` com o cabeçalho `X-IDENTITY-HEADER`. Sem `IDENTITY_ENDPOINT` (VM/VMSS): IMDS `http://169.254.169.254/metadata/identity/oauth2/token` com `Metadata: true`. É o mesmo mecanismo, escolhido pelo ambiente. Sair do on-premises para o App Service é **só configuração**: `AZURE_STORAGE_AUTH_MODE=managed_identity`, sem mudar código.

**Token.** Enviado como `Authorization: Bearer` (x-ms-version 2021-08-06, acima do mínimo 2017-11-09). O token fica em cache em três camadas:
1. memória do processo;
2. Laravel Cache, em qualquer store (file, database ou redis), **criptografado com a `APP_KEY`** e guardado como string (regra do projeto);
3. `Cache::lock` durante a renovação, para vários workers não pedirem token ao mesmo tempo.

A renovação acontece 5 minutos antes do vencimento. Um 401 descarta o token e repete **uma** vez com um token novo; 403 não é repetido. 408/429/5xx são repetidos com backoff, respeitando `Retry-After`, no Blob e no pedido de token.

## 3. URLs de arquivo (`url()` / `temporaryUrl()`)

| `AZURE_STORAGE_URL_MODE` | Resultado | Quando usar |
|---|---|---|
| `proxy` (padrão) | Rota do SICODE `GET /files/blob/{disco}/{caminho}`, **assinada** (`signed`, com validade) e só para **usuário logado** (`auth`). O servidor lê o Blob e entrega. | Storage com Private Endpoint (o navegador do usuário não alcança o Blob) ou sempre que não se quiser expor URL do Storage. |
| `sas` | URL direta do Blob com SAS **só de leitura** (`sp=r`, `spr=https`). Shared Key gera SAS de serviço; Entra ID gera **SAS de delegação de usuário** (User Delegation Key). | Navegador com acesso ao Storage e preferência por descarregar o tráfego do servidor. |

- Validade: `AZURE_STORAGE_URL_TTL` (padrão 3600 s) para `url()`, ou o prazo pedido no `temporaryUrl()`.
- A User Delegation Key é pedida via REST (`POST /?restype=service&comp=userdelegationkey`). Validade: `AZURE_STORAGE_DELEGATION_KEY_TTL`, padrão 1 dia, máximo 7. Sempre cobre o fim da URL pedida. Fica em cache criptografado e é reaproveitada enquanto cobrir.
- String-to-sign da SAS de delegação: os 24 campos da documentação (sv de 2020-12-06 a 2025-07-05). A assinatura é idêntica à do SDK oficial `azure-storage-blob` 12.19.0 nos vetores de teste, com sv 2021-08-06 e 2023-11-03, incluindo nomes com acento, espaço, `+`, `#`, `%`, `rscd` e `rsct`. O `Value` da chave é decodificado de base64 antes do HMAC; a documentação não diz isso, o SDK confirma.
- Nenhuma URL dá escrita ou exclusão. A SAS de escrita (`cw`) só existe no cliente, para uso interno; nenhuma tela a gera.
- Operações internas (ler, gravar, listar, apagar) **não usam SAS**: vão autenticadas pelo modo configurado.

## 4. Discos, apelidos e caminhos migrados

Container do SP (AzCopy de `storage/app` para a raiz do container):

```
sicode-sp/
├── sp/  arquivos/  downloads/  thumbnails/  exports/  audits/  retrofills/   ← o que estava em storage/app (disco local)
└── public/                                                                     ← o que estava em storage/app/public (disco public)
```

O banco grava `files.disk` = `null`/`local`/`public` e o caminho relativo ao disco (ex.: `sp/arquivos/PROJETO/…`). Sem mexer no banco:

| Variável | Valor para esse container | Por quê |
|---|---|---|
| `AZURE_STORAGE_LOCAL_PREFIX` | *(vazio)* | storage/app foi para a raiz |
| `AZURE_STORAGE_PUBLIC_PREFIX` | `public` | storage/app/public virou `public/` |
| `AZURE_STORAGE_PREFIX` | *(vazio)* | arquivos novos na mesma estrutura (`sp/arquivos/…`) |
| `SICODE_STORAGE_ALIAS_LOCAL` | `azure_local` | **obrigatório**: sem ele, registro `disk=local` seria procurado no disco do servidor |
| `SICODE_STORAGE_ALIAS_PUBLIC` | `azure_public` | idem para `disk=public` e legado `null` |
| `SICODE_FILES_DISK` | `azure` | uploads novos gravam `disk=azure` no registro |
| `SICODE_STORAGE_LOCAL_FALLBACK` | `false` | servidor novo: nada de documento no disco local |

`diskName($nomeDoBanco)` aplica o apelido e `disk($nomeReal)` recebe o nome real (o que `resolvedDiskName()` e `putUploadedAs()` devolvem). Quem tem um nome vindo do banco usa `$storage->disk($storage->diskName($x))`.

**Trava do disco local.** Com `SICODE_STORAGE_LOCAL_FALLBACK=false`, se um nome de disco de documento resolver para um disco com driver `local` (por exemplo, apelido esquecido), o `FileStorageService` **lança erro** em vez de ler ou gravar no servidor. O que só existe no disco local não é achado. Com `true` (migração), o que não está no Blob ainda é procurado no disco local.

**Fica no disco local, por ser operacional e não documento de negócio:** temporário de upload do Livewire (`LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK=local`), exportações (`app/Jobs/*Export*`, `ExportStorage`, `ClearOldExports`), ZIP temporário, cache, sessões, views compiladas e logs. Cópias temporárias para bibliotecas que exigem caminho físico usam `FileStorageService::temporaryLocalCopy()` e são apagadas depois.

## 5. Permissões RBAC (menor privilégio)

Atribuir à identidade (service principal ou identidade gerenciada) **no escopo do container** (`…/blobServices/default/containers/sicode-sp`), não na conta inteira:

| Operação do SICODE | Ação de dados | Papel mínimo |
|---|---|---|
| Ler, baixar, visualizar, `exists`, metadados, listar | `…/containers/blobs/read` | Storage Blob Data Reader |
| Gravar, sobrescrever, mover, copiar, apagar, miniaturas | `…/blobs/write`, `…/blobs/delete`, `…/blobs/add/action` | Storage Blob Data Contributor |
| SAS de delegação (`AZURE_STORAGE_URL_MODE=sas` com Entra ID) | `Microsoft.Storage/storageAccounts/blobServices/generateUserDelegationKey/action` (escopo **da conta**) | Storage Blob Delegator (na conta) + Reader/Contributor no container |
| Modo `proxy` | não usa SAS | só Reader/Contributor no container |

O SICODE grava (uploads e miniaturas), então em produção o papel é **Storage Blob Data Contributor no container**. O Delegator só é necessário com URL em modo `sas`. Nenhum papel de gerenciamento (Owner/Contributor da conta) e nenhuma chave da conta são necessários nos modos Entra ID. A Microsoft avisa que mudanças de papel podem levar alguns minutos (ou até ~24 h com cache de grupos) para valer.

## 6. Segurança

- Credenciais só em variáveis de ambiente. Certificado e chave fora de `public/`, da pasta da aplicação e do Git (ex.: `/etc/sicode/azure/`, dono `root:apache`, `0640`).
- Nada sensível em log ou exceção: as mensagens carregam só status, código (`x-ms-error-code`, `AADSTS…`), `x-ms-request-id`, `trace_id` e `correlation_id`. Nunca o corpo da resposta (o `AuthenticationFailed` do Azure devolve o string-to-sign), o client assertion, o token, a chave ou a URL assinada. `print_r`/`var_dump` das credenciais mostra `***` (`__debugInfo`). Parâmetros sensíveis têm `#[SensitiveParameter]`.
- TLS sempre validado (`verify=true`). `http` só é aceito para emulador local e rede privada.
- Compatível com Private Endpoint: nada exige acesso público ao Storage, e o modo `proxy` não exige que o navegador alcance o Blob.
- **Atenção:** `routes/web.php` tem `Route::get('/info', fn () => phpinfo())` **sem autenticação**. O `phpinfo()` exibe as variáveis de ambiente, incluindo chave, senha do certificado e `IDENTITY_HEADER`. Remover antes de configurar credenciais em qualquer servidor.

## 7. Diagnóstico: `php artisan sicode:storage-probe`

Não destrutivo por padrão. Etapas:

1. **Configuração:** modo, conta, container, modo de URL, apelidos, fallback e disco dos arquivos novos.
2. **Rede:** DNS do Storage (IP privado indica Private Endpoint) e conexão HTTPS com certificado TLS validado (emissor, validade). No modo certificado, também `login.microsoftonline.com`.
3. **Credencial:** certificado (assunto, validade, `x5t#S256`, aviso de localização) e token obtido (validade, nunca o valor).
4. **Autorização** no container (listagem) e raiz do container.
5. **Amostra do banco** (`files`, `evidence_files`, `legal_demand_files`): onde cada arquivo foi achado e leitura real do conteúdo de alguns (`--read=3`).
6. **`--discover`:** em que prefixo do container estão os que faltam, já com o nome da variável a ajustar.
7. **URL temporária:** proxy ou SAS (com Entra ID, obtém a User Delegation Key). A assinatura sai mascarada.
8. **`--write`:** grava, lê e apaga um arquivo **só** em `_sicode-homologacao/` (`--write-prefix`).

Sai com código 1 se houver ponto a conferir. Exemplo: `php artisan sicode:storage-probe --sample=40 --discover`.

## 8. Testes

| Arquivo | O que prova |
|---|---|
| `tests/Unit/Files/AzureRestAuthTest.php` | Shared Key e SAS de serviço contra os exemplos da Microsoft e o SDK oficial; transporte, 503/Retry-After, 403, 404, blocos |
| `tests/Unit/Files/AzureEntraAuthTest.php` | SAS de delegação idêntica ao SDK oficial (4 vetores); JWT PS256/RS256 (cabeçalho, claims, assinatura verificada); certificado (PEM, PEM único, PFX, senha errada, chave trocada, `public/`); pedido de token (form, escopo, sem segredo); erros AADSTS sem vazar a asserção; 429/5xx/DNS; identidade gerenciada (App Service user-assigned e IMDS); cache, renovação antecipada, cache entre processos criptografado; 401 renova uma vez, 401 repetido falha, 403 com dica de RBAC, 429; fábrica sem fallback e configuração incompleta; `print_r` sem segredo |
| `tests/Feature/Files/AzureBlobStorageTest.php` | Apelidos, caminhos legados (`storage/`, `disk=null`), fallback, **trava do disco local** com fallback desligado; contra o Azurite (`AZURE_TEST_ENDPOINT`): gravar/ler/listar/mover/apagar, download, SAS 200/403 e a **rota proxy** (só logado, assinatura obrigatória, adulteração e disco fora do Blob recusados) |

Rodar: `./vendor/bin/pest tests/Unit/Files tests/Feature/Files` (com o Azurite: `AZURE_TEST_ENDPOINT=http://azurite:10000/devstoreaccount1`).

## 9. Ainda acessa o disco local direto (corrigir aos poucos)

Esses pontos chamam `Storage::`, `storage_path()` ou `asset('storage/...')` sem passar pelo `FileStorageService`, então **não enxergam o Blob**. Com o fallback desligado eles falham para documentos que só estão no Blob.

**Prioridade alta (imagem ou arquivo quebrado na tela):**
- Evidências de cancelamento com `Storage::disk($file->disk)->url(...)` direto: `dispatchs/payment/cancellation/queue-show` (288, 291), `history-index` (260), `services/payment/cancellation/my-requests-index` (300), `execution-show` (397), `execution-history` (263), `engineers/cancellation-approvals/show` (370). Trocar por `$storage->disk($storage->diskName($file->disk))->url(...)`, que no modo proxy vira a rota autenticada.
- `asset('storage/...')` (link `public/storage`, que não existe no Blob): `components/files/attachments.blade.php` (81, 84), `protest/print.blade.php` (284) e logos em `pdf/novo.blade.php` (154, 156) e `pdf/chk_list_fiscal.blade.php` (154). Para PDF (dompdf), embutir a imagem em base64 lida pelo serviço.
- `App\Models\Legal\LegalDemandFile::storageUrl()` (98): `Storage::disk('public')->url(...)` direto.

**Prioridade média (tamanho/existência na tela, sem quebrar o download):** `Storage::exists/size($file->path)` em `partner/actions/worked-return-form`, `btzero/actions/worked-return-form`, `services/oexterno/actions/confirm-work-return` e `exports/files/fileslist`; candidatos montados à mão com `Storage::exists` + `storage_path()` em `partner/actions/responserviab`, `engineers/actions/check-partial`, `responsible/actions/reject-project` e `services/oexterno/protocols/main` (815); `Partner\Forms\ReceiveAdsfomrm` (229, `Storage::delete`); `GenerateFileDownloadBatchJob` (61, `->path()` local, trocar por `temporaryLocalCopy()`); `File::getSizeAttribute()` (173, só no `catch`).

**Legado inofensivo:** os fallbacks finais de `FilesController::preview()` só rodam quando o serviço não achou o arquivo. Os `file_exists`/`unlink` em `Files\*`, `ViabList`, `ReclaimInfo` e outros limpam as cópias de `temporaryLocalCopy()` (uso correto).

## 10. Histórico

| Data | O que |
|---|---|
| 2026-12-01 | Driver `azure-blob` (Shared Key), discos, apelidos e fallback, `sicode:storage-probe`, testes no Azurite. |
| 2026-12-01 | Autenticação Entra ID: service principal com certificado (PS256) e identidade gerenciada; token em cache criptografado; SAS de delegação de usuário; modo de URL `proxy` (rota autenticada); trava do disco local; diagnóstico de rede/TLS/token/autorização; 22 testes novos de autenticação (vetores do SDK oficial) e 4 de feature. |
