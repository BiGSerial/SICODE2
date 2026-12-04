#!/bin/bash
# Monta o Manual da Parceira: junta as partes docs/manual/parceiro/NN-*.md em docs/manual/manual-parceiro.md (numerando as figuras em
# sequência) e gera PDF + DOCX pelo mesmo fluxo dos demais manuais (build_manual.sh). Uso: build_parceiro.sh [versão]
set -e
VER=${1:-0.1}
D=/home/will/code/SICODE2/docs/manual
python3 - <<'PY'
import re, glob
parts = sorted(p for p in glob.glob('/home/will/code/SICODE2/docs/manual/parceiro/[0-9]*.md'))
txt = '\n'.join(open(p, encoding='utf-8').read().rstrip() + '\n' for p in parts)
n = 0
def fig(m):
    global n; n += 1; return f'*Figura {n} —'
txt = re.sub(r'\*Figura \d+ —', fig, txt)
open('/home/will/code/SICODE2/docs/manual/manual-parceiro.md', 'w', encoding='utf-8').write(txt)
print(len(parts), 'partes,', n, 'figuras')
PY
bash "$(dirname "$0")/build_manual.sh" manual-parceiro "Portal da Parceira" "Versão Parceira" "SICODE · Manual do usuário — Portal da Parceira" "$VER"
