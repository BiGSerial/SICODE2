// PDF do manual no padrão do modelo EDP (Word_Base_RGB.dotx), renderizado pelo Chromium — não é uma conversão do .docx.
// Requisitos: node + `marked` e `playwright-core` (npm i numa pasta temporária), Chromium do Playwright, fonte Liberation Sans
// (Arial não existe no Linux/WSL: apt-get download fonts-liberation + FONTCONFIG_FILE local) e o modelo descompactado em ./tpl
// (unzip Word_Base_RGB.dotx -d tpl; usa tpl/word/media/image1.jpeg = logo da capa e image2.jpeg = logo do cabeçalho).
// Uso (2 passadas, para o sumário saber as páginas):
//   node build_pdf.mjs pages.json pass1.pdf && python3 find_pages.py pass1.pdf pages.json && node build_pdf.mjs pages.json final.pdf
// Ajuste `dir` (pasta do .md) e `VERSION` abaixo.
// Parâmetros por variável de ambiente: MD, VERSION, FOOT (rodapé sem a versão), COVER_TITLE, COVER_SUBJECT, COVER_SUB, DOC_DATE.
import { marked } from 'marked';
import { chromium } from 'playwright-core';
import fs from 'node:fs';
const dir = '/home/will/code/SICODE2/docs/manual';
const VERSION = process.env.VERSION || '0.1';
const FOOT = process.env.FOOT || '';
const COVER_TITLE = process.env.COVER_TITLE || 'Manual do usuário SICODE';
const COVER_SUBJECT = process.env.COVER_SUBJECT || '';
const COVER_SUB = process.env.COVER_SUB || '';
const DOC_DATE = process.env.DOC_DATE || 'Novembro de 2026';
const pagesFile = process.argv[2];
const pages = pagesFile && fs.existsSync(pagesFile) ? JSON.parse(fs.readFileSync(pagesFile, 'utf8')) : {};
const T = 'tpl/word/media/';
const b64 = (f) => 'data:image/jpeg;base64,' + fs.readFileSync(T + f).toString('base64');
const md = fs.readFileSync(process.env.MD, 'utf8').replace(/^# .*\n/, '').replace(/\.svg\)/g, '.png)');
const plain = (t) => t.replace(/\*\*|\*|`/g, '').replace(/\[([^\]]+)\]\([^)]*\)/g, '$1').trim();
const heads = marked.lexer(md).filter(t => t.type === 'heading' && (t.depth === 2 || t.depth === 3)).map(t => ({ lvl: t.depth - 1, text: plain(t.text) }));
fs.writeFileSync('headings.json', JSON.stringify(heads));
const toc = `<section class="toc"><h1 class="toc-title">Sumário</h1>` + heads.map((h, i) => `<a class="t${h.lvl}" href="#sec-${i}"><span>${h.text.replace(/&/g, '&amp;').replace(/</g, '&lt;')}</span><i></i><b>${pages[h.text] ?? '00'}</b></a>`).join('') + `</section>`;
let body = marked.parse(md, { gfm: true }).replace(/src="img\//g, `src="file://${dir}/img/`);
// Âncoras nos títulos ## e ###, na mesma ordem do sumário: o sumário vira clicável no PDF.
let hi = 0;
body = body.replace(/<h([23])([^>]*)>/g, (m, d, a) => `<h${d}${a} id="sec-${hi++}">`);
body = body.replace(/ \(#6-pr[^)]*\)/g, '');
const INK = '#212E3E', ACC = '#7B9599', SOFT = '#E4E9EA';
const css = `
@page { size: A4; margin: 38mm 20mm 18mm 20mm;
  @top-left { content: ''; width: 40mm; background: url(${b64('image2.jpeg')}) 0 12.5mm / 33mm 12.5mm no-repeat; }
  @bottom-left  { content: '${FOOT} · v${VERSION}'; font: 10pt Arial, sans-serif; color: ${INK}; }
  @bottom-right { content: counter(page); font: 10pt Arial, sans-serif; color: ${INK}; } }
@page :first { margin: 16mm 20mm 16mm 20mm;
  @top-left { content: none; background: none; }
  @bottom-left  { content: '${DOC_DATE}'; font: 10pt Arial, sans-serif; color: ${INK}; }
  @bottom-right { content: 'edp.com'; font: bold 10pt Arial, sans-serif; color: ${INK}; } }
html { color: ${INK}; font: 12pt/1.35 Arial, Helvetica, sans-serif; }
.cover { break-after: page; height: 255mm; }
.toc { break-after: page; }
.toc-title { font-size: 18pt; margin: 0 0 12pt; }
.toc a { color: inherit; text-decoration: none; }
.toc a { display: flex; align-items: baseline; font-size: 11pt; margin: 0 0 3pt; }
.toc .t1 { font-weight: bold; margin-top: 8pt; }
.toc .t2 { padding-left: 14pt; }
.toc i { flex: 1; border-bottom: 1.5px dotted #7B9599; margin: 0 5pt; transform: translateY(-3pt); }
.toc b { font-weight: normal; min-width: 14pt; text-align: right; }
.toc .t1 b { font-weight: bold; }
.cover img { width: 60mm; display: block; margin: 0; border: 0; }
.cover h1 { font-size: 40pt; line-height: 1.15; margin: 78mm 0 0; color: ${INK}; }
.cover p { font-size: 30pt; margin: 20mm 0 0; }
.cover p.ver { font-size: 16pt; font-weight: bold; margin: 12mm 0 0; }
h1 { font-size: 16pt; margin: 18pt 0 6pt; break-after: avoid; }
h2 { font-size: 13pt; margin: 14pt 0 5pt; break-after: avoid; }
h3 { font-size: 12pt; margin: 10pt 0 4pt; color: #225E66; break-after: avoid; }
p { margin: 0 0 6pt; } li { margin: 0 0 4pt; } ul, ol { margin: 0 0 8pt; padding-left: 20pt; }
blockquote { margin: 6pt 0 8pt; padding: 5pt 9pt; background: ${SOFT}; border-left: 3pt solid ${ACC}; break-inside: avoid; }
blockquote p { margin: 2pt 0; }
table { border-collapse: collapse; width: 100%; margin: 6pt 0 10pt; font-size: 10pt; break-inside: auto; }
tr { break-inside: avoid; } thead { display: table-header-group; }
th { background: ${ACC}; color: #fff; text-align: left; border: 1px solid ${ACC}; }
td { border: 0; border-bottom: 1px solid #AFBFC1; } td:first-child { font-weight: bold; }
th, td { padding: 3pt 5pt; vertical-align: middle; }
tbody tr:nth-child(odd) td { background: ${SOFT}; }
img { max-width: 100%; border: 0.5pt solid ${ACC}; display: block; margin: 8pt auto 2pt; }
p > em:only-child { display: block; text-align: center; font-size: 9pt; color: #5B6B72; margin-bottom: 10pt; }
a { color: inherit; text-decoration: none; }
p:has(+ p > img) { break-after: avoid; } p:has(> img) { break-after: avoid; break-inside: avoid; }
code { font: 10pt 'Courier New', monospace; } td code, th code { font-size: 8.5pt; overflow-wrap: anywhere; word-break: break-all; } table { table-layout: auto; } hr { display: none; }
`;
const cover = `<section class="cover"><img src="${b64('image1.jpeg')}"><h1>${COVER_TITLE}<br>${COVER_SUBJECT}</h1><p>${COVER_SUB}</p><p class="ver">Versão ${VERSION}</p></section>`;
const html = `<!doctype html><html lang="pt-BR"><meta charset="utf-8"><title>${COVER_TITLE} — ${COVER_SUBJECT}</title><style>${css}</style><body>${cover}${toc}${body}</body></html>`;
fs.writeFileSync('manual3.html', html);
const b = await chromium.launch({ executablePath: process.env.HOME + '/.cache/ms-playwright/chromium-1234/chrome-linux64/chrome', args: ['--no-sandbox', '--allow-file-access-from-files'] });
const p = await b.newPage();
await p.goto('file://' + process.cwd() + '/manual3.html', { waitUntil: 'load' });
await p.evaluate(() => document.querySelectorAll('img').forEach(i => { if (i.naturalWidth && i.naturalWidth < 700) i.style.maxWidth = '95mm'; }));
await p.pdf({ path: process.argv[3] || 'novo.pdf', preferCSSPageSize: true, printBackground: true });
await b.close();
console.log('ok');
