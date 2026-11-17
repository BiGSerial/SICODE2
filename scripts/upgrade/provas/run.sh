#!/usr/bin/env bash
# Prova de atividades: abre todas as telas do roteiro no navegador, como os usuários reais, na stack de provas.
#   scripts/upgrade/provas/run.sh <rótulo>            ex.: baseline, fase1-passo3
#   python3 -I scripts/upgrade/provas/compare.py <a.jsonl> <b.jsonl>   compara duas rodadas
# Resultados em storage/provas/<rótulo>.jsonl (+ prints das falhas). Ver docs/upgrade/PROVAS_ATIVIDADES.md.
set -eo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"
cd "$ROOT"
LABEL="${1:?informe um rótulo (ex.: baseline)}"
PW_IMAGE="${PW_IMAGE:-mcr.microsoft.com/playwright:v1.62.0-noble}"
PW_DIR="${PW_DIR:-$HOME/.cache/sicode-provas-pw}"

set -a; source .env.provas; set +a
BASE="http://localhost:${ORCA_HTTP_PORT}"
OUT_DIR="storage/provas"
mkdir -p "$OUT_DIR"

# Playwright (pacote npm) fica num diretório próprio, fora do projeto; os navegadores vêm da imagem.
if [ ! -d "$PW_DIR/node_modules/playwright" ]; then
    mkdir -p "$PW_DIR"
    docker run --rm -u "$(id -u):$(id -g)" -e HOME=/tmp -v "$PW_DIR":/pw -w /pw "$PW_IMAGE" sh -c 'npm init -y >/dev/null && npm i -s playwright@1.62 >/dev/null'
fi

echo "== sessões (stack de provas, banco sicode_upgrade)"
scripts/upgrade/provas.sh exec php scripts/upgrade/provas/sessoes.php < scripts/upgrade/provas/roteiro.json > "$OUT_DIR/.sessoes.json"

echo "== navegador ($BASE)"
docker run --rm --network host -u "$(id -u):$(id -g)" -e HOME=/tmp -e NODE_PATH=/pw/node_modules -e PROVAS_FILTRO="${PROVAS_FILTRO:-}" \
    -v "$PW_DIR":/pw -v "$ROOT":/app -w /app "$PW_IMAGE" \
    node scripts/upgrade/provas/crawl.cjs "$BASE" "$OUT_DIR/.sessoes.json" scripts/upgrade/provas/roteiro.json "$OUT_DIR/$LABEL.jsonl"
rm -f "$OUT_DIR/.sessoes.json"

echo
python3 -I - "$OUT_DIR/$LABEL.jsonl" <<'EOF'
import json, sys
rows = [json.loads(l) for l in open(sys.argv[1])]
bad = [r for r in rows if r.get('erros') or r.get('livewire', {}).get('falhas') or (r.get('status') or 0) >= 500]
print(f"telas: {len(rows)} | com falha: {len(bad)} | chamadas Livewire ok: {sum(r.get('livewire',{}).get('ok',0) for r in rows)}")
EOF
echo "Resultado: $OUT_DIR/$LABEL.jsonl"
