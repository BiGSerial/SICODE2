#!/bin/bash
# Gera PDF (2 passadas p/ sumário) + DOCX do modelo EDP de um manual. Ajuste os caminhos de pasta temporária ao reutilizar.
# uso: build_all.sh <slug> <subtítulo-capa> <rótulo-versão> <rodapé>
set -e
SLUG=$1; SUBJ="$2"; SUB="$3"; FOOT="$4"; VER=${5:-0.1}
D=/home/will/code/SICODE2/docs/manual; cd /tmp/claude-1000/-home-will-code-SICODE2/6dae63fa-b7b5-4264-a0f6-57e9bb372c9e/scratchpad
export LD_LIBRARY_PATH=$PWD/libs/root/usr/lib/x86_64-linux-gnu FONTCONFIG_FILE=$PWD/fonts.conf PYTHONPATH=$PWD/pyroot/usr/lib/python3/dist-packages
TITLE=${TITLE:-Manual do usuário SICODE}
export COVER_TITLE="$TITLE"
export MD=$D/$SLUG.md VERSION=$VER FOOT="$FOOT" COVER_SUBJECT="$SUBJ" COVER_SUB="$SUB"
rm -f pages_$SLUG.json
node pdf5.mjs pages_$SLUG.json pass1_$SLUG.pdf >/dev/null && python3 findpages.py pass1_$SLUG.pdf pages_$SLUG.json
node pdf5.mjs pages_$SLUG.json pass2_$SLUG.pdf >/dev/null && python3 findpages.py pass2_$SLUG.pdf pages2_$SLUG.json
cmp <(python3 -c "import json;print(json.load(open('pages_$SLUG.json')))") <(python3 -c "import json;print(json.load(open('pages2_$SLUG.json')))") && echo "paginação estável"
cp pass2_$SLUG.pdf $D/$SLUG.pdf
python3 build_docx.py "/mnt/c/Users/Compet/Downloads/EDPTemplates/EDPTemplates/Word_Base_RGB.dotx" $D/$SLUG.md $D/$SLUG.docx --title "$TITLE" --subtitle "$SUBJ" --cover-sub "$SUB" --date "Novembro de 2026" --version "$VER" --footer "$FOOT · v$VER" --toc-pages pages2_$SLUG.json
SK=$(ls -d ~/.claude/skills/synced/*/docx); python3 $SK/scripts/office/validate.py $D/$SLUG.docx 2>&1 | tail -1
