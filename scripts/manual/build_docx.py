#!/usr/bin/env python3
"""Gera o manual em .docx usando o modelo EDP (Word_Base_RGB.dotx) como base.

Uso: build_docx.py <modelo.dotx> <manual.md> <saida.docx> [--title T] [--subtitle S] [--date D] [--version V]
Mantém do modelo: capa (logo), cabeçalho, rodapés, página, tema e estilos. Descarta o conteúdo de exemplo.
"""
import re, sys, json, zipfile, argparse
from pathlib import Path
from xml.sax.saxutils import escape
from PIL import Image

ap = argparse.ArgumentParser()
ap.add_argument('template'); ap.add_argument('md'); ap.add_argument('out')
ap.add_argument('--title', default='Manual do usuário')
ap.add_argument('--subtitle', default='')
ap.add_argument('--cover-sub', default='')
ap.add_argument('--date', default='')
ap.add_argument('--footer', default='')
ap.add_argument('--version', default='')
ap.add_argument('--toc-pages', default='')   # json {texto do título: página}
a = ap.parse_args()

TXT_W = 9638                    # largura útil (A4 - margens 1134)
EMU_W = 6100000                 # largura máxima de imagem
INK = '212E3E'                  # cor do texto do modelo
ACC = '7B9599'                  # accent2 do modelo
SOFT = 'E4E9EA'
MD_DIR = Path(a.md).parent

zin = zipfile.ZipFile(a.template)
parts = {n: zin.read(n) for n in zin.namelist() if not n.endswith('/')}
for n in list(parts):
    if n.startswith(('word/charts/', 'word/embeddings/', '[trash]')):
        del parts[n]

# ---------- helpers XML ----------
def rpr(b=False, i=False, code=False, color=INK, sz=None):
    f = 'Courier New' if code else 'Arial'
    x = f'<w:rFonts w:ascii="{f}" w:hAnsi="{f}" w:cs="{f}"/>'
    if b: x += '<w:b/><w:bCs/>'
    if i: x += '<w:i/><w:iCs/>'
    x += f'<w:color w:val="{color}"/>'
    if sz: x += f'<w:sz w:val="{sz}"/><w:szCs w:val="{sz}"/>'
    return x + '<w:lang w:val="pt-BR"/>'

def run(t, **k):
    return f'<w:r><w:rPr>{rpr(**k)}</w:rPr><w:t xml:space="preserve">{escape(t)}</w:t></w:r>'

TOK = re.compile(r'(\*\*.+?\*\*|`.+?`|\*[^*\s][^*]*?\*|\[[^\]]+\]\([^)]+\))')
def inline(s, sz=None, color=INK, bold=False, italic=False):
    s = s.replace('️', '').replace('⚠', '').replace('  ', ' ')
    out = ''
    for part in TOK.split(s):
        if not part: continue
        if part.startswith('**') and part.endswith('**') and len(part) > 4:
            out += run(part[2:-2], b=True, i=italic, sz=sz, color=color)
        elif part.startswith('`') and part.endswith('`'):
            out += run(part[1:-1], code=True, b=bold, sz=sz, color=color)
        elif part.startswith('*') and part.endswith('*') and len(part) > 2:
            out += run(part[1:-1], i=True, b=bold, sz=sz, color=color)
        elif part.startswith('[') and '](' in part:
            out += run(part[1:part.index(']')], b=bold, i=italic, sz=sz, color=color)
        else:
            out += run(part, b=bold, i=italic, sz=sz, color=color)
    return out

def para(inner, ppr=''):
    return f'<w:p><w:pPr>{ppr}</w:pPr>{inner}</w:p>'

SP = lambda b=0, a_=120: f'<w:spacing w:before="{b}" w:after="{a_}"/>'

# ---------- imagens ----------
rels_add, ct_png, img_n = [], False, 0
def image_block(alt, src):
    global img_n, ct_png
    p = (MD_DIR / src).resolve()
    if not p.exists():
        return para(run(f'[imagem ausente: {src}]', i=True), SP())
    if p.suffix == '.svg':                      # Word não renderiza SVG de forma confiável: usa o PNG irmão
        p = p.with_suffix('.png')
    w, h = Image.open(p).size
    cx = min(EMU_W, int(w * 9525 * 0.75)); cy = int(cx * h / w)
    img_n += 1; rid = f'rId{100 + img_n}'; name = f'media/manual{img_n}.png'
    parts['word/' + name] = p.read_bytes(); ct_png = True
    rels_add.append(f'<Relationship Id="{rid}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="{name}"/>')
    d = (f'<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="{cx}" cy="{cy}"/>'
         f'<wp:effectExtent l="0" t="0" r="0" b="0"/><wp:docPr id="{100 + img_n}" name="Figura {img_n}" descr="{escape(alt, {chr(34): "&quot;"})}"/>'
         '<wp:cNvGraphicFramePr><a:graphicFrameLocks xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" noChangeAspect="1"/></wp:cNvGraphicFramePr>'
         '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
         f'<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:nvPicPr><pic:cNvPr id="{100 + img_n}" name="manual{img_n}.png"/><pic:cNvPicPr/></pic:nvPicPr>'
         f'<pic:blipFill><a:blip r:embed="{rid}"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
         f'<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="{cx}" cy="{cy}"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'
         f'<a:ln w="6350"><a:solidFill><a:srgbClr val="{ACC}"/></a:solidFill></a:ln></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>')
    return para(d, '<w:keepNext/>' + SP(120, 40) + '<w:jc w:val="center"/>')

# ---------- numeração ----------
num_defs, num_id = [], 1       # numId 1 = marcadores
def new_ordered():
    global num_id
    num_id += 1
    num_defs.append(f'<w:num w:numId="{num_id}"><w:abstractNumId w:val="2"/><w:lvlOverride w:ilvl="0"><w:startOverride w:val="1"/></w:lvlOverride></w:num>')
    return num_id

# ---------- tabela ----------
def table(rows):
    hdr, body = rows[0], rows[2:]
    n = len(hdr)
    wts = []
    for c in range(n):
        m = max(len(re.sub(r'[*`]', '', r[c])) if c < len(r) else 0 for r in [hdr] + body)
        wts.append(min(max(m, 9), 58))
    tot = sum(wts); cols = [int(TXT_W * w / tot) for w in wts]; cols[-1] += TXT_W - sum(cols)
    x = ('<w:tbl><w:tblPr><w:tblStyle w:val="ListTable4-Accent2"/>'
         f'<w:tblW w:w="{TXT_W}" w:type="dxa"/><w:tblLayout w:type="fixed"/>'
         '<w:tblCellMar><w:top w:w="40" w:type="dxa"/><w:left w:w="100" w:type="dxa"/><w:bottom w:w="40" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tblCellMar>'
         '<w:tblLook w:val="04A0" w:firstRow="1" w:lastRow="0" w:firstColumn="1" w:lastColumn="0" w:noHBand="0" w:noVBand="1"/></w:tblPr><w:tblGrid>'
         + ''.join(f'<w:gridCol w:w="{c}"/>' for c in cols) + '</w:tblGrid>')
    for ri, r in enumerate([hdr] + body):
        trpr = '<w:cantSplit/>' + ('<w:tblHeader/>' if ri == 0 else '')
        x += f'<w:tr><w:trPr>{trpr}</w:trPr>'
        for c in range(n):
            t = r[c] if c < len(r) else ''
            # primeira linha/coluna: negrito vem do estilo da tabela
            inner = inline(t, sz=20, bold=(ri == 0 or c == 0), color='FFFFFF' if ri == 0 else INK)
            x += (f'<w:tc><w:tcPr><w:tcW w:w="{cols[c]}" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr>'
                  f'{para(inner, SP(0, 0))}</w:tc>')
        x += '</w:tr>'
    return x + '</w:tbl>' + para('', SP(0, 120))

# ---------- sumário ----------
toc_entries, bm_id = [], 0
def plain(t): return re.sub(r'\[([^\]]+)\]\([^)]*\)', r'\1', t.replace('**', '').replace('*', '').replace('`', '')).strip()
def heading_para(text, lvl):
    global bm_id
    style = {1: 'Heading1', 2: 'Heading2', 3: 'Heading3'}[lvl]
    inner = inline(text, bold=True)
    if lvl in (2, 3):
        bm_id += 1; name = f'_Toc{900000 + bm_id}'
        toc_entries.append((lvl - 1, plain(text), name))
        inner = f'<w:bookmarkStart w:id="{bm_id}" w:name="{name}"/>{inner}<w:bookmarkEnd w:id="{bm_id}"/>'
    return para(inner, f'<w:pStyle w:val="{style}"/>')

# ---------- parser markdown ----------
LI = re.compile(r'^(\s*)([-*]|\d+\.)\s+(.*)$')
def convert(md):
    lines = md.split('\n'); out = []; i = 0
    title_skipped = False
    while i < len(lines):
        ln = lines[i]; s = ln.strip()
        if not s or re.fullmatch(r'-{3,}', s): i += 1; continue
        m = re.match(r'^(#{1,3})\s+(.*)$', s)
        if m:
            lvl = len(m.group(1))
            if lvl == 1 and not title_skipped: title_skipped = True; i += 1; continue
            out.append(heading_para(m.group(2), lvl)); i += 1; continue
        im = re.match(r'^!\[(.*?)\]\((.*?)\)$', s)
        if im: out.append(image_block(im.group(1), im.group(2))); i += 1; continue
        if s.startswith('>'):
            buf = []
            while i < len(lines) and lines[i].strip().startswith('>'):
                buf.append(lines[i].strip()[1:].strip()); i += 1
            txt = ' '.join(b for b in buf if b)
            out.append(para(inline(txt), f'<w:keepLines/><w:pBdr><w:left w:val="single" w:sz="24" w:space="8" w:color="{ACC}"/></w:pBdr>'
                            f'<w:shd w:val="clear" w:color="auto" w:fill="{SOFT}"/>' + SP(120, 160) + '<w:ind w:left="170" w:right="113"/>'))
            continue
        if s.startswith('|'):
            rows = []
            while i < len(lines) and lines[i].strip().startswith('|'):
                rows.append([c.strip() for c in lines[i].strip().strip('|').split('|')]); i += 1
            out.append(table(rows)); continue
        if LI.match(ln):
            items = []                       # (nível, ordenado, texto)
            while i < len(lines):
                lm = LI.match(lines[i])
                if lm:
                    lvl = min(len(lm.group(1)) // 3, 1)
                    items.append([lvl, lm.group(2)[0].isdigit(), lm.group(3)]); i += 1
                elif lines[i].strip() and lines[i].startswith('   ') and items:
                    items[-1][2] += ' ' + lines[i].strip(); i += 1
                else: break
            nid = None
            for lvl, ordered, txt in items:
                if lvl == 0:
                    nid = new_ordered() if ordered else 1
                ppr = f'<w:numPr><w:ilvl w:val="{lvl}"/><w:numId w:val="{nid or 1}"/></w:numPr>' + SP(0, 80)
                out.append(para(inline(txt), ppr))
            out.append(para('', SP(0, 60)))
            continue
        buf = [s]; i += 1
        while i < len(lines) and lines[i].strip() and not lines[i].strip().startswith(('#', '>', '|', '![')) and not LI.match(lines[i]):
            buf.append(lines[i].strip()); i += 1
        txt = ' '.join(buf)
        if re.fullmatch(r'\*[^*].*[^*]\*', txt):         # legenda de figura
            out.append(para(inline(txt[1:-1], sz=18, color='5B6B72', italic=True), SP(0, 200) + '<w:jc w:val="center"/>'))
        else:
            out.append(para(inline(txt), SP(0, 120)))
    return ''.join(out)

body_md = convert(Path(a.md).read_text(encoding='utf-8'))
pages = json.load(open(a.toc_pages, encoding='utf-8')) if a.toc_pages else {}
TAB = f'<w:tabs><w:tab w:val="right" w:leader="dot" w:pos="{TXT_W}"/></w:tabs>'
def toc_block():
    x = para(run('Sumário', b=True, sz=36), SP(0, 240))
    for n, (lvl, text, name) in enumerate(toc_entries):
        pg = str(pages.get(text) or '')
        fld = ''
        if n == 0:
            fld = ('<w:r><w:fldChar w:fldCharType="begin" w:dirty="true"/></w:r>'
                   '<w:r><w:instrText xml:space="preserve"> TOC \\h \\z \\t "Heading 2,1,Heading 3,2" </w:instrText></w:r>'
                   '<w:r><w:fldChar w:fldCharType="separate"/></w:r>')
        link = (f'<w:hyperlink w:anchor="{name}" w:history="1">{run(text, b=(lvl == 1), sz=22)}'
                f'<w:r><w:tab/></w:r>{run(pg, b=(lvl == 1), sz=22)}</w:hyperlink>')
        x += f'<w:p><w:pPr><w:pStyle w:val="TOC{lvl}"/>{TAB}</w:pPr>{fld}{link}</w:p>'
    x += '<w:p><w:r><w:fldChar w:fldCharType="end"/></w:r></w:p><w:p><w:r><w:br w:type="page"/></w:r></w:p>'
    return x
toc_xml = toc_block() if toc_entries else ''

# ---------- documento ----------
doc = parts['word/document.xml'].decode('utf8')
root_open = re.search(r'<w:document[^>]*>', doc).group(0)
sect = re.search(r'<w:sectPr.*?</w:sectPr>', doc, flags=re.S).group(0)
logo = re.search(r'<w:body>(<w:p [^>]*>(?:(?!</w:p>).)*<w:drawing>.*?</w:drawing>.*?</w:p>)', doc, flags=re.S).group(1)
big = lambda sz, b: f'<w:rPr>{rpr(b=b, sz=sz)}</w:rPr>'
def cover(text, sz, bold):
    return f'<w:p><w:pPr>{big(sz, bold)}</w:pPr>' + (f'<w:r>{big(sz, bold)}<w:t xml:space="preserve">{escape(text)}</w:t></w:r>' if text else '') + '</w:p>'
cov = logo + '<w:p/>' * 7 + cover('', 80, True) + cover(a.title, 80, True) + cover(a.subtitle, 80, True) + cover('', 56, True) + cover(a.cover_sub, 60, False)
if a.version: cov += cover('', 40, False) + cover(f'Versão {a.version}', 32, True)
cov += '<w:p><w:r><w:br w:type="page"/></w:r></w:p>'
doc_new = f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n{root_open}<w:body>{cov}{toc_xml}{body_md}{sect}</w:body></w:document>'
parts['word/document.xml'] = doc_new.encode('utf8')

# ---------- rels ----------
rels = parts['word/_rels/document.xml.rels'].decode('utf8')
rels = re.sub(r'<Relationship Id="rId1[01]"[^>]*chart[^>]*/>', '', rels)
rels = rels.replace('</Relationships>', ''.join(rels_add) +
    '<Relationship Id="rId99" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/numbering" Target="numbering.xml"/></Relationships>')
parts['word/_rels/document.xml.rels'] = rels.encode('utf8')

# ---------- numbering ----------
def lvl(i, fmt, text, left, hang, font=None):
    rf = f'<w:rPr><w:rFonts w:ascii="{font}" w:hAnsi="{font}" w:hint="default"/></w:rPr>' if font else ''
    return (f'<w:lvl w:ilvl="{i}"><w:start w:val="1"/><w:numFmt w:val="{fmt}"/><w:lvlText w:val="{text}"/><w:lvlJc w:val="left"/>'
            f'<w:pPr><w:ind w:left="{left}" w:hanging="{hang}"/></w:pPr>{rf}</w:lvl>')
numbering = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'
    '<w:numbering xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
    '<w:abstractNum w:abstractNumId="1"><w:multiLevelType w:val="hybridMultilevel"/>' + lvl(0, 'bullet', '•', 567, 283, 'Arial') + lvl(1, 'bullet', '–', 1021, 284, 'Arial') + '</w:abstractNum>'
    '<w:abstractNum w:abstractNumId="2"><w:multiLevelType w:val="hybridMultilevel"/>' + lvl(0, 'decimal', '%1.', 567, 397) + lvl(1, 'bullet', '–', 1021, 284, 'Arial') + '</w:abstractNum>'
    '<w:num w:numId="1"><w:abstractNumId w:val="1"/></w:num>' + ''.join(num_defs) + '</w:numbering>')
parts['word/numbering.xml'] = numbering.encode('utf8')

# ---------- estilos ----------
st = parts['word/styles.xml'].decode('utf8')
h1_old = re.search(r'<w:style w:type="paragraph" w:styleId="Heading1">.*?</w:style>', st, flags=re.S).group(0)
h1_new = h1_old.replace('<w:pPr><w:outlineLvl w:val="0"/></w:pPr>', '<w:pPr><w:keepNext/><w:keepLines/><w:spacing w:before="360" w:after="120"/><w:outlineLvl w:val="0"/></w:pPr>') \
                .replace('<w:lang w:val="en-US"/></w:rPr>', '<w:sz w:val="32"/><w:szCs w:val="32"/><w:lang w:val="pt-BR"/></w:rPr>')
assert h1_new != h1_old
def hstyle(n, sz, color, before, after):
    return (f'<w:style w:type="paragraph" w:styleId="Heading{n}"><w:name w:val="heading {n}"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/>'
            f'<w:uiPriority w:val="9"/><w:unhideWhenUsed/><w:qFormat/><w:pPr><w:keepNext/><w:keepLines/><w:spacing w:before="{before}" w:after="{after}"/><w:outlineLvl w:val="{n - 1}"/></w:pPr>'
            f'<w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:b/><w:bCs/><w:color w:val="{color}"/><w:sz w:val="{sz}"/><w:szCs w:val="{sz}"/><w:lang w:val="pt-BR"/></w:rPr></w:style>')
def tocstyle(n, ind, before):
    return (f'<w:style w:type="paragraph" w:styleId="TOC{n}"><w:name w:val="toc {n}"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:autoRedefine/><w:uiPriority w:val="39"/><w:unhideWhenUsed/>'
            f'<w:pPr><w:tabs><w:tab w:val="right" w:leader="dot" w:pos="{TXT_W}"/></w:tabs><w:spacing w:before="{before}" w:after="40"/><w:ind w:left="{ind}"/></w:pPr>'
            f'<w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/>{"<w:b/><w:bCs/>" if n == 1 else ""}<w:color w:val="{INK}"/><w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="pt-BR"/></w:rPr></w:style>')
st = st.replace(h1_old, h1_new).replace('</w:styles>', hstyle(2, 26, INK, 280, 100) + hstyle(3, 24, '225E66', 200, 80) + tocstyle(1, 0, 160) + tocstyle(2, 284, 0) + '</w:styles>')
parts['word/styles.xml'] = st.encode('utf8')

# ---------- cabeçalho/rodapé: troca os textos de exemplo ----------
def swap(path, mapping):
    x = parts[path].decode('utf8')
    for old, new in mapping.items():
        x = re.sub(r'(<w:t(?: [^>]*)?>)' + re.escape(old) + '</w:t>', lambda m: m.group(1) + escape(new) + '</w:t>', x)
    parts[path] = x.encode('utf8')
swap('word/footer2.xml', {'Text Footer': a.footer, ' Arial Regular 10 ': '', 'pt': ''})
swap('word/footer3.xml', {'Date Arial Regular 10 ': a.date, 'pt': ''})

# ---------- tipo do pacote: modelo -> documento ----------
ct = parts['[Content_Types].xml'].decode('utf8')
ct = ct.replace('wordprocessingml.template.main+xml', 'wordprocessingml.document.main+xml')
ct = re.sub(r'<Override PartName="/word/charts/[^>]*/>', '', ct)
ct = ct.replace('<Default Extension="xlsx" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"/>', '')
if ct_png: ct = ct.replace('<Default Extension="jpeg"', '<Default Extension="png" ContentType="image/png"/><Default Extension="jpeg"')
ct = ct.replace('</Types>', '<Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/></Types>')
parts['[Content_Types].xml'] = ct.encode('utf8')

core = parts['docProps/core.xml'].decode('utf8')
core = re.sub(r'<dc:title>.*?</dc:title>|<dc:title/>', '', core)
core = core.replace('</cp:coreProperties>', f'<dc:title>{escape(a.title + " — " + a.subtitle)}</dc:title></cp:coreProperties>')
parts['docProps/core.xml'] = core.encode('utf8')

order = ['[Content_Types].xml', '_rels/.rels'] + sorted(n for n in parts if n not in ('[Content_Types].xml', '_rels/.rels'))
with zipfile.ZipFile(a.out, 'w', zipfile.ZIP_DEFLATED) as z:
    for n in order: z.writestr(n, parts[n])
print('ok', a.out, f'{len(body_md)//1024} KB de corpo,', img_n, 'imagens,', len(num_defs), 'listas numeradas')
