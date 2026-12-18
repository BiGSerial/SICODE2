#!/usr/bin/env bash
# Encerra apenas a stack deste worktree (projeto definido em .env.orca).
# --purge: remove também o .env.orca (a próxima subida escolhe nova porta/projeto).
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

if [ ! -f .env.orca ]; then
    echo "Sem .env.orca: nada a encerrar neste worktree."
    exit 0
fi

set -a; source .env.orca; set +a

# --purge: apaga também a fila própria desta stack (jobs_orca_<hash>), se estiver vazia.
if [ "${1:-}" = "--purge" ] && grep -q '^DB_QUEUE_TABLE=jobs_orca_' .env 2>/dev/null; then
    table="$(grep '^DB_QUEUE_TABLE=' .env | cut -d= -f2)"
    docker compose -p "$COMPOSE_PROJECT_NAME" -f docker-compose.orca.yml --env-file .env.orca exec -T -e HOME=/tmp app php artisan tinker --execute \
        "if (Schema::hasTable('${table}') && DB::table('${table}')->count() === 0) { Schema::drop('${table}'); echo 'Fila ${table} removida.'; }" || true
    sed -i '/^DB_QUEUE_TABLE=/d' .env
fi

docker compose -p "$COMPOSE_PROJECT_NAME" -f docker-compose.orca.yml --env-file .env.orca down --remove-orphans
echo "Stack $COMPOSE_PROJECT_NAME encerrada."

[ "${1:-}" = "--purge" ] && rm -f .env.orca && echo ".env.orca removido."
exit 0
