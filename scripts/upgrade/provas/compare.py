#!/usr/bin/env python3
"""Compara duas rodadas da prova de atividades (docs/upgrade/PROVAS_ATIVIDADES.md).

Uso: python3 -I scripts/upgrade/provas/compare.py storage/provas/baseline.jsonl storage/provas/<rodada>.jsonl

Regressão = tela que estava ok na base e agora tem erro JS/PHP, falha em /livewire, status diferente,
redirecionamento diferente, passo de interação que deixou de acontecer ou número de linhas da tabela
diferente (os dados são os mesmos entre rodadas, porque o crawl não grava nada).
Sai com código 1 se houver regressão.
"""
import json
import sys


def load(path):
    return {r['id']: r for r in (json.loads(line) for line in open(path, encoding='utf-8'))}


def broken(r):
    return bool(r.get('erros') or r.get('livewire', {}).get('falhas') or (r.get('status') or 0) >= 500)


def main(a_path, b_path):
    a, b = load(a_path), load(b_path)
    regress, fixed, same_bad, diffs = [], [], [], []

    for key in sorted(set(a) | set(b)):
        ra, rb = a.get(key), b.get(key)
        if ra is None or rb is None:
            diffs.append(f"{key}: só existe em {'B' if ra is None else 'A'}")
            continue

        ba, bb = broken(ra), broken(rb)
        if bb and not ba:
            regress.append(f"{key}: {(rb.get('erros') or rb['livewire']['falhas'] or [rb.get('status')])[0]}")
        elif ba and not bb:
            fixed.append(key)
        elif ba and bb:
            same_bad.append(key)

        for field in ('status', 'final'):
            if ra.get(field) != rb.get(field):
                diffs.append(f"{key}: {field} {ra.get(field)} -> {rb.get(field)}")
        if ra.get('linhas') != rb.get('linhas'):
            diffs.append(f"{key}: linhas {ra.get('linhas')} -> {rb.get('linhas')}")
        lost = [p for p in ra.get('passos', []) if p not in rb.get('passos', [])]
        if lost:
            diffs.append(f"{key}: passos que sumiram {lost}")

    print(f"A = {a_path} ({len(a)} telas, {sum(map(broken, a.values()))} com falha)")
    print(f"B = {b_path} ({len(b)} telas, {sum(map(broken, b.values()))} com falha)\n")
    for title, items in (('REGRESSÕES', regress), ('DIFERENÇAS', diffs), ('CONSERTADAS', fixed), ('JÁ FALHAVAM (iguais)', same_bad)):
        print(f"{title}: {len(items)}")
        for item in items:
            print(f"  - {item}")
        print()

    return 1 if (regress or diffs) else 0


if __name__ == '__main__':
    if len(sys.argv) != 3:
        sys.exit(__doc__)
    sys.exit(main(sys.argv[1], sys.argv[2]))
