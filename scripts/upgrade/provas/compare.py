#!/usr/bin/env python3
"""Compara duas rodadas da prova de atividades (docs/upgrade/PROVAS_ATIVIDADES.md).

Uso: python3 -I scripts/upgrade/provas/compare.py storage/provas/baseline.jsonl storage/provas/<rodada>.jsonl

Regressão = tela que estava ok na base e agora tem erro JS/PHP, falha em /livewire, status diferente,
redirecionamento diferente, passo de interação que deixou de acontecer ou número de linhas da tabela
diferente (os dados são os mesmos entre rodadas, porque o crawl não grava nada).
Sai com código 1 se houver regressão.
"""
import json
import re
import sys


def load(path):
    return {r['id']: r for r in (json.loads(line) for line in open(path, encoding='utf-8'))}


def broken(r):
    return bool(r.get('erros') or r.get('livewire', {}).get('falhas') or (r.get('status') or 0) >= 500)


def signature(msg):
    """Assinatura do erro sem números, URLs e ids, para reconhecer o mesmo bug em outra tela."""
    msg = re.sub(r'https?://\S+', '<url>', msg)
    msg = re.sub(r'[0-9a-f]{8}-[0-9a-f-]{27,}', '<uuid>', msg)
    return re.sub(r'\d+', '<n>', msg)


def path_only(url):
    return (url or '').split('?')[0]


def main(a_path, b_path):
    a, b = load(a_path), load(b_path)
    regress, fixed, same_bad, diffs, known = [], [], [], [], []
    # Erros que já aparecem em alguma tela da rodada A: o mesmo bug pré-existente pode aparecer em outra
    # tela da B só porque o crawl clicou em outra linha. Isso é "conhecido", não regressão.
    known_sigs = {signature(e) for r in a.values() for e in r.get('erros', [])}

    for key in sorted(set(a) | set(b)):
        ra, rb = a.get(key), b.get(key)
        if ra is None or rb is None:
            diffs.append(f"{key}: só existe em {'B' if ra is None else 'A'}")
            continue

        ba, bb = broken(ra), broken(rb)
        if bb and not ba:
            new_errs = [e for e in rb.get('erros', []) if signature(e) not in known_sigs]
            if new_errs or rb['livewire']['falhas'] or (rb.get('status') or 0) >= 500:
                regress.append(f"{key}: {(new_errs or rb['livewire']['falhas'] or [rb.get('status')])[0]}")
            else:
                known.append(f"{key}: {rb['erros'][0][:120]}")
        elif ba and not bb:
            fixed.append(key)
        elif ba and bb:
            same_bad.append(key)

        if ra.get('status') != rb.get('status'):
            diffs.append(f"{key}: status {ra.get('status')} -> {rb.get('status')}")
        if path_only(ra.get('final')) != path_only(rb.get('final')):
            diffs.append(f"{key}: redireciona {path_only(ra.get('final'))} -> {path_only(rb.get('final'))}")
        if ra.get('linhas') != rb.get('linhas'):
            diffs.append(f"{key}: linhas {ra.get('linhas')} -> {rb.get('linhas')}")
        lost = [p for p in ra.get('passos', []) if p not in rb.get('passos', [])]
        if lost:
            diffs.append(f"{key}: passos que sumiram {lost}")

    print(f"A = {a_path} ({len(a)} telas, {sum(map(broken, a.values()))} com falha)")
    print(f"B = {b_path} ({len(b)} telas, {sum(map(broken, b.values()))} com falha)\n")
    for title, items in (('REGRESSÕES', regress), ('DIFERENÇAS', diffs), ('ERRO JÁ CONHECIDO EM OUTRA TELA', known), ('CONSERTADAS', fixed), ('JÁ FALHAVAM (iguais)', same_bad)):
        print(f"{title}: {len(items)}")
        for item in items:
            print(f"  - {item}")
        print()

    return 1 if (regress or diffs) else 0


if __name__ == '__main__':
    if len(sys.argv) != 3:
        sys.exit(__doc__)
    sys.exit(main(sys.argv[1], sys.argv[2]))
