# Lê o PDF (passada 1) e grava em qual página cada título (headings.json) caiu, para preencher o sumário. Uso: find_pages.py in.pdf pages.json (requer pypdf)
import sys, json, re
from pypdf import PdfReader
r = PdfReader(sys.argv[1]); heads = json.load(open('headings.json'))
norm = lambda t: re.sub(r'\W+', '', t.lower())
texts = [norm(p.extract_text() or '') for p in r.pages]
# sumário: acha a última página que contém o título "Sumário" e o último item (índice), o corpo começa depois
toc_end = max(i for i, t in enumerate(texts) if 'sumário' in (r.pages[i].extract_text() or '').lower()[:400] or t.startswith('sumario'))
# sumário que ocupa mais de uma página: as seguintes continuam listas de itens que terminam em número de página
def toc_like(i):
    ls = [l for l in (r.pages[i].extract_text() or '').split('\n')[1:] if l.strip()]
    return len(ls) >= 5 and sum(bool(re.search(r'\s\d+$', l)) for l in ls) / len(ls) > 0.7
while toc_end + 1 < len(texts) and toc_like(toc_end + 1): toc_end += 1
out = {}
for h in heads:
    k = norm(h['text'])
    for i in range(toc_end + 1, len(texts)):
        if k in texts[i]: out[h['text']] = i + 1; break
    else: out[h['text']] = None
json.dump(out, open(sys.argv[2], 'w'), ensure_ascii=False, indent=1)
print('paginas', len(texts), 'toc_end(pg)', toc_end + 1, 'faltando:', [k for k, v in out.items() if v is None])
