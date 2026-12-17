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
AzureBlobClient (REST, x-ms-version 2021-08-06)  put (bloco único/blocos, condicional), get (inteiro/faixa), HEAD, delete, list, SAS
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
| Entrega ao navegador (fluxo, Range) | `app/Services/Files/FileResponder.php` |
| Isolamento ES × SP | `app/Services/Files/Azure/AzureContainerGuard.php` |
| Diagnóstico | `app/Console/Commands/Files/StorageProbe.php` (`sicode:storage-probe`); conferência em `AzureFileVerifier.php`, contadores em `ProbeTally.php`, natureza dos erros em `AzureFailure.php`, DNS/TLS em `AzureNetworkCheck.php` |
| Caminho do banco → caminho no container | `MigratedPath.php`, `FileStorageService::locate()` |
| Validade do certificado | `AzureCertificateMonitor.php`, `sicode:azure-certificate-check` (diário, 07:30) |

Sem SDK e sem dependência nova: só Guzzle e OpenSSL (já no projeto). Sem Azure CLI, sem AzCopy e sem Redis obrigatório.

**Versão do PHP.** O módulo usa só sintaxe do PHP 8.2 (um teste barra constante tipada, que é do 8.3). Em 2026-12-15 ele foi executado em PHP 8.2.36 com o Laravel 10.48 da develop: 66 testes unitários e gravação, leitura, faixa e exclusão no Azurite. A **branch** do Laravel 13 exige PHP 8.4, que no servidor do SP é o `php84`.

## 2. Modos de autenticação

Nomes curtos aceitos no `.env`: `AZURE_STORAGE_AUTH_METHOD` (tem prioridade sobre `AZURE_STORAGE_AUTH_MODE`), valor `certificate` (= `service_principal_certificate`), `AZURE_CERT_PATH` e `AZURE_KEY_PATH`.

Escolhido por `AZURE_STORAGE_AUTH_MODE`, **sem fallback**: configuração incompleta é erro explícito que cita só o nome das variáveis faltantes, nunca troca silenciosa para a chave da conta.

| Modo | Uso | Variáveis |
|---|---|---|
| `shared_key` | Desenvolvimento, Azurite, compatibilidade | `AZURE_STORAGE_KEY` |
| `service_principal_certificate` | On-premises (servidor da EDP) | `AZURE_TENANT_ID`, `AZURE_CLIENT_ID`, `AZURE_CLIENT_CERTIFICATE_PATH`, opcionais `AZURE_CLIENT_PRIVATE_KEY_PATH`, `AZURE_CLIENT_PRIVATE_KEY_PASSPHRASE`, `AZURE_CLIENT_ASSERTION_ALG` (PS256), `AZURE_AUTHORITY_HOST` |
| `managed_identity` | Azure App Service (ou VM) | opcional `AZURE_MANAGED_IDENTITY_CLIENT_ID` (user-assigned); `IDENTITY_ENDPOINT`/`IDENTITY_HEADER` são definidos pela plataforma |

**Service principal com certificado.** OAuth 2.0 client credentials no endpoint `https://login.microsoftonline.com/{tenant}/oauth2/v2.0/token`, escopo `https://storage.azure.com/.default`, `client_assertion_type=urn:ietf:params:oauth:client-assertion-type:jwt-bearer`. O client assertion é um JWT com:
- cabeçalho `alg=PS256` (RSA-PSS, o que a documentação normativa pede), `typ=JWT` e `x5t#S256` (SHA-256 do certificado DER). Com `AZURE_CLIENT_ASSERTION_ALG=RS256` vai também o `x5t` (SHA-1);
- claims `aud` (endpoint de token v2.0), `iss`=`sub`=client id, `jti` único, `iat`=agora, `nbf`=agora−30 s (tolerância de relógio) e `exp`=agora+5 min.

O PHP não tem RSA-PSS no `openssl_sign`, então a codificação EMSA-PSS (RFC 8017) é feita em PHP (`RsaPss.php`) e a operação RSA usa a extensão OpenSSL (funciona com o 1.1.1 do servidor). Conferido com a biblioteca `cryptography` (Python): 210 de 210 assinaturas válidas com chaves de 2048, 3072 e 4096 bits. Também conferido contra o Entra ID real, que aceitou a asserção e respondeu `AADSTS90002` (tenant de teste inexistente).

**Assinatura pelo executável (opcional).** Com `AZURE_OPENSSL_BINARY=/usr/local/ssl/bin/openssl` a asserção é assinada por esse programa (`OpensslCliPss.php`), o caminho homologado no servidor. `proc_open` com argumentos em array (sem shell), texto por STDIN, assinatura por STDOUT, limite de 10 s, sem arquivo temporário e com ambiente mínimo. Na linha de comando vai só o caminho da chave; por isso chave com senha não é aceita nesse modo. Se falhar é erro: não troca para o PHP nem para RS256.

O certificado pode ser PEM separado (certificado + chave), um PEM único ou PFX/P12. É recusado se estiver dentro de `public/`, se a chave não for do certificado ou se não for RSA. Vencido ou ainda não válido, o erro sai antes de pedir o token. O diagnóstico avisa se estiver dentro da pasta da aplicação.

**Aviso de vencimento.** `sicode:azure-certificate-check` roda todo dia às 07:30 e notifica os superadministradores a 60, 30, 15 e 7 dias do fim e quando vence (`AZURE_CERT_ALERT_DAYS`), uma vez por marco e por certificado. Fora do modo certificado não faz nada.

**Identidade gerenciada.** App Service: `GET {IDENTITY_ENDPOINT}?resource=https://storage.azure.com/&api-version=2019-08-01[&client_id=…]` com o cabeçalho `X-IDENTITY-HEADER`. Sem `IDENTITY_ENDPOINT` (VM/VMSS): IMDS `http://169.254.169.254/metadata/identity/oauth2/token` com `Metadata: true`. É o mesmo mecanismo, escolhido pelo ambiente. Sair do on-premises para o App Service é **só configuração**: `AZURE_STORAGE_AUTH_MODE=managed_identity`, sem mudar código.

**Token.** Enviado como `Authorization: Bearer` (x-ms-version 2021-08-06, acima do mínimo 2017-11-09). O token fica em cache em três camadas:
1. memória do processo;
2. Laravel Cache, no store de `AZURE_TOKEN_CACHE_STORE` (vazio = padrão; file, database ou redis), **criptografado com a `APP_KEY`** e guardado como string (regra do projeto);
3. `Cache::lock` durante a renovação, para vários workers não pedirem token ao mesmo tempo.

A chave do cache inclui ambiente, região e `APP_KEY`: ES e SP no mesmo Redis não disputam o token. Com o cache fora do ar a autenticação continua, com um token por processo. O certificado e a chave privada nunca vão para o cache.

A renovação acontece 5 minutos antes do vencimento (`AZURE_TOKEN_REFRESH_MARGIN`). Se outro processo já renovou, o token novo é aproveitado. Um 401 descarta o token e repete **uma** vez com um token novo; 403 não é repetido. 408/429/5xx são repetidos com backoff, respeitando `Retry-After`, no Blob e no pedido de token.

## 3. URLs de arquivo (`url()` / `temporaryUrl()`)

| `AZURE_STORAGE_URL_MODE` | Resultado | Quando usar |
|---|---|---|
| `proxy` (padrão) | Rota do SICODE `GET /files/blob/{disco}/{caminho}`, **assinada** (`signed`, com validade), só para **usuário logado** (`auth`) e só para **quem a recebeu** (`u`). O servidor lê o Blob e entrega em fluxo. | Storage com Private Endpoint (o navegador do usuário não alcança o Blob) ou sempre que não se quiser expor URL do Storage. |
| `sas` | URL direta do Blob com SAS **só de leitura** (`sp=r`, `spr=https`). Shared Key gera SAS de serviço; Entra ID gera **SAS de delegação de usuário** (User Delegation Key). | Navegador com acesso ao Storage e preferência por descarregar o tráfego do servidor. |

- Validade: `AZURE_STORAGE_URL_TTL` (padrão 3600 s) para `url()`, ou o prazo pedido no `temporaryUrl()`.
- A User Delegation Key é pedida via REST (`POST /?restype=service&comp=userdelegationkey`). Validade: `AZURE_STORAGE_DELEGATION_KEY_TTL`, padrão 1 dia, máximo 7. Sempre cobre o fim da URL pedida. Fica em cache criptografado e é reaproveitada enquanto cobrir.
- String-to-sign da SAS de delegação: os 24 campos da documentação (sv de 2020-12-06 a 2025-07-05). A assinatura é idêntica à do SDK oficial `azure-storage-blob` 12.19.0 nos vetores de teste, com sv 2021-08-06 e 2023-11-03, incluindo nomes com acento, espaço, `+`, `#`, `%`, `rscd` e `rsct`. O `Value` da chave é decodificado de base64 antes do HMAC; a documentação não diz isso, o SDK confirma.
- Nenhuma URL dá escrita ou exclusão. A SAS de escrita (`cw`) só existe no cliente, para uso interno; nenhuma tela a gera.
- **Entrega em fluxo** (`FileResponder`): visualização e proxy não carregam o arquivo na memória e aceitam `Range` (206/416); no Blob, só a faixa pedida é baixada. SVG, HTML e XML saem com `Content-Security-Policy: sandbox`, para não executarem script na origem do SICODE.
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
| `SICODE_STORAGE_LOCAL_FALLBACK` | `false` | só na fase 4 (ver 4.1): nada de documento no disco local |

**Como um caminho é resolvido.** Manda o que está no banco (disco + caminho):
- nenhuma pasta de região é acrescentada. O acervo antigo está em `arquivos/…`, na raiz; só o mais novo está em `sp/…`;
- a pasta que o disco já acrescenta não se repete: `public/fotos/a.png` no disco `public` é lido em `public/fotos/a.png`, nunca em `public/public/…`. Vale também para `sp/sp/…`, e o diagnóstico acusa `AZURE_STORAGE_PREFIX`/`AZURE_STORAGE_LOCAL_PREFIX` terminado na pasta da região;
- caminho legado com `storage/` ou `public/` na frente também é tentado sem essa parte;
- a busca começa no disco do registro e depois passa por `local` e `public`. Evidências incluem o disco de evidências novas.

| Registro no banco | Endereço no container |
|---|---|
| `local`, `arquivos/X/a.pdf` | `arquivos/X/a.pdf` |
| `local`, `sp/arquivos/X/a.pdf` | `sp/arquivos/X/a.pdf` |
| `local`, `a.pdf` (raiz) | `a.pdf` |
| `local`, `thumbnails/…` ou `downloads/…` | igual |
| `public`, `evidences/…` ou `protest_attachments/…` | `public/evidences/…`, `public/protest_attachments/…` |
| Jurídico com disco vazio, `legal/…` | `public/legal/…` |
| `azure`, qualquer | igual (com `AZURE_STORAGE_PREFIX`, se houver) |

**Leitura híbrida (apelidos e fallback ligados).** Para cada caminho, o Azure vem primeiro. O arquivo do servidor é usado em dois casos:
1. o Azure **confirma** (404) que não tem o arquivo;
2. o do servidor é **mais novo** que o do Azure: foi substituído depois da cópia do AzCopy, e abrir o do Azure mostraria a versão antiga.

Erro de rede, credencial ou permissão não é ausência: a abertura falha, em vez de entregar a cópia local sem aviso. Enquanto o Azure estiver fora do ar, documentos que só estão lá não abrem; o que for salvo nesse período abre (ver 9.1). Na fase 2, a saída de emergência é esvaziar os apelidos.

`diskName($nomeDoBanco)` aplica o apelido e `disk($nomeReal)` recebe o nome real (o que `resolvedDiskName()` e `putUploadedAs()` devolvem). Quem tem um nome vindo do banco usa `$storage->disk($storage->diskName($x))`.

**Trava do disco local.** Com `SICODE_STORAGE_LOCAL_FALLBACK=false`, se um nome de disco de documento resolver para um disco com driver `local` (por exemplo, apelido esquecido), o `FileStorageService` **lança erro** em vez de ler ou gravar no servidor. O que só existe no disco local não é achado. Com `true` (migração), o que não está no Blob ainda é procurado no disco local.

**Somente leitura (`AZURE_STORAGE_READ_ONLY=true`).** Para abrir os documentos migrados sem que o SICODE grave nada no container:
- o adaptador e o cliente recusam gravar, sobrescrever, copiar, mover, apagar, criar container e gerar SAS de escrita, com mensagem que cita `AZURE_STORAGE_READ_ONLY`. Criar pasta e mudar visibilidade não enviam nada ao Azure;
- upload novo vai para o disco do servidor (o registro guarda `disk=local`). Se o Blob já tiver o mesmo caminho, o novo ganha um sufixo;
- apagar um documento no SICODE remove o registro e deixa o blob no container, com log;
- substituir um documento grava a versão nova no servidor e ela passa a ser a aberta, mesmo que o registro fosse do disco `azure`;
- renomear (folhas de uma revisão) muda o nome no sistema e mantém o blob onde está;
- miniatura de arquivo que está no Azure e ainda não a tem não é gerada: a tela usa a imagem original. As de arquivos novos ficam no servidor.

Upload só vai para o servidor quando a configuração pede (`SICODE_FILES_DISK=local`). Com `SICODE_FILES_DISK=azure` em somente leitura, o upload é recusado, sem troca de disco.

Exige `SICODE_FILES_DISK=local` e `SICODE_STORAGE_LOCAL_FALLBACK=true`; o probe acusa a combinação errada.

**Isolamento ES × SP.** A mesma identidade enxerga os dois containers, então a trava é da aplicação: container terminado em `-es`/`-sp` só abre na instância daquela região (`SICODE_STORAGE_STATE`, senão `SICODE_RULESET`). O container só vem da configuração, nunca de parâmetro HTTP, e não há busca no outro. Melhoria futura: uma identidade por região, com RBAC só no próprio container.

**Integridade.** Download cortado no meio é erro, não arquivo menor. Mover só apaga a origem depois de conferir o tamanho da cópia, que preserva tipo e `Content-Disposition`. Falha de rede, 401 ou 403 nunca vira "arquivo não existe" (só o 404 vira), então não aciona o fallback local. Falha ao gravar é exceção (`throw=true` nos discos do Blob).

**Fica no disco local, por ser operacional e não documento de negócio:** temporário de upload do Livewire (`LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK=local`), exportações (`app/Jobs/*Export*`, `ExportStorage`, `ClearOldExports`), ZIP temporário, cache, sessões, views compiladas e logs. Cópias temporárias para bibliotecas que exigem caminho físico usam `FileStorageService::temporaryLocalCopy()` e são apagadas depois.

### 4.1 As quatro fases

Comum a todas (SP). `FILESYSTEM_DISK` e `EXPORTS_DISK` ficam `local` sempre: temporários, exportações e logs não são documentos.

```dotenv
FILESYSTEM_DISK=local
EXPORTS_DISK=local
SICODE_RULESET=sp
SICODE_STORAGE_STATE=sp
SICODE_STORAGE_PREFIX_ES=es
SICODE_STORAGE_PREFIX_SP=sp

AZURE_STORAGE_AUTH_METHOD=certificate
AZURE_STORAGE_ACCOUNT=sicoddevst01
AZURE_STORAGE_CONTAINER=sicode-sp
AZURE_STORAGE_ENDPOINT=https://sicoddevst01.blob.core.windows.net
AZURE_STORAGE_KEY=
AZURE_TENANT_ID=<já configurado>
AZURE_CLIENT_ID=<já configurado>
AZURE_CERT_PATH=/etc/sicode/certs/azure-storage.crt
AZURE_KEY_PATH=/etc/sicode/certs/azure-storage.key
AZURE_OPENSSL_BINARY=/usr/local/ssl/bin/openssl
AZURE_TOKEN_CACHE_STORE=file
AZURE_TOKEN_REFRESH_MARGIN=300
AZURE_STORAGE_CONNECT_TIMEOUT=10
AZURE_STORAGE_TIMEOUT=60
AZURE_STORAGE_URL_MODE=proxy
AZURE_STORAGE_URL_TTL=3600
AZURE_STORAGE_PREFIX=
AZURE_STORAGE_LOCAL_PREFIX=
AZURE_STORAGE_PUBLIC_PREFIX=public
```

O que muda por fase (valores exatos):

| Variável | 1. Homologação | 2. Leitura híbrida | 3. Escrita no Azure | 4. Concluída |
|---|---|---|---|---|
| `AZURE_STORAGE_READ_ONLY` | `true` | `true` | `false` | `false` |
| `SICODE_STORAGE_ALIAS_LOCAL` | *(vazio)* | `azure_local` | `azure_local` | `azure_local` |
| `SICODE_STORAGE_ALIAS_PUBLIC` | *(vazio)* | `azure_public` | `azure_public` | `azure_public` |
| `SICODE_STORAGE_LOCAL_FALLBACK` | **`true`** | `true` | `true` | `false` |
| `SICODE_FILES_DISK` e `SICODE_FILES_DISK_SP` | `local` | `local` | `azure` | `azure` |
| `SICODE_EVIDENCE_DISK` e `SICODE_EVIDENCE_DISK_SP` | `local` | `local` | `azure` | `azure` |

- **Na fase 1 o fallback precisa ser `true`.** Com `false` e apelidos vazios não sobra nenhum disco permitido, e o SICODE se recusa a abrir e a salvar documentos. A trava está certa; a combinação é que não serve para a fase.
- A fase 4 só depois de o `--verify` e a amostra não apontarem nenhum arquivo fora do Azure, e de copiar para lá o que foi gravado no servidor nas fases 1 e 2.
- O diagnóstico mostra em que fase a configuração está. Passo a passo e rollback: [IMPLANTACAO_AZURE_BLOB.md](IMPLANTACAO_AZURE_BLOB.md).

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
- TLS sempre validado (`verify=true`). `http` só é aceito para emulador local e rede privada, com Shared Key. O token do Entra ID só vai para `https://{conta}.blob.core.windows.net` (nome oficial; IP é recusado) e redirecionamento nunca é seguido.
- Caminho com `..`, caractere de controle ou endereço externo é recusado.
- Log estruturado (`azure-blob: …`): operação, região, container, status, código, request id, tentativas e tempo. Sem caminho do arquivo, URL ou credencial.
- Compatível com Private Endpoint: nada exige acesso público ao Storage, e o modo `proxy` não exige que o navegador alcance o Blob.
- **Pendente de decisão:** `files.download` e `files.preview` exigem login e barram a ADS tácita, mas não conferem se o usuário (ex.: de uma parceira) tem relação com a Nota do arquivo. É anterior ao Blob e vale também para o disco local.

## 7. Diagnóstico: `php84 artisan sicode:storage-probe`

Só lê, salvo com `--write-test`. Não muda configuração, `.env` nem banco, e só consulta o container da instância.

| Opção | O que faz |
|---|---|
| *(nenhuma)* | Configuração efetiva e fase, DNS e TLS, certificado e token, listagem do container, amostra do banco e URL temporária |
| `--certificate` | CN, validade, dias restantes, SHA-1, par com a chave. Sem rede |
| `--auth` | Configuração, rede, certificado, token do Entra ID e se o cache está guardando o token |
| `--azure-only` | Só o Azure: não avalia de onde o SICODE abre hoje. Problema de configuração da aplicação vira aviso e não reprova |
| `--simulate-aliases` | Mostra de onde cada registro abriria na fase 2, sem ligar os apelidos |
| `--discover [--prefixes=a,b]` | Em que pasta do container estão os que faltam, com o nome da variável a ajustar |
| `--path="arquivos/…/x.pdf"` | Lê **um** arquivo inteiro e confere tamanho, MD5, SHA-256 e tipo |
| `--verify [--per-type=2]` | O mesmo para a amostra do banco, com alguns de cada formato, do mais antigo ao mais novo |
| `--sample=30` `--read=3` | Registros por tabela (máx. 500; vale para `--verify`) e quantos abrir |
| `--write-test` | Cria, confere e apaga um blob próprio em `_sicode_storage_probe/{uuid}/`. Recusado em somente leitura |

**Três perguntas separadas.** (1) O arquivo está no Azure? Consulta direta, sem depender dos apelidos. (2) De onde o SICODE abre hoje? Omitida com `--azure-only`. (3) De onde abriria na leitura híbrida? Só com `--simulate-aliases`. O servidor nunca conta como leitura do Azure.

**Contadores.** *Verificado* é o registro sobre o qual o Azure respondeu que existe ou que não existe. Se houve erro, ele é *não verificado*, nunca ausente. Os erros são separados em configuração, caminho, autenticação, autorização, comunicação e inesperado; os iguais aparecem uma vez, com a quantidade e até três exemplos. Depois de três falhas seguidas de credencial, permissão ou rede, o comando para de insistir e conta o resto como não verificado.

**Integridade** (`--verify`, `--path`). O blob é lido inteiro em fluxo.
- *Íntegro*: o SHA-256 bate com o original do servidor ou com o do banco, e nada mais diverge.
- *Sem referência*: lido, mas sem nada para comparar. Não é aprovado como íntegro.
- *Divergente*: alguma conferência falhou. Se o arquivo do servidor for mais novo que a cópia, o comando avisa que é preciso copiar de novo.

O ETag não é usado: não é um hash do conteúdo.

**URL.** São provas separadas: endereço gerado, assinatura válida e conteúdo servido (uma faixa de um arquivo achado, pelo mesmo código da rota). Login, permissões e PHP-FPM só se conferem no navegador. O modo `proxy` não pede SAS nem chave.

**Saída.** `0` sem problemas; `1` há pontos a conferir (erro, divergência, nenhum achado, ou arquivo que não está nem no servidor); `2` configuração inválida. Na amostra, arquivo ausente no Azure que ainda está no servidor é só aviso (`!`), porque é o esperado para uploads feitos depois da cópia.

## 8. Testes

| Arquivo | O que prova |
|---|---|
| `tests/Unit/Files/AzureRestAuthTest.php` | Shared Key e SAS de serviço contra os exemplos da Microsoft e o SDK oficial; 503/Retry-After, 403, 404, blocos |
| `tests/Unit/Files/AzureEntraAuthTest.php` | JWT PS256 (PHP e executável), claims, certificado (inválido, vencido, ainda não válido, chave trocada), pedido de token, cache (renovação antecipada, concorrência, queda, ambientes separados), 401/403/429, identidade gerenciada, SAS de delegação, fábrica sem fallback, nada de segredo em erro ou `print_r` |
| `tests/Unit/Files/AzureBlobSafetyTest.php` | Isolamento de região, download truncado, faixa, mover com conferência, escrita condicional, somente leitura, caminhos inválidos, erro ≠ ausente, sem redirecionamento, paginação, log sem dado sensível, sintaxe 8.2 |
| `tests/Feature/Files/AzureBlobStorageTest.php` | Apelidos, legados, fallback e trava do disco local; no Azurite: operações, download, SAS e rota proxy |
| `tests/Feature/Files/StorageProbeTest.php` | O comando inteiro e as quatro fases sobre um Azure em memória (`tests/Unit/Files/FakeAzureBlob.php`), sem Azurite: aliases vazios, fallback desligado, contadores, códigos de saída, caminhos, SHA-256, híbrida, somente leitura, modo certificado, rota proxy, ES × SP e os tipos declarados por todas as classes do módulo |
| `tests/Feature/Files/AzureRolloutTest.php` | Nomes do `.env`, config em cache, ES × SP, fase só de leitura, Range, CSP, aviso do certificado; no Azurite: `--path`, `--verify`, `--write-test` e arquivo de 48 MB sem encher a memória |

Rodar: `./vendor/bin/pest tests/Unit/Files tests/Feature/Files`. Sem `AZURE_TEST_ENDPOINT`, os que precisam do Azurite são pulados. Nenhum teste usa o Azure corporativo nem credencial real.

## 9. Ainda acessa o disco local direto

As telas com evidência, tamanho ou logo quebrados no Blob foram corrigidas em 2026-12-15. Resta `Partner\Forms\ReceiveAdsfomrm::removeTempFile($path)` (229): método público do Livewire que apaga, no disco padrão do servidor, o caminho recebido do navegador. Não alcança o Blob, mas deve deixar de aceitar o caminho do cliente.

`LegalDemandFile::legacyPublicUrl()` não tem chamador. Os fallbacks finais de `FilesController::preview()` só rodam com o fallback local ligado.

## 9.1 Azure fora do ar: salvar não falha, a tela não cai

**Ao salvar** (`PendingUploads`, ligado por `SICODE_STORAGE_CONTINGENCY=true`, o padrão). Se o Azure não responder, ou recusar por container, credencial ou permissão, o documento vai para `storage/app/azure-pending/{disco}/{caminho}` no servidor:
- o registro do banco já nasce com o disco e o caminho definitivos; não há tabela de fila nem ajuste depois do envio;
- enquanto espera, é a versão que vale: abre, baixa, entra no ZIP, pode ser substituída, renomeada e excluída. A miniatura só é gerada depois do envio;
- `sicode:storage-sync` roda a cada 5 minutos. A cópia do servidor só sai depois de o Azure confirmar o tamanho (o conteúdo vai com MD5). Nunca apaga nada no container;
- versão nova salva com a antiga ainda na fila também entra na fila, para a antiga não prevalecer;
- espera acima de 60 minutos avisa os superadministradores, no máximo uma vez por dia. Consulta: `php artisan sicode:storage-sync --list`.

É a única exceção à trava do disco local (`SICODE_STORAGE_LOCAL_FALLBACK=false`), é temporária e fica no log. Não vale para o modo somente leitura, que não é queda. **Exige o agendador (`schedule:run`) ativo** e o mesmo usuário do PHP-FPM. A pasta é dado de produção: não limpar, não apagar no deploy e incluir no backup. Com mais de um servidor web, ela precisa ser compartilhada.

**Na tela** (`StorageOutage`, código `D{UF}-912`): a foto do usuário cai para a imagem padrão, o Gerenciador de arquivos mostra "Não verificado" (e não "não localizado"), e o download de um documento que só está no Azure responde 503 com o código do erro. Queda de rede é lembrada por 30 s para todos: sem isso, cada tela esperaria o tempo limite e ocuparia o servidor. Código de tela usa `FileStorageService::available()` (`null` = não deu para saber); quem grava, apaga ou confere usa `exists()`.

**Miniaturas.** Excluir um `File` (em qualquer tela) ou substituir o arquivo apaga a miniatura do armazenamento; nas evidências, `deletePhysical()` faz o mesmo. Miniatura que não puder ser removida vai para o log e não impede a exclusão. As que sobraram de exclusões anteriores a 2026-12-16 continuam em `thumbnails/`.

## 10. Histórico

| Data | O que |
|---|---|
| 2026-12-01 | Driver `azure-blob` (Shared Key), discos, apelidos e fallback, `sicode:storage-probe`, testes no Azurite. |
| 2026-12-01 | Autenticação Entra ID: service principal com certificado (PS256) e identidade gerenciada; token em cache criptografado; SAS de delegação de usuário; modo de URL `proxy` (rota autenticada); trava do disco local; diagnóstico de rede/TLS/token/autorização; 22 testes novos de autenticação (vetores do SDK oficial) e 4 de feature. |
| 2026-12-15 | Revisão para a homologação do SP: modo somente leitura, isolamento ES × SP, PHP 8.2, assinatura opcional pelo OpenSSL externo, validade e aviso do certificado, cache do token por ambiente, conferência de integridade, entrega em fluxo com Range, URL proxy presa ao usuário, log estruturado, probe `--certificate/--auth/--path/--verify/--write-test` e telas de evidência. **Nada foi executado no Azure real.** |
| 2026-12-16 | Homologação no servidor do SP (`php84`): certificado, token, RBAC de listagem e rede funcionaram. Corrigidos o `--discover` (import ausente do `AzureBlobAdapter`), os contadores e os códigos de saída; criados `--azure-only` e `--simulate-aliases`; fase híbrida com preferência pela cópia local mais nova; substituição com o mesmo nome na fase 3 não apaga mais o arquivo novo; miniatura e renomeação em somente leitura. **Leitura de documento real no Azure ainda não confirmada.** |
| 2026-12-16 | Contingência: upload com o Azure fora espera no servidor e o `sicode:storage-sync` envia depois. Falha do armazenamento vira aviso com código (`D{UF}-912`) e não derruba a página. Miniatura apagada junto com o arquivo. |
