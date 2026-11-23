#!/usr/bin/env bash
# Merge da develop na branch do upgrade DEPOIS da troca para o Livewire 3.
#
# A develop continua escrevendo na sintaxe do Livewire 2. Merge direto traria `wire:model="x"` (no v2 = manda a cada
# tecla; no v3 = só na próxima ação), `$emit('x', 5)` (quebra no v3), `livewire:load` etc. O conversor não é idempotente
# (rodar duas vezes poria .live onde era .defer), então ele NÃO pode rodar no resultado do merge. Por isso:
#   1. cria um worktree temporário na develop (a develop não é alterada);
#   2. converte para o v3 só os arquivos que a develop mudou desde a última base comum (lá eles estão 100% em v2);
#   3. ajusta a raiz única dos componentes novos/alterados;
#   4. commita a conversão num commit solto (fora da develop) e faz o merge DELE na branch atual;
#   5. roda o check-incoming.
# Conflito: para e mostra (resolver à mão, mantendo a sintaxe do v3).
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

[[ -n "$(git status --porcelain -- app resources tests config)" ]] && { echo "Há alterações não commitadas em app/resources/tests/config. Commite antes."; exit 1; }

BEFORE=$(git rev-parse HEAD)
DEV="${DEVELOP_REF:-develop}"
NEW=$(git rev-list --count HEAD.."$DEV")
[[ "$NEW" == "0" ]] && { echo "develop sem commits novos."; exit 0; }

BASE=$(git merge-base HEAD "$DEV")
FILES=$(git diff --name-only --diff-filter=AM "$BASE" "$DEV" -- app resources/views resources/js tests | grep -E '\.(php|js)$' || true)

TMP=$(mktemp -d)
git worktree add --detach -q "$TMP" "$DEV"
trap 'git worktree remove --force "$TMP" >/dev/null 2>&1 || true' EXIT

if [[ -n "$FILES" ]]; then
    printf '%s\n' $FILES > "$TMP/.convert-only"
    (cd "$TMP" && CONVERT_ONLY=.convert-only php "$ROOT/scripts/upgrade/livewire3-convert.php" --write | tail -1)
    (cd "$TMP" && php "$ROOT/scripts/upgrade/carbon-diffin-explicit.php" --write $(grep -E '^(app|resources/views)/' .convert-only || true) | tail -1)
    rm -f "$TMP/.convert-only"
fi

git -C "$TMP" add -A
if git -C "$TMP" diff --cached --quiet; then
    CONVERTED=$(git -C "$TMP" rev-parse HEAD)
else
    git -C "$TMP" -c user.name="$(git config user.name)" -c user.email="$(git config user.email)" \
        commit -q -m "develop convertida para Livewire 3 e diffIn explícito (automático, scripts/upgrade/merge-develop.sh)"
    CONVERTED=$(git -C "$TMP" rev-parse HEAD)
fi

echo "Merge de $NEW commit(s) da develop (convertidos) ..."
if ! git merge --no-edit "$CONVERTED" -m "Merge branch 'develop' (convertida para Livewire 3) em $(git rev-parse --abbrev-ref HEAD)"; then
    echo "CONFLITO: resolva mantendo a sintaxe do Livewire 3, rode scripts/upgrade/check-incoming.sh $BEFORE e, se entrou JS/SCSS, npm run build"
    exit 1
fi

# Uma raiz por componente nos componentes novos/alterados.
php scripts/upgrade/livewire-roots-fix.php --write | tail -1
if [[ -n "$(git status --porcelain -- resources/views)" ]]; then
    git add resources/views && git commit -q -m "Livewire 3: um elemento raiz nos componentes que vieram da develop"
fi

scripts/upgrade/check-incoming.sh "$BEFORE" || true

# A stack de provas serve public/build: sem recompilar, as telas rodam com o JS de antes do merge
# (em 2026-11-23 a fila da Análise de Projeto deu "pageChecked is not defined" por isso).
if git diff --name-only "$BEFORE" HEAD -- resources/js resources/sass resources/css | grep -q .; then
    echo "JS/SCSS da develop mudou: npm run build"
    npm run build >/dev/null && echo "assets recompilados"
fi
