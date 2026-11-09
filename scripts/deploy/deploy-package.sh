#!/usr/bin/env bash
# Deploy por pacote: empacota os arquivos alterados desde o último merge, sobe 3 arquivos por SFTP
# (pacote, manifest, assinatura) e o marcador .ready; o servidor aplica (ver server/ e README.md).
# Sem --apply só monta e mostra o pacote (nada é enviado).
set -euo pipefail

HOST="edpbr1204.edp.pt"
SFTP_USER="deploy_sicode"
CFG="${XDG_CONFIG_HOME:-$HOME/.config}/sicode-deploy"
EXCLUDE_RE='^(vendor|node_modules|storage|tests)/|(^|/)\.env|(^|/)\.git(/|$)|^\.deploy'

GREEN='\033[0;32m'; YELLOW='\033[1;33m'; RED='\033[0;31m'; NC='\033[0m'
usage() {
  cat <<U
Uso: $0 <qa|prod|sp> [fast|full] [database] [--apply] [--force] [--from REF]
  fast    app, resources, routes (+ database) e appver.json  [padrão]
  full    todos os alterados, exceto .env, vendor, node_modules, storage, tests
  --apply envia de verdade (sem isso, só monta o pacote)
  --force o servidor substitui mesmo se o arquivo remoto for mais novo
  --from  commit base (padrão: 1º pai do último merge do HEAD)
Senha: SICODE_SFTP_PASS, $CFG/pass (chmod 600) ou prompt.
Assinatura: chave em $CFG/sign_key (ssh-keygen -t ed25519).
U
  exit 1
}

ENVN="" PROFILE="fast" SYNC_DB=false APPLY=false MODE="only-newer" FROM=""
POS=()
while [[ $# -gt 0 ]]; do
  case "$1" in
    --apply) APPLY=true ;;
    --force) MODE="force" ;;
    --from)  FROM="${2:?--from exige um commit}"; shift ;;
    -h|--help) usage ;;
    *) POS+=("$(echo "$1" | tr '[:upper:]' '[:lower:]')") ;;
  esac
  shift
done
for a in "${POS[@]}"; do
  case "$a" in
    fast|full) PROFILE="$a" ;;
    database)  SYNC_DB=true ;;
    qa|prod|sp) ENVN="$a" ;;
    *) usage ;;
  esac
done
[[ -z "$ENVN" ]] && usage

ROOT=$(git rev-parse --show-toplevel); cd "$ROOT"

if [[ -z "$FROM" ]]; then
  MERGE=$(git log --merges -1 --format=%H HEAD)
  [[ -z "$MERGE" ]] && { echo -e "${RED}Nenhum merge em HEAD; use --from REF${NC}"; exit 1; }
  FROM="${MERGE}^1"
  echo -e "Último merge: ${YELLOW}$(git log -1 --format='%h %s' "$MERGE")${NC}"
fi
FROM_SHA=$(git rev-parse --verify "$FROM")
echo -e "Intervalo:    ${YELLOW}${FROM_SHA:0:8}..$(git rev-parse --short=8 HEAD)${NC}"

want() {
  local f="$1"
  [[ "$f" =~ $EXCLUDE_RE ]] && return 1
  [[ "$PROFILE" == "full" ]] && return 0
  [[ "$f" =~ ^(app|resources|routes)/ ]] && return 0
  [[ "$SYNC_DB" == true && "$f" =~ ^database/ ]] && return 0
  return 1
}

WORK=$(mktemp -d); LIST="$WORK/list.0"; : > "$LIST"
trap 'rm -rf "$WORK"' EXIT
while IFS= read -r -d '' f; do want "$f" && printf '%s\0' "$f" >> "$LIST"; done \
  < <(git diff --name-only -z --no-renames --diff-filter=ACMT "$FROM_SHA" HEAD)
[[ "$PROFILE" == "fast" && -f appver.json ]] && printf 'appver.json\0' >> "$LIST"
N=$(tr -cd '\0' < "$LIST" | wc -c)
[[ "$N" -eq 0 ]] && { echo -e "${GREEN}Nenhum arquivo a enviar.${NC}"; exit 0; }

git diff --name-only -z --no-renames --diff-filter=D "$FROM_SHA" HEAD | tr '\0' '\n' | while read -r f; do
  want "$f" && echo "  removido no git (não será apagado no servidor): $f"
done || true
git status --porcelain -z | tr '\0' '\n' | cut -c4- | grep -Fxf <(tr '\0' '\n' < "$LIST") \
  | sed 's/^/  ATENÇÃO, não commitado e será enviado: /' || true

ID="$(date +%Y%m%d-%H%M%S)-$(git rev-parse --short HEAD)"
PKG="$WORK/$ID.tar.gz"; MAN="$WORK/$ID.manifest"
tar -czf "$PKG" --null -T "$LIST"
xargs -0 -a "$LIST" sha256sum > "$MAN"
SIG=""
if [[ -f "$CFG/sign_key" ]]; then
  ssh-keygen -Y sign -q -f "$CFG/sign_key" -n sicode-deploy "$MAN"; SIG="$MAN.sig"
else
  echo -e "${YELLOW}Sem $CFG/sign_key: pacote não será assinado.${NC}"
fi
echo -e "Pacote ${GREEN}$ID${NC}: $N arquivo(s), $(du -h "$PKG" | cut -f1) | destino /$ENVN | modo $MODE"

if [[ "$APPLY" != true ]]; then
  if [[ -n "${SICODE_PACKAGE_OUT:-}" ]]; then # só para testes: guarda o pacote localmente
    mkdir -p "$SICODE_PACKAGE_OUT"; printf 'mode=%s\n' "$MODE" > "$WORK/$ID.ready"
    cp "$PKG" "$MAN" "$WORK/$ID.ready" ${SIG:+"$SIG"} "$SICODE_PACKAGE_OUT"/
  fi
  echo -e "${GREEN}Simulação: nada enviado.${NC} Use --apply."; exit 0
fi

PASS="${SICODE_SFTP_PASS:-}"
[[ -z "$PASS" && -f "$CFG/pass" ]] && PASS=$(<"$CFG/pass")
[[ -z "$PASS" ]] && { read -rsp "Senha de $SFTP_USER: " PASS; echo; }
esc=${PASS//\\/\\\\}; esc=${esc//\"/\\\"}
printf 'mode=%s\n' "$MODE" > "$WORK/$ID.ready"

lftp_run() { # $1 = comandos
  local s; s=$(umask 077; mktemp)
  cat > "$s" <<L
set cmd:fail-exit yes
set net:max-retries 2
set net:timeout 20
set xfer:use-temp-file yes
set xfer:temp-file-name ".in.*"
set sftp:connect-program "ssh -a -x -F $CFG/ssh_config"
open -u "$SFTP_USER","$esc" sftp://$HOST
cd /incoming/$ENVN
$1
bye
L
  lftp -f "$s" 2>&1 | sed -E 's#(sftp://[^:@/]+):[^@]*@#\1:***@#'; local rc=${PIPESTATUS[0]}
  rm -f "$s"; return "$rc"
}

START=$(date +%s)
UP="put \"$PKG\"; put \"$MAN\";"
[[ -n "$SIG" ]] && UP+=" put \"$SIG\";"
UP+=" put \"$WORK/$ID.ready\""
lftp_run "$UP"
echo -e "Enviado em $(( $(date +%s) - START ))s. Aguardando o servidor aplicar..."

for _ in $(seq 1 20); do
  sleep 3
  if OUT=$(lftp_run "cat $ID.result" 2>/dev/null) && grep -q '^RESULT:' <<< "$OUT"; then
    echo "$OUT"
    grep -q '^RESULT: OK' <<< "$OUT" && { echo -e "${GREEN}✅ Aplicado em $(( $(date +%s) - START ))s${NC}"; exit 0; }
    echo -e "${RED}Falha ao aplicar no servidor.${NC}"; exit 1
  fi
done
echo -e "${YELLOW}Sem resposta do servidor ainda; confira /incoming/$ENVN/$ID.result${NC}"; exit 2
