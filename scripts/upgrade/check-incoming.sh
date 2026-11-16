#!/usr/bin/env bash
# Confere o que entrou de outra branch (ex.: merge da develop) contra o padrão-alvo Laravel 13 + Livewire 4.
# Uso: scripts/upgrade/check-incoming.sh <commit-antes-do-merge> [HEAD]
#
# Só olha as LINHAS ADICIONADAS. Cada achado diz se já está coberto pelo plano
# (docs/upgrade/LARAVEL13_LIVEWIRE4.md) ou se precisa de ajuste agora.
set -euo pipefail

BASE="${1:?informe o commit de antes do merge}"
HEAD_REF="${2:-HEAD}"

FILES=$(git diff --name-only --diff-filter=AM "$BASE" "$HEAD_REF" -- app resources routes config tests | /usr/bin/grep -E '\.(php|js)$' || true)
[ -z "$FILES" ] && { echo "Nada de PHP/JS entrou."; exit 0; }

ADDED=$(git diff -U0 "$BASE" "$HEAD_REF" -- $FILES | awk '/^\+\+\+ /{f=substr($0,7); next} /^@@/{split($3,a,","); n=substr(a[1],2); next} /^\+/{print f":"n": "substr($0,2); n++}')

check() { # rótulo | regex | situação
    local hits
    hits=$(/usr/bin/grep -P -e "$2" <<<"$ADDED" | /usr/bin/grep -vP -e "$4" || true)
    [ -z "$hits" ] && return 0
    printf '\n[%s] %s\n' "$3" "$1"
    sed 's/^/    /' <<<"$hits" | cut -c1-220
}

NONE='(?!)' # nunca casa

# Precisa de ajuste agora (quebra silenciosa ou não tem conversão automática)

# diffIn: mesma regra do teste tests/Unit/Upgrade/CarbonDiffUsageTest.php (app/ e views).
DIFFIN_FILES=$(/usr/bin/grep -E '^(app|resources/views)/.*\.php$' <<<"$FILES" || true)
if [ -n "$DIFFIN_FILES" ]; then
    DIFFIN=$(php "$(dirname "$0")/carbon-diffin-explicit.php" $DIFFIN_FILES | /usr/bin/grep -v '^$' | /usr/bin/grep -v '^arquivos ' || true)
    [ -n "$DIFFIN" ] && printf '\n[AJUSTAR] diffIn fora do padrão (Carbon 3): rode php scripts/upgrade/carbon-diffin-explicit.php --write <arquivos>\n%s\n' "$(sed 's/^/    /' <<<"$DIFFIN" | cut -c1-220)"
fi

check "createFromTimestamp sem fuso (vira UTC no Carbon 3)" 'createFromTimestamp\([^,]*\)' 'AJUSTAR' "$NONE"
check "Livewire\\TemporaryUploadedFile (namespace muda no v3; não usar o do v3 enquanto estiver no v2)" 'Features\\SupportFileUploads\\TemporaryUploadedFile' 'AJUSTAR' "$NONE"
check "Livewire.hook / window.livewire (API v2; portar à mão na fase 1)" 'Livewire\.hook|window\.livewire|livewire:load|message\.(processed|sent|received)' 'AJUSTAR' "$NONE"
check "Alpine via CDN (o Livewire 3 já traz; dois Alpines quebram a tela)" 'alpinejs@|@alpinejs/' 'AJUSTAR' "$NONE"
check "\$emit/Livewire.emit com argumento posicional (no v3 tem que ter nome: use um só argumento e anote o nome do parâmetro)" \
      '\$emit(To|Up|Self)?\([^)]*,[^)]*,|Livewire\.emit(To)?\([^)]*,' 'REVISAR' "$NONE"
check "Cache guardando model/Carbon (quebra com serializable_classes=false)" 'Cache::(remember|put|forever)' 'REVISAR' "toArray|->all\(\)|pluck|count\(|->value\(|\(int\) Cache|getCountForPagination|->counts\("

# Coberto pelo plano (conversão automática ou shim): só informativo
check "dispatchBrowserEvent (coberto pelo shim; com escalar no 2º argumento precisa de nome)" 'dispatchBrowserEvent\(' 'ok-plano' "$NONE"
check "emit/emitTo/emitUp em PHP (livewire:upgrade converte)" '->emit(To|Up|Self)?\(' 'ok-plano' "$NONE"
check "wire:model sem modificador / .defer / .lazy (livewire:upgrade converte)" 'wire:model(\.defer|\.lazy)?=' 'ok-plano' "$NONE"

# Colisão propriedade/método nos componentes tocados
COMP=$(/usr/bin/grep -E '^app/Http/Livewire/.*\.php$' <<<"$FILES" || true)
if [ -n "$COMP" ]; then
    TMP=$(mktemp -d)
    for f in $COMP; do mkdir -p "$TMP/$(dirname "$f")"; cp "$f" "$TMP/$f"; done
    COLL=$(php "$(dirname "$0")/livewire-collisions.php" "$TMP/app/Http/Livewire" | /usr/bin/grep -v '^TOTAL' || true)
    rm -rf "$TMP"
    [ -n "$COLL" ] && printf '\n[AJUSTAR] Propriedade e método com o mesmo nome (erro no Livewire 3)\n%s\n' "$(sed 's/^/    /' <<<"$COLL")"
fi

echo
echo "Arquivos conferidos: $(wc -l <<<"$FILES")"
