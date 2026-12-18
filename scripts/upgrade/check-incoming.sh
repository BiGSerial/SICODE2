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
check "Livewire\\TemporaryUploadedFile do v2 (no v3 é Livewire\\Features\\SupportFileUploads\\TemporaryUploadedFile)" 'Livewire\\TemporaryUploadedFile' 'AJUSTAR' "$NONE"
check "API JS do v2 (Livewire.hook do v2, window.livewire, Livewire.emit): funciona pelo shim v2-compat.js; código novo usa a do v3" 'Livewire\.hook\(\s*.(message|element|component)\.|window\.livewire|Livewire\.emit(To)?\(' 'ok-plano' "$NONE"
check "Livewire.onPageExpired do v2 (não existe no v3/v4: use Livewire.interceptRequest + onError com status 419, ver resources/js/livewire/page-expired.js)" 'onPageExpired' 'AJUSTAR' "$NONE"
check "\$this->page do v2 em componente com paginação (no v3/v4 use \$this->getPage())" '\$this->page\b(?![\w(])' 'AJUSTAR' "$NONE"
check "Alpine via CDN (o Livewire 3 já traz; dois Alpines quebram a tela)" 'alpinejs@|@alpinejs/' 'AJUSTAR' "$NONE"
check "Cache guardando model/Carbon (quebra com serializable_classes=false)" 'Cache::(remember|put|forever)' 'REVISAR' "toArray|->all\(\)|pluck|count\(|->value\(|\(int\) Cache|getCountForPagination|->counts\("

# Depois da troca para o Livewire 3 (passo 2b), o merge passa por scripts/upgrade/merge-develop.sh, que converte o que
# vem da develop ANTES do merge. Sobrou sintaxe do v2 aqui = conversão que falhou ou merge feito sem o script.
check "Sintaxe Blade do Livewire 2 (\$emit no Blade, livewire:load): use scripts/upgrade/merge-develop.sh" \
      '(?<![\w.>])\$emit(To|Up|Self)?\(|livewire:load|wire:model\.defer|wire:submit\.prevent' 'AJUSTAR' "$NONE"
check "dispatchBrowserEvent/emit* em PHP (funcionam pela macro do LivewireV2CompatServiceProvider; código novo: \$this->dispatch())" \
      'dispatchBrowserEvent\(|->emit(To|Up|Self)?\(' 'ok-plano' "$NONE"
check "forgetComputed/getPublicPropertiesDefinedBySubClass do Livewire 2 (funcionam pela macro do LivewireV2CompatServiceProvider; código novo: unset(\$this->x) e \$this->all())" \
      'forgetComputed\(|getPublicPropertiesDefinedBySubClass\(' 'ok-plano' "$NONE"

# Livewire 4
check "Endereço /livewire/ fixo (no v4 é /livewire-{hash}/; use url()/Livewire::getUpdateUri())" \
      '["'"'"'/]livewire/(update|upload-file|livewire(\.min)?\.js|preview-file)' 'AJUSTAR' "$NONE"
check "Teste esperando exceção 404/403 crua: se vem de ->call() do Livewire, no v4 vira resposta (use ->assertNotFound()/->assertForbidden())" \
      '(expectException|toThrow)\(.*(ModelNotFoundException|AuthorizationException|HttpException)' 'REVISAR' "$NONE"
check "wire:model com .blur/.change (no v4 atrasa também o estado no cliente; para o comportamento do v3 use .live.blur/.live.change)" \
      'wire:model(\.(?!live)[a-z0-9]+)*\.(blur|change)\b' 'AJUSTAR' 'wire:model\.live'
check "wire:transition com modificador (removidos no v4)" 'wire:transition\.' 'AJUSTAR' "$NONE"
check "removeUpload no PHP: no v3/v4 o trait só tem _removeUpload (o \$wire.removeUpload do JS chama ele); sobrescreva _removeUpload e não dê esse nome a método próprio (o clique vai para o atalho do JS)" \
      '(?<!_)removeUpload\s+as\s|function\s+removeUpload\s*\(' 'AJUSTAR' "$NONE"
check "HasUuids direto em model (no Laravel 12 gera UUIDv7, que ordena antes dos ids antigos; use HasVersion4Uuids)" 'Concerns\\HasUuids;|^\s*use\s+[^;]*\bHasUuids\b' 'AJUSTAR' "$NONE"
check "Anotação do PHPUnit em docblock (@test, @dataProvider…): o PHPUnit 12 ignora; use o atributo #[DataProvider('…')]/#[Test]" '/\*\*?\s*@(test|dataProvider|depends|group|covers)\b|^\s*\*\s*@(test|dataProvider|depends)\b' 'AJUSTAR' "$NONE"
check "VerifyCsrfToken do framework (no Laravel 13 é PreventRequestForgery; no app use App\\Http\\Middleware\\VerifyCsrfToken)" 'Illuminate\\Foundation\\Http\\Middleware\\(VerifyCsrfToken|ValidateCsrfToken)' 'AJUSTAR' "$NONE"
check "upsert com uniqueBy vazio (exceção no Laravel 13)" 'upsert\([^;]*,\s*(\[\s*\]|null|'"''"')\s*[,)]' 'AJUSTAR' "$NONE"

check "Atalho do Livewire 2 em teste (lastRenderedDom, payload['effects'], lastResponse): use ->html(), ->v2Effects(), ->assertForbidden()/->assertStatus()" \
      "lastRenderedDom|->payload\['effects'\]|->lastResponse\b" 'AJUSTAR' "$NONE"

# Método chamado do front com caixa diferente do método do componente (o v3 compara sensível a caixa).
# (Colisão propriedade/método NÃO é erro no v3: ver §3.1 item 6 do doc.)
# Caixa de classes/namespaces/caminhos/views (o Linux do servidor diferencia; o Windows não). Ver scripts/upgrade/case-audit.php.
CASEAUDIT=$(php "$(dirname "$0")/case-audit.php" 2>&1) || printf '\n[AJUSTAR] Inconsistência de caixa (PSR-4/caminho/view; quebra no servidor Linux). Corrija com git mv, nunca exclude-from-classmap:\n%s\n' "$(sed 's/^/    /' <<<"$CASEAUDIT")"

CASE=$(php "$(dirname "$0")/livewire-method-case.php" | /usr/bin/grep '^CAIXA' || true)
[ -n "$CASE" ] && printf '\n[AJUSTAR] Chamada do front com caixa diferente do método (quebra no Livewire 3)\n%s\n' "$(sed 's/^/    /' <<<"$CASE")"

echo
echo "Arquivos conferidos: $(wc -l <<<"$FILES")"
