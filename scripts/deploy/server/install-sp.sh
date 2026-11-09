#!/usr/bin/env bash
# Instalador do deploy por pacote (somente ambiente SP). Rodar no servidor com sudo disponível.
set -euo pipefail
T=$(mktemp -d); trap "rm -rf $T" EXIT
cat > $T/sicode-deploy-apply <<'__EOF_sicode-deploy-apply'
#!/usr/bin/env bash
# Aplica pacotes de deploy enviados por SFTP para /incoming/<env>/.
# Instalar em /usr/local/sbin/sicode-deploy-apply (root:root 755). Roda como ftpcip via systemd.
#
# Pacote (todos em /incoming/<env>/): <id>.tar.gz, <id>.manifest (sha256sum), <id>.manifest.sig
# (opcional se não houver allowed_signers) e, por último, <id>.ready com "mode=only-newer|force".
set -euo pipefail
umask 0002

BASE="${SICODE_DEPLOY_BASE:-/dados/sites/ftpcip}"
INCOMING="${SICODE_DEPLOY_INCOMING:-/dados/sftp-jail/incoming}"
ALLOWED="${SICODE_DEPLOY_ALLOWED_SIGNERS:-/etc/sicode-deploy/allowed_signers}"
PHP="${SICODE_DEPLOY_PHP:-/opt/remi/php84/root/usr/bin/php}"
KEEP="${SICODE_DEPLOY_KEEP:-10}"
STAGING="$BASE/.deploy-staging"
declare -A TARGET=([prod]="$BASE/sicode_es" [qa]="$BASE/sicode_es_qa" [sp]="$BASE/sicode_sp")
DENY_RE='^(vendor|node_modules|storage|tests)/|(^|/)\.env|(^|/)\.git(/|$)|^\.deploy'

die() { echo "ERRO: $*" >&2; exit 1; }

run_one() {
  local env="$1" id="$2" mode="$3"
  local dir="$INCOMING/$env" tgt="${TARGET[$env]}" S="$STAGING/$env-$id"
  echo "[$(date '+%F %T')] $env/$id mode=$mode -> $tgt"
  [[ -d "$tgt" ]] || die "destino inexistente: $tgt"
  for f in "$dir/$id.tar.gz" "$dir/$id.manifest"; do
    [[ -f "$f" && ! -L "$f" ]] || die "arquivo ausente ou inválido: $f"
  done

  rm -rf "$S"; mkdir -p "$S/tree"; chmod 700 "$S"
  # cópia privada: o que é verificado é exatamente o que é aplicado
  cp "$dir/$id.tar.gz" "$S/pkg.tar.gz"; cp "$dir/$id.manifest" "$S/manifest"

  if [[ -f "$ALLOWED" ]]; then
    [[ -f "$dir/$id.manifest.sig" && ! -L "$dir/$id.manifest.sig" ]] || die "assinatura ausente"
    cp "$dir/$id.manifest.sig" "$S/manifest.sig"
    ssh-keygen -Y verify -f "$ALLOWED" -I deploy -n sicode-deploy -s "$S/manifest.sig" < "$S/manifest" >/dev/null \
      || die "assinatura do manifest inválida"
    echo "assinatura OK"
  else
    echo "AVISO: sem $ALLOWED; autenticidade NÃO verificada (só integridade)"
  fi

  # conteúdo do tar: só arquivos regulares/diretórios, sem caminho absoluto, '..' ou itens proibidos
  tar -tvzf "$S/pkg.tar.gz" | cut -c1 | grep -qvE '^[-d]$' && die "tar com item que não é arquivo/diretório"
  tar -tzf "$S/pkg.tar.gz" > "$S/names.txt"
  grep -qE '(^/|(^|/)\.\.(/|$))' "$S/names.txt" && die "caminho inválido no tar"
  grep -v '/$' "$S/names.txt" | grep -qE "$DENY_RE" && die "tar contém caminho proibido (.env, vendor, storage...)"
  grep -v '/$' "$S/names.txt" | sort > "$S/files.txt"
  sed -E 's/^[^ ]+  //' "$S/manifest" | sort | diff -q - "$S/files.txt" >/dev/null || die "manifest não confere com o conteúdo do tar"

  tar -xzf "$S/pkg.tar.gz" -C "$S/tree" --no-same-owner --no-same-permissions
  (cd "$S/tree" && sha256sum -c --quiet "$S/manifest") || die "sha256 não confere"
  echo "$(wc -l < "$S/files.txt") arquivo(s) verificados"

  # rollback: guarda a versão atual dos arquivos que serão sobrescritos e a lista dos novos
  mkdir -p "$dir/done"
  : > "$S/existing.0"; : > "$dir/done/$id.added"
  while IFS= read -r f; do
    if [[ -e "$tgt/$f" ]]; then printf '%s\0' "$f" >> "$S/existing.0"; else echo "$f" >> "$dir/done/$id.added"; fi
  done < "$S/files.txt"
  tar -czf "$dir/done/$id.rollback.tar.gz" -C "$tgt" --null -T "$S/existing.0"

  # rsync grava em temporário e renomeia (troca atômica por arquivo); sem -t o destino fica com mtime = agora
  local ropts=(-r --no-times --no-perms --no-owner --no-group --itemize-changes)
  [[ "$mode" == "only-newer" ]] && ropts+=(--update)
  rsync "${ropts[@]}" "$S/tree/" "$tgt/"

  if [[ -f "$tgt/artisan" && -x "$PHP" ]]; then
    (cd "$tgt" && "$PHP" artisan queue:restart) || echo "AVISO: queue:restart falhou"
  fi

  mv "$dir/$id".tar.gz "$dir/$id".manifest "$dir/done/"
  [[ -f "$dir/$id.manifest.sig" ]] && mv "$dir/$id.manifest.sig" "$dir/done/"
  ls -1t "$dir"/done/*.tar.gz 2>/dev/null | grep -v rollback | tail -n +$((KEEP + 1)) | while read -r old; do
    b="${old%.tar.gz}"; rm -f "$b".tar.gz "$b".manifest "$b".manifest.sig "$b".rollback.tar.gz "$b".added
  done
  rm -rf "$S"
}

shopt -s nullglob
mkdir -p "$STAGING"
for ready in "$INCOMING"/*/*.ready; do
  env="$(basename "$(dirname "$ready")")"; id="$(basename "$ready" .ready)"
  if [[ -L "$ready" || -z "${TARGET[$env]:-}" || ! "$id" =~ ^[0-9A-Za-z._-]{1,64}$ ]]; then
    mv -f "$ready" "$ready.invalid"; continue
  fi
  mode="$(sed -n 's/^mode=//p' "$ready" | head -1)"; [[ "$mode" == "force" ]] || mode="only-newer"
  mv "$ready" "$ready.processing"
  exec 9> "$STAGING/.lock-$env"; flock -w 600 9
  res="$INCOMING/$env/$id.result"
  set +e; ( set -euo pipefail; run_one "$env" "$id" "$mode" ) > "$res.tmp" 2>&1; rc=$?; set -e
  [[ $rc -eq 0 ]] && echo "RESULT: OK" >> "$res.tmp" || echo "RESULT: FAIL" >> "$res.tmp"
  mv -f "$res.tmp" "$res"; rm -f "$ready.processing"; rm -rf "$STAGING/$env-$id"
  flock -u 9
  logger -t sicode-deploy "$env/$id rc=$rc"
done
__EOF_sicode-deploy-apply
cat > $T/sicode-deploy.service <<'__EOF_sicode-deploy.service'
[Unit]
Description=Aplica pacotes de deploy do SICODE

[Service]
Type=oneshot
User=ftpcip
Group=laravel
UMask=0002
ExecStart=/usr/local/sbin/sicode-deploy-apply
NoNewPrivileges=yes
PrivateTmp=yes
ProtectSystem=strict
ReadWritePaths=/dados/sites/ftpcip /dados/sftp-jail/incoming
__EOF_sicode-deploy.service
cat > $T/sicode-deploy.path <<'__EOF_sicode-deploy.path'
[Unit]
Description=Observa pacotes de deploy do SICODE em /incoming

[Path]
PathExistsGlob=/dados/sftp-jail/incoming/*/*.ready
Unit=sicode-deploy.service

[Install]
WantedBy=multi-user.target
__EOF_sicode-deploy.path
sudo install -m 755 -o root -g root $T/sicode-deploy-apply /usr/local/sbin/sicode-deploy-apply
sudo install -m 644 $T/sicode-deploy.service $T/sicode-deploy.path /etc/systemd/system/
sudo install -d -o ftpcip -g laravel -m 2775 /dados/sftp-jail/incoming /dados/sftp-jail/incoming/sp
sudo install -d -m 755 /etc/sicode-deploy
echo 'deploy namespaces="sicode-deploy" ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIKztHBnKcTVieI6JiUqzXxp0uzKyydSdsHTX732/u7YQ' | sudo tee /etc/sicode-deploy/allowed_signers >/dev/null
sudo chmod 644 /etc/sicode-deploy/allowed_signers
sudo systemctl daemon-reload
sudo systemctl enable --now sicode-deploy.path
systemctl is-active sicode-deploy.path
ls -ld /dados/sftp-jail/incoming/sp /usr/local/sbin/sicode-deploy-apply /etc/sicode-deploy/allowed_signers
echo "OK: instalado. Aguardando pacotes em /incoming/sp"
