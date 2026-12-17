# Implantação do Azure Blob no SICODE2

Passo a passo para ligar o SICODE ao Blob. Detalhes técnicos em [AZURE_BLOB.md](AZURE_BLOB.md). **Nenhum valor real de credencial vai para o Git nem para este documento.**

> **PHP.** Esta branch é Laravel 13 e exige PHP 8.4. No servidor do SP use sempre `php84`, e confirme que o PHP-FPM do site também é o 8.4.

## Parte A: on-premises (servidor da EDP), service principal com certificado

Ambiente: conta `sicoddevst01`, containers `sicode-sp` e `sicode-es`, aplicação `sicode-br-onprem-storage-dev`. Já homologado em 2026-12 pelo Laravel, com `php84`: certificado, token em cache `file`, Private Endpoint, TLS e listagem do `sicode-sp`. **Ainda não homologado:** leitura de documento, escrita, exclusão, rota proxy no navegador e PHP-FPM.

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

### A3. Configuração do SICODE SP (fase 1: homologação isolada, nada muda para o usuário)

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

AZURE_TOKEN_CACHE_STORE=file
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
SICODE_EVIDENCE_DISK=local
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
cd /dados/sites/ftpcip/sicode_sp
sudo -u apache php84 artisan config:cache
sudo -u apache php84 artisan queue:restart
systemctl list-units 'php*fpm*'          # mostra o nome do serviço do PHP 8.4
sudo systemctl reload <serviço do PHP 8.4>
```

Valores exatos de cada fase: [AZURE_BLOB.md §4.1](AZURE_BLOB.md).

| Fase | O que muda | Rollback |
|---|---|---|
| 1. Homologação isolada | Bloco A3, com apelidos vazios e **`SICODE_STORAGE_LOCAL_FALLBACK=true`**. O SICODE só usa o servidor; o Azure é consultado só pelo Artisan | Remover as variáveis `AZURE_*` |
| 2. Leitura híbrida | `SICODE_STORAGE_ALIAS_LOCAL=azure_local`, `SICODE_STORAGE_ALIAS_PUBLIC=azure_public` | Esvaziar os dois apelidos. **Nada se perde:** o que foi gravado na fase ficou no servidor |
| 3. Escrita no Azure | `AZURE_STORAGE_READ_ONLY=false`; `SICODE_FILES_DISK`, `SICODE_FILES_DISK_SP`, `SICODE_EVIDENCE_DISK` e `SICODE_EVIDENCE_DISK_SP` = `azure` | Voltar à configuração da fase 2, **mantendo credenciais e apelidos**: há arquivos que só existem no Azure |
| 4. Concluída | `SICODE_STORAGE_LOCAL_FALLBACK=false` | `SICODE_STORAGE_LOCAL_FALLBACK=true` |

O ES repete as quatro fases com o bloco A4, depois do SP.

### Fase 1: conferir os arquivos sem tocar na operação

```bash
cd /dados/sites/ftpcip/sicode_sp
sudo -u apache php84 artisan config:clear
sudo -u apache php84 artisan sicode:storage-probe --certificate
sudo -u apache php84 artisan sicode:storage-probe --auth
# os arquivos do banco estão no Azure? (sem apelidos, sem avaliar a aplicação)
sudo -u apache php84 artisan sicode:storage-probe --discover --azure-only --sample=100 --read=5
# conteúdo: compara com o original do servidor e com o SHA-256 do banco
sudo -u apache php84 artisan sicode:storage-probe --verify --azure-only --sample=100 --per-type=3
# um arquivo específico, pela coluna `path` do banco
sudo -u apache php84 artisan sicode:storage-probe --azure-only --path="arquivos/PROJETO/<arquivo>.pdf"
# de onde cada um abriria na fase 2, sem ligar nada
sudo -u apache php84 artisan sicode:storage-probe --simulate-aliases --sample=100
echo $?      # 0 sem problemas, 1 pontos a conferir, 2 configuração inválida
```

Se `config:cache` estava em uso, rode-o de novo no fim. Passe para a fase 2 quando:
- nenhum registro estiver com erro, não verificado ou divergente sem explicação;
- os ausentes no Azure existirem no servidor (uploads posteriores à cópia);
- a simulação não mostrar "não abre" para nada que hoje abre.

### Fase 2: abrir os documentos históricos pelo SICODE

1. Ligue os dois apelidos e aplique. O diagnóstico deve dizer `fase: 2 (leitura híbrida)`.
2. `sicode:storage-probe --sample=100`: a seção 2 mostra quantos abrem do Azure, por fallback e por serem mais novos no servidor.
3. **No navegador** (é o que prova o PHP-FPM): abrir e baixar PDF, JPG, PNG, XLSX e DOCX antigos, miniaturas, evidências de reclamação e de cancelamento, documentos do Jurídico e um ZIP.
4. Fazer um upload, substituí-lo e abri-lo: deve aparecer a versão nova, gravada no servidor. Repetir a substituição com um documento antigo.
5. Entrar com um usuário de parceira e confirmar que só vê o que já via.
6. Acompanhar os erros: `grep "azure-blob:" storage/logs/laravel.log | tail`.

Se o Azure ficar fora do ar nesta fase, os documentos não abrem: volte esvaziando os apelidos.

### Fase 3: novos arquivos no Azure

Com `AZURE_STORAGE_READ_ONLY=false` aplicado e **antes** de trocar os discos (esse intervalo tem de ser curto: com apelido ligado e sem somente leitura, upload já vai para o Azure):

```bash
sudo -u apache php84 artisan sicode:storage-probe --azure-only --write-test
```

Teste a contingência (docs/storage/AZURE_BLOB.md §9.1): com o agendador ativo, `sicode:storage-sync --list` mostra o que foi salvo durante uma queda. Antes de qualquer rollback desta fase, a lista tem de estar vazia.

Os arquivos criados nas fases 1 e 2 continuam no servidor e são achados pelo fallback. Copiá-los para o Azure é uma tarefa separada, necessária antes da fase 4.

**Rollback da fase 3.** Só esvazie os apelidos ou as credenciais depois de trazer de volta os arquivos que só existem no Azure. Para saber quantos são:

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

O aviso sai sozinho a 60, 30, 15 e 7 dias do vencimento (o atual vence em 27/11/2027). Para consultar: `php84 artisan sicode:azure-certificate-check --dry-run`.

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
| `se recusa a abrir e a salvar documentos` | `SICODE_STORAGE_LOCAL_FALLBACK=false` com apelidos vazios. Na fase 1, use `true` |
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
5. `php84 artisan sicode:storage-probe --discover` pelo console (SSH/Kudu) e a mesma conferência no navegador.

Nenhuma alteração de código entre a Parte A e a Parte B: só configuração.

## Parte C: desenvolvimento (Azurite)

```bash
docker run -d --name sicode-azurite --network <rede-da-stack> --network-alias azurite \
  mcr.microsoft.com/azure-storage/azurite azurite-blob --blobHost 0.0.0.0 --skipApiVersionCheck --loose
```
`.env`: `AZURE_STORAGE_AUTH_MODE=shared_key`, `AZURE_STORAGE_ACCOUNT=devstoreaccount1`, a chave pública do emulador (documentação do Azurite) em `AZURE_STORAGE_KEY`, `AZURE_STORAGE_ENDPOINT=http://azurite:10000/devstoreaccount1`. Criar o container: `Storage::disk('azure')->getAdapter()->client()->ensureContainer()`.
