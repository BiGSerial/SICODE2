# Implantação do Azure Blob no SICODE2

Passo a passo para ligar o SICODE ao Blob. Detalhes técnicos em [AZURE_BLOB.md](AZURE_BLOB.md). **Nenhum valor real de credencial vai para o Git nem para este documento.**

> **Antes de tudo: versão do PHP.** Esta branch é Laravel 13 e **não roda em PHP 8.2.4** (exige 8.4). Confira no servidor com `php -v` e no PHP-FPM. O módulo do Azure é compatível com 8.2 e foi testado com o Laravel 10 da develop, então há dois caminhos: servidor em 8.4 com esta branch, ou levar só o módulo para a develop.

## Parte A: on-premises (servidor da EDP), service principal com certificado

Ambiente: conta `sicoddevst01`, containers `sicode-sp` e `sicode-es`, aplicação `sicode-br-onprem-storage-dev`. Já homologado pela EDP em 2026-12: obtenção do token e listagem dos dois containers. **Ainda não homologado:** leitura de arquivo, escrita, exclusão, URLs, driver do Laravel e PHP-FPM.

### A1. No Azure (equipe de nuvem/segurança)

1. **App Registration** com o certificado **público** cadastrado em *Certificates & secrets*. Sem *client secret*.
2. **RBAC no container:** Storage Blob Data Contributor. Durante a fase só de leitura, Storage Blob Data Reader bastaria. Storage Blob Delegator na conta só para `AZURE_STORAGE_URL_MODE=sas`.
3. **Storage Account:** containers privados, acesso anônimo desabilitado, TLS 1.2 ou maior. Soft delete recomendado.
4. **Rede:** o servidor resolve `sicoddevst01.blob.core.windows.net` para o IP privado e alcança `login.microsoftonline.com` em 443. Use sempre o nome oficial, nunca IP nem `privatelink`.

### A2. No servidor

- PHP com `openssl`, `curl`, `mbstring`, `simplexml` e `fileinfo`; relógio sincronizado (chrony); CA corporativa no trust store, se houver inspeção TLS.
- Certificado em `/etc/sicode/certs/azure-storage.crt` e chave em `/etc/sicode/certs/azure-storage.key`, legíveis pelo usuário `apache`. **Não copiar para o projeto nem mudar as permissões atuais.**
- Com `AZURE_OPENSSL_BINARY`, `proc_open` não pode estar em `disable_functions` do PHP-FPM. Se estiver, deixe a variável vazia: a assinatura é feita no PHP.
- **Redis** (`AZURE_TOKEN_CACHE_STORE=redis`): precisa do store `redis` em `config/cache.php` e de `REDIS_*` no `.env`. ES e SP podem dividir o mesmo Redis. Sem Redis, deixe vazio: vale o cache padrão, que no servidor precisa ser gravável pelo `apache`.
- Rode os comandos como o usuário do PHP-FPM (`sudo -u apache`): como root, o teste passaria mesmo sem o `apache` conseguir ler a chave, e deixaria cache e log com dono errado.

### A3. Configuração do SICODE SP (fase 2: só autenticação, nada muda para o usuário)

```dotenv
AZURE_STORAGE_AUTH_METHOD=certificate
AZURE_STORAGE_ACCOUNT=sicoddevst01
AZURE_STORAGE_CONTAINER=sicode-sp
AZURE_STORAGE_ENDPOINT=https://sicoddevst01.blob.core.windows.net
AZURE_STORAGE_KEY=

AZURE_TENANT_ID=<Directory (tenant) ID>
AZURE_CLIENT_ID=<Application (client) ID>
AZURE_CERT_PATH=/etc/sicode/certs/azure-storage.crt
AZURE_KEY_PATH=/etc/sicode/certs/azure-storage.key
AZURE_OPENSSL_BINARY=/usr/local/ssl/bin/openssl

AZURE_TOKEN_CACHE_STORE=redis
AZURE_TOKEN_REFRESH_MARGIN=300
AZURE_STORAGE_CONNECT_TIMEOUT=10
AZURE_STORAGE_TIMEOUT=60
AZURE_CERT_ALERT_DAYS=60,30,15,7

AZURE_STORAGE_URL_MODE=proxy
AZURE_STORAGE_URL_TTL=3600

AZURE_STORAGE_PREFIX=
AZURE_STORAGE_LOCAL_PREFIX=
AZURE_STORAGE_PUBLIC_PREFIX=public

AZURE_STORAGE_READ_ONLY=true
SICODE_RULESET=sp
SICODE_STORAGE_STATE=sp
SICODE_FILES_DISK=local
SICODE_FILES_DISK_SP=local
SICODE_EVIDENCE_DISK_SP=local
SICODE_STORAGE_ALIAS_LOCAL=
SICODE_STORAGE_ALIAS_PUBLIC=
SICODE_STORAGE_LOCAL_FALLBACK=true
```

`FILESYSTEM_DISK` continua `local` em todas as fases. Se a instância usa `SESSION_*`, banco etc., nada disso muda.

### A4. Configuração do SICODE ES (só depois do SP validado)

O mesmo bloco, trocando apenas:

```dotenv
AZURE_STORAGE_CONTAINER=sicode-es
SICODE_RULESET=es
SICODE_STORAGE_STATE=es
SICODE_FILES_DISK=local
SICODE_FILES_DISK_ES=local
SICODE_EVIDENCE_DISK_ES=local
```

Confirme os prefixos do ES com `--discover`: a cópia pode ter ido para outra pasta. Com o container do SP, a instância ES recusa abrir o disco (e vice-versa).

## Fases e rollback

Depois de **qualquer** mudança no `.env`:

```bash
sudo -u apache php artisan config:cache
sudo -u apache php artisan queue:restart
sudo systemctl reload php-fpm
```

| Fase | O que muda | Rollback |
|---|---|---|
| 1. Código | Deploy do código, sem nenhuma variável do Azure. Tudo segue no disco do servidor | Voltar o código |
| 2. Autenticação | Bloco A3. Apelidos vazios: o usuário não percebe nada | Remover as variáveis `AZURE_*` |
| 3. Leitura do SP | `SICODE_STORAGE_ALIAS_LOCAL=azure_local` e `SICODE_STORAGE_ALIAS_PUBLIC=azure_public`. Continua `READ_ONLY=true` e `LOCAL_FALLBACK=true` | Esvaziar os dois apelidos. **Nada se perde:** os uploads da fase ficaram no servidor |
| 4. Novos uploads | `AZURE_STORAGE_READ_ONLY=false`, `SICODE_FILES_DISK_SP=azure`, `SICODE_EVIDENCE_DISK_SP=azure` | Ver abaixo: há arquivos que só existem no Azure |
| 5. ES | Fases 2 a 4 com o bloco A4 | Igual |

`SICODE_STORAGE_LOCAL_FALLBACK=false` só depois da fase 4 estável **e** de o probe não apontar nenhum arquivo fora do Blob. Não apague os arquivos do servidor antes disso.

### Fase 2: validar a autenticação e os arquivos

```bash
cd <pasta do SICODE SP>
sudo -u apache php artisan config:clear
sudo -u apache php artisan sicode:storage-probe --certificate
sudo -u apache php artisan sicode:storage-probe --auth
sudo -u apache php artisan sicode:storage-probe --discover --sample=100
sudo -u apache php artisan sicode:storage-probe --path="sp/arquivos/PROJETO/<arquivo>.pdf"
sudo -u apache php artisan sicode:storage-probe --verify --per-type=3
```

Passe para a fase 3 quando `--certificate` mostrar CN `sicode-br-onprem-storage-dev` e SHA-1 `C62150BCDA5A1FA0A0A509BEACFEB8896BA2E3A8`, `--auth` disser que o token está no cache e `--verify` terminar com saída 0 e o container `sicode-sp` em todas as linhas. O caminho do `--path` é o da coluna `path` do banco.

### Fase 3: abrir os documentos históricos pelo SICODE

1. Ligue os dois apelidos e aplique.
2. `sicode:storage-probe --sample=100`: "o SICODE lê hoje de" deve mostrar `azure_local`/`azure_public`.
3. **No navegador** (é o que prova o PHP-FPM): abrir e baixar PDF, JPG, PNG, XLSX e DOCX antigos, miniaturas, evidências de reclamação e de cancelamento, documentos do Jurídico e um ZIP.
4. Fazer um upload e abri-lo: deve funcionar e ficar no servidor.
5. Entrar com um usuário de parceira e confirmar que só vê o que já via.
6. Acompanhar os erros: `grep "azure-blob:" storage/logs/laravel.log | tail`.

### Fase 4: novos uploads no Azure

Com `AZURE_STORAGE_READ_ONLY=false` aplicado e **antes** de trocar `SICODE_FILES_DISK_SP`:

```bash
sudo -u apache php artisan sicode:storage-probe --write-test
```

Os arquivos criados durante a fase 3 continuam no servidor e são achados pelo fallback, por isso ele fica ligado. Copiá-los para o Blob é uma tarefa separada.

**Rollback da fase 4.** Arquivos gravados nessa fase existem **só no Azure**. Volte `SICODE_FILES_DISK_SP` e `SICODE_EVIDENCE_DISK_SP` para `local` e ligue `AZURE_STORAGE_READ_ONLY=true`, mas **mantenha as credenciais e os apelidos**: é a fase 3, os novos passam ao servidor e tudo continua abrindo. Só esvazie os apelidos ou as credenciais depois de trazer esses arquivos de volta. Para saber quantos são:

```sql
SELECT disk, COUNT(*) FROM files WHERE disk LIKE 'azure%' GROUP BY disk;
SELECT disk, COUNT(*) FROM evidence_files WHERE disk LIKE 'azure%' GROUP BY disk;
SELECT disk, COUNT(*) FROM legal_demand_files WHERE disk LIKE 'azure%' GROUP BY disk;
```

## Rotação do certificado (sem parada)

1. Gere o novo par em arquivos **com outro nome** em `/etc/sicode/certs/` e cadastre o público no App Registration, **sem remover o antigo**: os dois valem ao mesmo tempo.
2. Aponte `AZURE_CERT_PATH` e `AZURE_KEY_PATH` para os novos, rode `config:cache` e recarregue o PHP-FPM e a fila.
3. Confira com `--certificate` e `--auth`.
4. Remova o antigo do App Registration só depois de ES e SP validados. O token já emitido segue válido até vencer (cerca de 1 h).

O aviso sai sozinho a 60, 30, 15 e 7 dias do vencimento (o atual vence em 27/11/2027). Para consultar: `php artisan sicode:azure-certificate-check --dry-run`.

## Problemas comuns

| Sintoma no diagnóstico | Causa provável |
|---|---|
| `DNS não resolveu` | Zona `privatelink` não configurada no DNS do servidor |
| `HTTPS/TLS falhou` | Firewall/proxy, ou CA corporativa fora do trust store |
| `AADSTS700027` | Certificado não cadastrado no App Registration ou chave errada |
| `AADSTS700016` | `AZURE_CLIENT_ID` errado ou app em outro tenant |
| `AADSTS90002` | `AZURE_TENANT_ID` errado |
| `AuthorizationPermissionMismatch` (403) | Falta o papel Storage Blob Data Contributor/Reader no container |
| `AuthorizationFailure` (403) | Firewall da conta ou Private Endpoint barrando o servidor |
| `InvalidAuthenticationInfo` (401) | Token de outro tenant/recurso, ou relógio errado |
| `não aponta para um arquivo legível` no navegador, mas não no terminal | O terminal rodou como root; o `apache` não lê a chave (ou o SELinux barrou) |
| `AZURE_OPENSSL_BINARY falhou ao assinar` | Chave com senha, sem permissão para o `apache` ou biblioteca do OpenSSL 3 não encontrada pelo PHP-FPM. Deixar a variável vazia assina pelo PHP |
| `container … é de outra região` | `AZURE_STORAGE_CONTAINER` não combina com `SICODE_STORAGE_STATE` |
| `cache do token não está guardando` | Redis fora do ar ou store inexistente em `config/cache.php` |
| SAS: 403 no `user_delegation_key` | Falta Storage Blob Delegator na conta (só modo `sas`) |

## Parte B: Azure App Service, identidade gerenciada

1. App Service → *Identity* → *System assigned* → **On** (ou associar uma *User assigned*).
2. RBAC no container `sicode-sp`: **Storage Blob Data Contributor** para a identidade do App Service (e Storage Blob Delegator na conta só se usar `URL_MODE=sas`).
3. Rede: App Service com *VNet integration* e DNS privado resolvendo o Private Endpoint do Storage.
4. *Configuration → Application settings* (mesmas linhas da A3, trocando a autenticação):
   ```dotenv
   AZURE_STORAGE_AUTH_MODE=managed_identity
   AZURE_MANAGED_IDENTITY_CLIENT_ID=          # vazio = system-assigned; client id da user-assigned
   AZURE_TENANT_ID=
   AZURE_CLIENT_ID=
   AZURE_CLIENT_CERTIFICATE_PATH=
   AZURE_CLIENT_PRIVATE_KEY_PATH=
   ```
   `IDENTITY_ENDPOINT` e `IDENTITY_HEADER` são definidos pelo App Service; não configurar à mão. Nenhum certificado, chave ou segredo no App Service.
5. `php artisan sicode:storage-probe --discover` pelo console (SSH/Kudu) e a mesma conferência no navegador.

Nenhuma alteração de código entre a Parte A e a Parte B: só configuração.

## Parte C: desenvolvimento (Azurite)

```bash
docker run -d --name sicode-azurite --network <rede-da-stack> --network-alias azurite \
  mcr.microsoft.com/azure-storage/azurite azurite-blob --blobHost 0.0.0.0 --skipApiVersionCheck --loose
```
`.env`: `AZURE_STORAGE_AUTH_MODE=shared_key`, `AZURE_STORAGE_ACCOUNT=devstoreaccount1`, a chave pública do emulador (documentação do Azurite) em `AZURE_STORAGE_KEY`, `AZURE_STORAGE_ENDPOINT=http://azurite:10000/devstoreaccount1`. Criar o container: `Storage::disk('azure')->getAdapter()->client()->ensureContainer()`.
