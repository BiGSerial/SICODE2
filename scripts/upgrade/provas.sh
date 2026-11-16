#!/usr/bin/env bash
# Stack de PROVAS do upgrade: PHP 8.4 (versão do servidor) + banco sicode_upgrade (cópia da produção).
# Convive com a stack de dev do worktree (orca-worktree-setup.sh); usa o mesmo código e o mesmo vendor.
#
#   scripts/upgrade/provas.sh up       sobe (1ª vez builda a imagem PHP 8.4, alguns minutos)
#   scripts/upgrade/provas.sh down     derruba
#   scripts/upgrade/provas.sh status   containers, versão do PHP, banco e URL
#   scripts/upgrade/provas.sh exec ... roda um comando no app (ex.: exec php artisan about)
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"
ENV_FILE="$ROOT/.env.provas"

if [ ! -f "$ENV_FILE" ]; then
    cat > "$ENV_FILE" <<EOT
COMPOSE_PROJECT_NAME=sicode-provas-upgrade
ORCA_HTTP_PORT=8110
ORCA_PHP_VERSION=8.4
ORCA_IMAGE_TAG=php84
PROVAS_DB=sicode_upgrade
DOCKER_UID=$(id -u)
DOCKER_GID=$(id -g)
EOT
    echo "Criado $ENV_FILE"
fi

DC=(docker compose -f docker-compose.orca.yml -f docker-compose.provas.yml --env-file "$ENV_FILE")
# shellcheck disable=SC1090
set -a; source "$ENV_FILE"; set +a

case "${1:-status}" in
    up)
        [ -f .env ] || { echo "Falta o .env do worktree (rode scripts/orca-worktree-setup.sh antes)"; exit 1; }
        "${DC[@]}" up -d --build
        "${DC[@]}" exec -T app php artisan optimize:clear >/dev/null
        "$0" status
        ;;
    down)
        "${DC[@]}" down
        ;;
    status)
        "${DC[@]}" ps --format '{{.Service}}: {{.Status}}'
        echo "PHP:   $("${DC[@]}" exec -T app php -r 'echo PHP_VERSION;')"
        echo "Banco: $("${DC[@]}" exec -T -e HOME=/tmp app php artisan tinker --execute 'echo DB::connection()->getDatabaseName();' 2>/dev/null | tail -1)"
        echo "URL:   http://localhost:${ORCA_HTTP_PORT}"
        ;;
    exec)
        shift
        "${DC[@]}" exec -T app "$@"
        ;;
    *)
        echo "uso: $0 up|down|status|exec <cmd>"; exit 1
        ;;
esac
