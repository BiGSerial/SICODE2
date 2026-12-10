#!/usr/bin/env python3
"""Gera docs/ERROS_LEVANTAMENTO.md: todo `throw` em app/ e todo `catch` amplo nas telas.

Uso (na raiz do projeto):  python3 scripts/errors/levantamento.py
Varredura por regex: serve para inventário, não substitui revisão.
"""
import collections
import datetime
import glob
import re

CODED = {
    'DispatchException', 'QualityWorkflowException', 'ClosureDispatchException', 'ClosureOrderWorkflowException',
    'ClosureTransferException', 'ClosureIssueWorkflowException', 'ClosureInternalReturnException', 'ClosureWorkException',
    'ClosurePriorityException', 'ClosureOrderBatchException', 'CancellationException', 'UncancellationException',
}
THROW = re.compile(r'throw\s+(?:new\s+\\?((?:[A-Za-z]+\\)*[A-Za-z]+)\s*\(|\\?((?:[A-Za-z]+\\)*[A-Za-z]+)::(\w+)\(|\$(\w+))')
CATCH = re.compile(r'catch \((\\?Throwable|\\?Exception)(?: \$(\w+))?\)')

AREAS = [
    ('Services/Payment/CancellationRequestService', 'Cancelamento'), ('Services/Payment/UncancellationRequestService', 'Descancelamento'),
    ('Services/Payment/MeasurementProductionContextService', 'Medição (contexto)'), ('Models/MeasurementProductionContext', 'Medição (contexto)'),
    ('Services/Payment/PaymentD5CreationService', 'D5'), ('Services/Payment', 'Medição'),
    ('Services/Legal', 'Jurídico'), ('Support/Legal', 'Jurídico'), ('Models/SicodeSql/Legal', 'Jurídico'), ('Http/Livewire/Legal', 'Jurídico'),
    ('Services/Catalog', 'Catálogos'), ('Services/D5', 'D5'), ('Http/Livewire/Partner/FiveNote', 'D5'), ('Http/Livewire/Components/D5', 'D5'),
    ('Models/Closure', 'Encerramento'), ('Services/Closure', 'Encerramento'), ('Jobs/Closure', 'Encerramento'),
    ('Services/Quality', 'Qualidade'), ('Services/Dispatch', 'Despacho'),
    ('Services/Admin', 'Administração'), ('Http/Livewire/Admin', 'Administração'), ('Services/HierarchyService', 'Administração'),
    ('Http/Controllers/Config', 'Configuração'), ('Http/Livewire/Config', 'Configuração'),
    ('Services/ProjectValidation', 'Validação de projeto'), ('Services/ProjectReview', 'Project Review'), ('Http/Livewire/ProjectReview', 'Project Review'),
    ('Http/Livewire/Construction', 'Contratação'), ('Services/Survey', 'Levantamento'),
    ('Http/Livewire/Services/Supervision', 'Fiscalização'), ('Http/Livewire/Services', 'Serviços (telas)'),
    ('Services/ManualRecordImport', 'Importação manual'), ('Models/ProtestJob', 'Reclamações'), ('Jobs/Protests', 'Reclamações'),
    ('Models/CancellationCategory', 'Cancelamento'), ('Services/Viability', 'Viabilidade'), ('Jobs/Viability', 'Viabilidade'),
    ('Services/Production', 'Produção'), ('Jobs/', 'Jobs (exportações/sync)'), ('Console/', 'Comandos'),
    ('Infrastructure', 'Infra'), ('Services/Holidays', 'Infra'), ('Services/Files', 'Infra'), ('Services/Database', 'Infra'), ('Support/Database', 'Infra'),
]
INTERNAL = re.compile(r'(Jobs|Console|Infrastructure|Support/Database|Services/Database|Services/Holidays|Services/Files|Providers)')


def area(rel):
    return next((v for k, v in AREAS if rel.startswith(k)), 'Outros')


def throws():
    rows = []
    for path in sorted(glob.glob('app/**/*.php', recursive=True)):
        lines = open(path).read().split('\n')
        for i, line in enumerate(lines):
            m = THROW.search(line)
            if not m or line.strip().startswith(('//', '*')):
                continue
            seg = ' '.join(x.strip() for x in lines[i:i + 4])
            seg = seg[seg.find('throw'):]
            if m.group(4):
                cls, base = 'throw $' + m.group(4), None
            elif m.group(1):
                cls = base = m.group(1).split('\\')[-1]
            else:
                base = m.group(2).split('\\')[-1]
                cls = base + '::' + m.group(3)
            lit = re.search(r"""(['"])((?:\\.|(?!\1).)*)\1""", seg)
            code = re.search(r'ErrorCode::(\w+)', seg)
            if base is None:
                status = 'relança'
            elif base == 'ValidationException':
                status = 'validação'
            elif code:
                status = 'código'
            elif base in CODED:
                status = 'código da área'
            else:
                status = 'sem código'
            rel = path[4:]
            rows.append(dict(file=rel, line=i + 1, cls=cls, msg=(lit.group(2) if lit else '')[:140], status=status,
                             area=area(rel), reach='interno' if INTERNAL.match(rel) else 'tela'))
    return rows


def block(lines, i):
    depth, started = 0, False
    for j in range(i, len(lines)):
        text = lines[j][lines[j].index('catch'):] if j == i else lines[j]
        for ch in re.sub(r"'(?:\\.|[^'])*'|\"(?:\\.|[^\"])*\"", '', text.split('//')[0]):
            if ch == '{':
                depth, started = depth + 1, True
            elif ch == '}':
                depth -= 1
                if started and depth == 0:
                    return '\n'.join(lines[i + 1:j])
    return ''


def catches():
    rows = []
    for path in sorted(glob.glob('app/Http/**/*.php', recursive=True)):
        lines = open(path).read().split('\n')
        for i, line in enumerate(lines):
            if not CATCH.search(line) or line.strip().startswith('//'):
                continue
            b = '\n'.join(x for x in block(lines, i).split('\n') if not x.strip().startswith('//'))
            if 'UnexpectedError::' in b or 'userMessage()' in b or "'code'" in b:
                kind = 'com código'
            elif re.search(r'getMessage\(\)', b) and not re.search(r'(Log::|report\(|logger\()[^;]*getMessage', b, re.S):
                kind = 'getMessage() cru'
            elif re.search(r"(toast|addError|flash|dispatchBrowserEvent|notify|failure|'text'|'title'|'html'|withErrors|response\()", b):
                kind = 'texto genérico'
            elif re.search(r'(report\(|Log::)', b):
                kind = 'só log'
            else:
                kind = 'silencioso/fallback'
            rows.append((path[4:], i + 1, kind))
    return rows


def main():
    T, C = throws(), catches()
    st = collections.Counter(r['status'] for r in T)
    ck = collections.Counter(k for _, _, k in C)
    un = [r for r in T if r['status'] == 'sem código']
    out = []
    w = out.append
    w(f'# Levantamento dos disparos de erro ({datetime.date.today():%Y-%m-%d})\n')
    w('Inventário de **todo `throw` em `app/`** e de **todo `catch` amplo (`\\Throwable`/`\\Exception`) nas telas (`app/Http`)**, '
      'para alimentar o catálogo `docs/ERROS.md`. Gerado por `python3 scripts/errors/levantamento.py` (busca por regex: pode ter '
      'falso positivo pontual). Reexecute depois de mexer em erros.\n')
    w('## 1. Números\n')
    w('| Item | Qtde |\n|---|---:|')
    w(f'| `throw` no total | {len(T)} |')
    w(f"| Com código próprio (`ErrorCode::X`) | {st['código']} |")
    w(f"| Com código da área (exceção `CodedException` sem caso específico) | {st['código da área']} |")
    w(f"| Relança a exceção capturada | {st['relança']} |")
    w(f"| Validação de formulário (`ValidationException`, fica fora do catálogo) | {st['validação']} |")
    w(f'| **Sem código** | **{len(un)}** |')
    w(f"| &nbsp;&nbsp;chega à tela | {sum(r['reach'] == 'tela' for r in un)} |")
    w(f"| &nbsp;&nbsp;interno (job, comando, infraestrutura) | {sum(r['reach'] == 'interno' for r in un)} |")
    w(f'| `catch` amplo nas telas | {len(C)} |')
    for k in ['com código', 'getMessage() cru', 'texto genérico', 'só log', 'silencioso/fallback']:
        w(f'| &nbsp;&nbsp;{k} | {ck[k]} |')
    w('\nRegras sem código que chegam à tela, quando passam por `catch` amplo já tratado, aparecem com o 9xx da área e referência '
      '(`UnexpectedError::message`). Falta dar a elas código próprio (seção 2).\n')
    w('## 2. Regras sem código, por área\n')
    w('| Área | Sem código | Chega à tela | Interno |\n|---|---:|---:|---:|')
    by = collections.defaultdict(collections.Counter)
    for r in un:
        by[r['area']][r['reach']] += 1
    for a, c in sorted(by.items(), key=lambda x: -sum(x[1].values())):
        w(f"| {a} | {sum(c.values())} | {c['tela']} | {c['interno']} |")
    w('\n## 3. `catch` amplo nas telas ainda sem código\n')
    left = [c for c in C if c[2] in ('getMessage() cru', 'texto genérico')]
    if not left:
        w('Nenhum.\n')
    else:
        w('| Arquivo | Linha | Mostra |\n|---|---:|---|')
        for f, ln, k in left:
            w(f'| `{f}` | {ln} | {k} |')
        w('')
    w('## 4. Apêndice: todo `throw` sem código\n')
    for a in sorted(by, key=lambda a: -sum(by[a].values())):
        w(f'### {a}\n')
        w('| Arquivo | Linha | Classe | Alcance | Mensagem |\n|---|---:|---|---|---|')
        for r in sorted((r for r in un if r['area'] == a), key=lambda r: (r['file'], r['line'])):
            w(f"| `{r['file']}` | {r['line']} | {r['cls']} | {r['reach']} | {r['msg'].replace('|', '\\|') or '—'} |")
        w('')
    w('## 5. Já com código\n')
    w('| Exceção | Lançamentos |\n|---|---:|')
    for k, v in collections.Counter(r['cls'].split('::')[0] for r in T if r['status'] in ('código', 'código da área')).most_common():
        w(f'| {k} | {v} |')
    open('docs/ERROS_LEVANTAMENTO.md', 'w').write('\n'.join(out) + '\n')
    print(f"throws={len(T)} sem_codigo={len(un)} catches={len(C)} pendentes={len(left)}")


if __name__ == '__main__':
    main()
