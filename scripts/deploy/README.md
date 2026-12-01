# Deploy por pacote (SFTP + aplicação local no servidor)

Em vez de sincronizar arquivo a arquivo (WinSCP), o cliente empacota só os arquivos alterados desde o último
merge, sobe **3 arquivos** por SFTP (`.tar.gz`, `.manifest`, `.manifest.sig`) e, por último, um marcador
`.ready`. Um serviço no servidor confere assinatura e sha256 e aplica localmente, arquivo a arquivo, com
rename atômico. A conta `deploy_sicode` deixa de escrever na aplicação: só grava em `/incoming`.

```
WSL ──(plink -raw via Netskope do Windows)──► sftp-jail/incoming/<env>/ ──systemd.path──► sicode-deploy-apply (ftpcip)
                                                                                     └─► /dados/sites/ftpcip/<pasta real>
```

| SFTP | Pasta real |
|---|---|
| `/prod` | `/dados/sites/ftpcip/sicode_es` |
| `/qa`   | `/dados/sites/ftpcip/sicode_es_qa` |
| `/sp`   | `/dados/sites/ftpcip/sicode_sp` |

## Uso (WSL)
```bash
scripts/deploy/deploy-package.sh qa fast            # monta o pacote e mostra; não envia
scripts/deploy/deploy-package.sh qa fast --apply    # envia e espera o resultado
scripts/deploy/deploy-package.sh prod full database --apply
```
Por padrão o servidor só substitui o arquivo se o do pacote for mais novo (`rsync --update`); `--force` desliga isso.
Arquivos removidos no git são apenas listados, nunca apagados no servidor.

Pré-requisitos no WSL: `~/.config/sicode-deploy/{ssh_config,known_hosts}` (túnel `plink -raw` e chave do host
fixada) e, para assinar, `ssh-keygen -t ed25519 -N '' -f ~/.config/sicode-deploy/sign_key`.

## Instalação no servidor (root/sudo) — fazer primeiro em `qa`
```bash
# 1. aplicador e units
install -m 755 -o root -g root server/sicode-deploy-apply /usr/local/sbin/sicode-deploy-apply
install -m 644 server/sicode-deploy.service server/sicode-deploy.path /etc/systemd/system/

# 2. caixa de entrada dentro da jaula (visível no SFTP como /incoming)
for e in prod qa sp; do install -d -o ftpcip -g laravel -m 2775 /dados/sftp-jail/incoming/$e; done

# 3. quem pode assinar pacotes (conteúdo de sign_key.pub do cliente)
install -d -m 755 /etc/sicode-deploy
echo 'deploy namespaces="sicode-deploy" ssh-ed25519 AAAA...' > /etc/sicode-deploy/allowed_signers
chmod 644 /etc/sicode-deploy/allowed_signers

# 4. ativar
systemctl daemon-reload && systemctl enable --now sicode-deploy.path
```
Teste: enviar um pacote para `qa` e conferir `journalctl -t sicode-deploy` e `/incoming/qa/<id>.result`.

## Fechar o acesso (só depois do teste passar)
1. **Binds somente leitura** — em `/etc/fstab` troque `none bind 0 0` por `none bind,ro 0 0` nas três linhas de
   `/dados/sftp-jail/{prod,qa,sp}` e aplique com `mount -o remount,bind,ro /dados/sftp-jail/qa` (idem prod/sp).
   O caminho real continua gravável para o aplicador.
   **Isto desliga o `deploy-sicode2` (WinSCP) e o `deploy-sicode2-sftp`.**
2. **Chave em vez de senha** — o `authorized_keys` do `deploy_sicode` fica na home real do usuário (o sshd lê
   antes do chroot). Depois de testar a chave, no `Match User deploy_sicode` use `PasswordAuthentication no`.
   Opcional: `Match Address` com a faixa de saída do Netskope.

## Rollback
Antes de aplicar, o servidor guarda em `/incoming/<env>/done/`: `<id>.rollback.tar.gz` (versões antigas dos
arquivos sobrescritos) e `<id>.added` (arquivos novos). Para voltar:
```bash
sudo -u ftpcip tar -xzf done/<id>.rollback.tar.gz -C /dados/sites/ftpcip/<pasta>
sudo -u ftpcip xargs -a done/<id>.added -I{} rm -f /dados/sites/ftpcip/<pasta>/{}
```
Mantém os últimos 10 pacotes por ambiente.

## Limites conhecidos
- A troca é atômica por arquivo; o conjunto leva milissegundos (disco local), mas não é um swap único. Para isso
  seria preciso `releases/` + symlink `current` e mudar o `DocumentRoot` de cada ambiente.
- Sem reload do `php84-php-fpm`: o opcache usa `validate_timestamps` (padrão `revalidate_freq=2`); confira no
  `php.ini` efetivo do FPM. O aplicador só roda `artisan queue:restart` (PHP 8.4). Migrations não são executadas.
- Nomes de arquivo com quebra de linha não são suportados.

## Deploy do zero por SFTP (`deploy-sicode2-sftp ... deploy`)

`scripts/deploy/deploy-sicode2-sftp` é a cópia versionada do `/home/will/bin/deploy-sicode2-sftp` (lftp). O perfil
`deploy` envia **exatamente o conteúdo do repositório** no commit atual (todo arquivo versionado, inclusive
`.env.example`; sem `vendor/`, `node_modules/` e `public/build`), sobrescrevendo. Alteração não commitada não vai (só é listada). Sem `--apply` só simula. Nada é apagado no servidor.

```bash
deploy-sicode2-sftp sp deploy           # simula
deploy-sicode2-sftp sp deploy --apply   # envia para /sp
```
No servidor, depois: `cp .env.example .env` (1ª vez, e preencher), `composer install --no-dev --optimize-autoloader`,
`npm ci && npm run build`, `php artisan key:generate` e `storage:link` (1ª vez), `migrate --force`, `optimize`,
`queue:restart`. Exige PHP 8.4, Composer e Node no servidor, com acesso aos pacotes.
