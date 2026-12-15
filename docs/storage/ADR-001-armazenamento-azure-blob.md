# ADR-001: Armazenamento de documentos no Azure Blob com autenticação Entra ID

- **Status:** aceito
- **Data:** 2026-12-01
- **Contexto do código:** `app/Services/Files/Azure/`, `app/Providers/AzureBlobStorageServiceProvider.php`, `FileStorageService`

## Contexto

Os documentos de negócio (anexos, evidências, documentos do Jurídico, miniaturas) saíram do disco do servidor e foram copiados com AzCopy para o Azure Blob, mantendo a estrutura relativa. O banco guarda `disk` = `null`/`local`/`public` e o caminho relativo, e não deve ser reescrito em massa. O SICODE roda on-premises (servidor da EDP, PHP 8.4, Laravel 13) e deve migrar depois para o Azure App Service. A conta de armazenamento tende a ter Private Endpoint e, por política de segurança, não deve depender da chave administrativa da conta.

## Decisões

1. **Cliente REST próprio, sem SDK.** O adaptador Flysystem oficial depende de `microsoft/azure-storage-blob`, abandonado. O cliente (portado do módulo FIL do SICODE2027 e revisado contra a documentação e o SDK oficial) usa só Guzzle e OpenSSL, já presentes no projeto. Não depende de Azure CLI nem de Redis.
2. **Autenticação como estratégia explícita** (`AZURE_STORAGE_AUTH_MODE`): `shared_key` (desenvolvimento/Azurite), `service_principal_certificate` (on-premises) e `managed_identity` (App Service). **Sem fallback automático**: configuração incompleta é erro. Uma troca silenciosa para a chave da conta esconderia falha de segurança.
3. **Certificado, não segredo**, no on-premises: client credentials com client assertion assinado pela chave privada, que não sai do servidor. **PS256** (o que a documentação normativa do Entra ID pede), com RSA-PSS implementado em PHP sobre o RSA do OpenSSL, porque o `openssl_sign` não tem PSS e não queremos dependência nova. RS256 fica como alternativa configurável.
4. **Token no cache do Laravel, criptografado com a `APP_KEY`**, renovado 5 min antes do vencimento, com `Cache::lock` contra pedidos simultâneos. Funciona com o store que o ambiente tiver.
5. **URLs por rota autenticada (`proxy`) como padrão.** Com Private Endpoint o navegador do usuário não alcança o Storage, e a rota do SICODE (assinada, com validade e só para usuário logado) funciona em qualquer rede. A SAS direta continua disponível (`sas`): com Entra ID é **SAS de delegação de usuário**, nunca assinada com a chave da conta, e sempre só de leitura.
6. **Compatibilidade pelos apelidos de disco**, não por migração de dados: `local`/`public` gravados no banco viram `azure_local`/`azure_public`, cada um com o prefixo do container. Os arquivos novos vão para o disco `azure`, que grava o nome real no registro.
7. **Trava do disco local:** com `SICODE_STORAGE_LOCAL_FALLBACK=false`, um documento de negócio que resolveria para disco local gera erro, em vez de ser lido ou gravado em silêncio no servidor. O armazenamento operacional (temporário do Livewire, exportações, cache, sessão, logs) continua local.
8. **Fase só de leitura no driver** (`AZURE_STORAGE_READ_ONLY`, 2026-12-15): a recusa de gravar e apagar fica no adaptador, não nas telas, para valer para qualquer chamador. Permite abrir o histórico do SP com rollback sem perda.
9. **Isolamento ES × SP na aplicação** (2026-12-15): a identidade enxerga os dois containers, então o disco recusa o container da outra região. Uma identidade por região é a melhoria futura.
10. **Assinatura pelo OpenSSL externo é opcional** (2026-12-15): existe porque foi a rota homologada no servidor. Sem troca automática entre as duas.

## Consequências

- Mudar do on-premises para o App Service é só configuração.
- A chave da conta pode ser desabilitada no Azure assim que nenhum ambiente usar `shared_key`.
- Menor privilégio: Storage Blob Data Contributor no container; Storage Blob Delegator na conta só se o modo de URL for `sas`.
- O modo `proxy` passa o download pelo servidor (mais tráfego no SICODE). Se o Storage for alcançável pelos usuários e o volume pesar, trocar para `sas` muda só a configuração.
- O certificado vence: renovação documentada em `IMPLANTACAO_AZURE_BLOB.md`, com aviso a 60, 30, 15 e 7 dias.
- As telas que liam `storage/` direto foram corrigidas (ver `AZURE_BLOB.md` §9).

## Alternativas descartadas

- **SDK/adaptador oficial do Flysystem:** pacote abandonado e incompatível com as versões atuais.
- **Client secret:** segredo compartilhável e de rotação manual; o certificado mantém a chave privada só no servidor.
- **Fallback automático entre modos:** mascara erro de configuração e pode reativar a chave administrativa sem ninguém perceber.
- **Migração em massa dos caminhos no banco:** arriscada e desnecessária com os apelidos e prefixos.
