# Implantação do Azure Blob no SICODE2

Passo a passo para ligar o SICODE ao Blob. Detalhes técnicos em [AZURE_BLOB.md](AZURE_BLOB.md). Exemplo com a conta `sicoddevst01` e o container `sicode-sp`; troque pelos valores do ambiente. **Nenhum valor real de credencial vai para o Git nem para este documento.**

## Parte A: on-premises (servidor da EDP), service principal com certificado

### A1. No Azure (equipe de nuvem/segurança)

1. **App Registration** (Entra ID → App registrations → New registration), ex.: `sicode-sp-storage`. Anotar o *Application (client) ID* e o *Directory (tenant) ID*.
2. **Certificado**: gerar o par no servidor (a chave privada nunca sai de lá) e subir só o certificado público:
   ```bash
   sudo install -d -m 0750 -o root -g apache /etc/sicode/azure
   cd /etc/sicode/azure
   sudo openssl req -x509 -newkey rsa:3072 -sha256 -days 365 -nodes \
        -keyout sicode-storage.key -out sicode-storage.crt -subj "/CN=sicode-sp-storage"
   sudo chown root:apache sicode-storage.* && sudo chmod 0640 sicode-storage.*
   ```
   No App Registration → *Certificates & secrets* → *Certificates* → *Upload certificate* → `sicode-storage.crt`. Não criar *client secret*. (Se a política exigir certificado da PKI corporativa, usar o PFX emitido; o SICODE aceita PEM ou PFX.)
3. **RBAC no container** (Storage account → Containers → `sicode-sp` → Access control (IAM) → Add role assignment):
   - **Storage Blob Data Contributor** para o service principal `sicode-sp-storage`.
   - Só se for usar `AZURE_STORAGE_URL_MODE=sas`: **Storage Blob Delegator** na **conta** de armazenamento.
4. **Rede**: com Private Endpoint, o DNS do servidor precisa resolver `sicoddevst01.blob.core.windows.net` para o IP privado (zona `privatelink.blob.core.windows.net`). O servidor precisa de saída HTTPS (443) para `login.microsoftonline.com` (token) e para o Blob.
5. (Recomendado) Desabilitar o Shared Key na conta, quando nenhum ambiente depender mais dele: o SICODE em modo Entra ID não usa a chave.

### A2. No servidor

1. **Pré-requisitos:** PHP 8.4 com `openssl`, `curl`, `mbstring`, `simplexml` e `fileinfo`; relógio sincronizado (NTP/chrony: o Azure recusa diferença acima de 15 min); CA corporativa no trust store do sistema, se houver inspeção TLS.
2. **Remover a rota `/info`** (`phpinfo()` aberto em `routes/web.php`) antes de pôr credenciais no `.env`.
3. **`.env`** (só as linhas do armazenamento):
   ```dotenv
   AZURE_STORAGE_AUTH_MODE=service_principal_certificate
   AZURE_STORAGE_ACCOUNT=sicoddevst01
   AZURE_STORAGE_CONTAINER=sicode-sp
   AZURE_STORAGE_ENDPOINT=
   AZURE_STORAGE_KEY=

   AZURE_TENANT_ID=<Directory (tenant) ID>
   AZURE_CLIENT_ID=<Application (client) ID>
   AZURE_CLIENT_CERTIFICATE_PATH=/etc/sicode/azure/sicode-storage.crt
   AZURE_CLIENT_PRIVATE_KEY_PATH=/etc/sicode/azure/sicode-storage.key
   AZURE_CLIENT_PRIVATE_KEY_PASSPHRASE=
   AZURE_CLIENT_ASSERTION_ALG=PS256

   AZURE_MANAGED_IDENTITY_CLIENT_ID=

   AZURE_STORAGE_URL_MODE=proxy
   AZURE_STORAGE_URL_TTL=3600

   AZURE_STORAGE_PREFIX=
   AZURE_STORAGE_LOCAL_PREFIX=
   AZURE_STORAGE_PUBLIC_PREFIX=public

   SICODE_FILES_DISK=azure
   SICODE_FILES_DISK_SP=azure
   SICODE_EVIDENCE_DISK_SP=azure
   SICODE_STORAGE_ALIAS_LOCAL=azure_local
   SICODE_STORAGE_ALIAS_PUBLIC=azure_public
   SICODE_STORAGE_LOCAL_FALLBACK=false
   SICODE_STORAGE_STATE=sp
   LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK=local
   ```
   Os apelidos **não podem ficar vazios**: os registros antigos estão gravados com `disk=local`/`public`. Com eles vazios e o fallback desligado, o SICODE dá erro em vez de procurar no disco do servidor. `SICODE_FILES_DISK_SP` e `SICODE_EVIDENCE_DISK_SP`, se existirem no `.env`, têm prioridade sobre `SICODE_FILES_DISK`.
4. **Aplicar e conferir:**
   ```bash
   php artisan config:clear
   php artisan sicode:storage-probe --sample=40 --discover    # não destrutivo
   php artisan sicode:storage-probe --write                   # escrita só em _sicode-homologacao/
   php artisan config:cache
   php artisan queue:restart                                  # os workers leem o .env novo
   ```
   Esperado: DNS com IP privado (se houver Private Endpoint), TLS válido, token obtido, listagem autorizada, amostra sem "faltando" e URL proxy gerada.
5. **No navegador:** abrir notas com anexos (download e visualização), miniaturas, evidências de reclamação e cancelamento e documentos do Jurídico; fazer um upload novo e abri-lo.

### A3. Renovação do certificado

Gerar o novo par, subir o certificado novo no App Registration **antes** de remover o antigo (os dois valem ao mesmo tempo), trocar os arquivos em `/etc/sicode/azure/`, rodar `php artisan cache:clear` (descarta o token em cache) e `sicode:storage-probe`. O diagnóstico avisa quando faltam menos de 30 dias.

### A4. Problemas comuns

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
| SAS: 403 no `user_delegation_key` | Falta Storage Blob Delegator na conta (só modo `sas`) |

## Parte B: Azure App Service, identidade gerenciada

1. App Service → *Identity* → *System assigned* → **On** (ou associar uma *User assigned*).
2. RBAC no container `sicode-sp`: **Storage Blob Data Contributor** para a identidade do App Service (e Storage Blob Delegator na conta só se usar `URL_MODE=sas`).
3. Rede: App Service com *VNet integration* e DNS privado resolvendo o Private Endpoint do Storage.
4. *Configuration → Application settings* (mesmas linhas da A2, trocando a autenticação):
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
