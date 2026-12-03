// Biblioteca de captura de telas para os manuais (Playwright). `mask(page)` aplica a censura ANTES de cada print, só visual:
//  - PEP: código D/449882-1 -> D/44••••-1 e valores em R$ (coluna Saldo PEP e janelas de PEP) -> só o 1º algarismo (R$ 4.•••,••);
//  - clientes/compradores: desfoque; campos rotulados com nome de pessoa (Responsável Execução, Usuário…): desfoque;
//  - usuários do sistema: "Usuário N" (precisa de names_groups.json na pasta de execução: lista de grupos de variantes de nome; NÃO versionar).
// Também: mark()/unmark() (marcadores numerados), go(), shot(). Requer libasound local (LD_LIBRARY_PATH) e storageState de login (state.json).
import { chromium } from 'playwright-core';
import fs from 'node:fs';
const NAMES = fs.existsSync('names_groups.json') ? JSON.parse(fs.readFileSync('names_groups.json', 'utf8')) : [];
const COMPANIES = [...(fs.existsSync('companies_names.json') ? JSON.parse(fs.readFileSync('companies_names.json', 'utf8')) : []), ...(fs.existsSync('extra_names.json') ? JSON.parse(fs.readFileSync('extra_names.json', 'utf8')) : [])]; // empresas parceiras + nomes avulsos (clientes, responsáveis que não são usuários)
export const UUID = '2fbf787c-84ac-4d7d-abce-7ed74138e6e4';
export const BASE = 'http://localhost:8000';
export async function open({ width = 2200, height = 1100, state = 'state.json' } = {}) {
  const exe = process.env.HOME + '/.cache/ms-playwright/chromium-1234/chrome-linux64/chrome';
  const browser = await chromium.launch({ executablePath: exe, args: ['--no-sandbox'] });
  const ctx = await browser.newContext({ storageState: state, viewport: { width, height }, locale: 'pt-BR' });
  return { browser, ctx, page: await ctx.newPage() };
}
// Censura de dados sensíveis, só visual (não dispara eventos nem altera o servidor).
export async function mask(page) {
  await page.evaluate(({ GROUPS, COMPANIES }) => {
    const codeRe = /\b([A-Z])\/(\d{2})(\d{2,4})-(\d)\b/g;                 // PEP: D/449882-1 -> D/44••••-1
    const moneyRe = /(-?\s*R\$\s*-?\s*)(\d)([\d.]*)(,)(\d{2})/g;            // R$ 4.528,63 -> R$ 4.•••,••
    const bullets = (s) => s.replace(/\d/g, '•');
    const maskMoney = (t) => t.replace(moneyRe, (m, pre, d1, rest, c, cents) => `${pre}${d1}${bullets(rest)}${c}••`);
    const walk = (root) => {
      const w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
      const nodes = []; while (w.nextNode()) nodes.push(w.currentNode);
      nodes.forEach(n => { n.nodeValue = n.nodeValue.replace(codeRe, (m, a, b, c, d) => `${a}/${b}${'•'.repeat(c.length)}-${d}`); });
    };
    walk(document.body);
    document.querySelectorAll('[title*="PEP"]').forEach(e => { e.title = e.title.replace(codeRe, (m, a, b, c, d) => `${a}/${b}${'•'.repeat(c.length)}-${d}`); });
    // coluna Saldo PEP: mascara os valores monetários da coluna
    document.querySelectorAll('table').forEach(t => {
      const ths = [...t.querySelectorAll('thead th')]; const idx = ths.findIndex(th => /saldo\s*pep/i.test(th.textContent));
      if (idx < 0) return;
      t.querySelectorAll('tbody tr').forEach(tr => { const td = tr.children[idx]; if (td) { const w = document.createTreeWalker(td, NodeFilter.SHOW_TEXT); const ns = []; while (w.nextNode()) ns.push(w.currentNode); ns.forEach(n => n.nodeValue = maskMoney(n.nodeValue)); } });
    });
    // qualquer bloco que fale de PEP (modal financeiro etc.)
    document.querySelectorAll('.modal.show, [id*="pep" i], [class*="pep" i]').forEach(box => { if (/PEP/i.test(box.textContent)) { const w = document.createTreeWalker(box, NodeFilter.SHOW_TEXT); const ns = []; while (w.nextNode()) ns.push(w.currentNode); ns.forEach(n => n.nodeValue = maskMoney(n.nodeValue)); } });
    // clientes / compradores: desfoca
    document.querySelectorAll('dt').forEach(dt => { if (/^(Cliente|Comprador)/i.test(dt.textContent.trim())) { const dd = dt.nextElementSibling; if (dd) dd.style.filter = 'blur(7px)'; } });
    document.querySelectorAll('input[wire\\:model\\.defer="comprador"], input[wire\\:model\\.defer="endereco"]').forEach(i => i.style.filter = 'blur(6px)');

    // campos rotulados com nome de pessoa fora da tabela de usuários: desfoca o valor ao lado do rótulo
    const labelRe = /^(Cliente|Comprador|Responsável( Execução)?|Responsável pelo informe|Encarregado( responsável)?|Usuario|Usuário|Executor|Solicitante|Fiscal|Fiscalizado por|Supervisor)\s*:?$/i;
    document.querySelectorAll('div,span,dt,label,small').forEach(el => {
      if (el.children.length === 0 && labelRe.test(el.textContent.trim()) && el.nextElementSibling) el.nextElementSibling.style.filter = 'blur(6px)';
    });
    // subtexto sob a coluna Empresa (nomes de responsáveis da empreiteira)
    document.querySelectorAll('table').forEach(t => {
      const ths = [...t.querySelectorAll('thead th')]; const idx = ths.findIndex(th => /^empresa$/i.test(th.textContent.trim()));
      if (idx < 0 || t.closest('[aria-label*="Lista para"]')) return;
      t.querySelectorAll('tbody tr').forEach(tr => { const td = tr.children[idx]; td && td.querySelectorAll('.ops-sub').forEach(x => x.style.filter = 'blur(5px)'); });
    });
    // histórico de produção (nomes de quem fez cada etapa)
    document.querySelectorAll('.modal .hi-v').forEach(x => { if (/^[A-ZÀ-Ú][\p{L}'. ]{3,}$/u.test(x.textContent.trim()) && x.textContent.trim().split(/\s+/).length >= 2 && !/^(Pagamento|Fiscalização|Execução|Medição)/i.test(x.textContent.trim())) x.style.filter = 'blur(6px)'; });
    document.querySelectorAll('img').forEach(i => { if (i.complete && i.naturalWidth === 0 && !i.src.startsWith('data:')) i.style.visibility = 'hidden'; });
    // colunas com nome de pessoa (Responsável, Devolvido por, Solicitante…): desfoca as células
    document.querySelectorAll('table').forEach(t => {
      [...t.querySelectorAll('thead th')].forEach((th, i) => { if (!/^(respons[aá]vel|devolvido por|solicitante|encarregado|usu[aá]rio)/i.test(th.textContent.trim())) return;
        t.querySelectorAll('tbody tr').forEach(tr => { const td = tr.children[i]; if (td && !/^Usuário \d+/.test(td.textContent.trim())) td.style.filter = 'blur(5px)'; }); });
    });
    // e-mails (identificam pessoas): troca por um endereço genérico
    const mailRe = /[\w.+-]+@[\w-]+(\.[\w-]+)+/g;
    { const mw = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT); const mn = []; while (mw.nextNode()) mn.push(mw.currentNode); mn.forEach(n => { if (n.parentElement && /^(SCRIPT|STYLE)$/.test(n.parentElement.tagName)) return; if (mailRe.test(n.nodeValue)) { mailRe.lastIndex = 0; n.nodeValue = n.nodeValue.replace(mailRe, 'usuario@edp.com'); } mailRe.lastIndex = 0; });
      document.querySelectorAll('[title],[aria-label],[href^="mailto:"]').forEach(e => { ['title', 'aria-label', 'href'].forEach(a => { const v = e.getAttribute(a); if (v && mailRe.test(v)) { mailRe.lastIndex = 0; e.setAttribute(a, v.replace(mailRe, 'usuario@edp.com')); } mailRe.lastIndex = 0; }); }); }
    // pessoas (usuários do sistema): troca por "Usuário N"
    if (GROUPS.length) {
      const map = new Map(); const esc = (x) => x.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      GROUPS.forEach((g, i) => g.forEach(v => map.set(v.toLowerCase(), i)));
      const all = [...map.keys()].sort((a, b) => b.length - a.length);
      const re = new RegExp('(?<![\\p{L}])(?:' + all.map(esc).join('|') + ')(?![\\p{L}])', 'giu');
      const lab = new Map(); const label = (m) => { const gi = map.get(m.toLowerCase()); if (!lab.has(gi)) lab.set(gi, 'Usuário ' + (lab.size + 1)); return lab.get(gi); };
      const w2 = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT); const ns2 = []; while (w2.nextNode()) ns2.push(w2.currentNode);
      ns2.forEach(n => { if (n.parentElement && /^(SCRIPT|STYLE)$/.test(n.parentElement.tagName)) return; if (re.test(n.nodeValue)) { re.lastIndex = 0; n.nodeValue = n.nodeValue.replace(re, label); } re.lastIndex = 0; });
      document.querySelectorAll('[title],[aria-label],[placeholder]').forEach(e => ['title', 'aria-label'].forEach(a => { const v = e.getAttribute(a); if (v && re.test(v)) { re.lastIndex = 0; e.setAttribute(a, v.replace(re, label)); } re.lastIndex = 0; }));
    }
    // empresas parceiras: desfoca o nome onde aparecer (texto, selects e campos)
    if (COMPANIES.length) {
      const esc2 = (x) => x.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      const cre = new RegExp('(?<![\\p{L}])(?:' + COMPANIES.map(esc2).join('|') + ')(?![\\p{L}])', 'iu');
      const cw = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT); const cn = []; while (cw.nextNode()) cn.push(cw.currentNode);
      cn.forEach(n => {
        const p = n.parentElement; if (!p || /^(SCRIPT|STYLE|OPTION|TEXTAREA)$/.test(p.tagName) || p.closest('.__m') || !cre.test(n.nodeValue)) return;
        const gre = new RegExp(cre.source, 'giu'); const frag = document.createDocumentFragment(); let last = 0, m;
        while ((m = gre.exec(n.nodeValue))) { frag.append(n.nodeValue.slice(last, m.index)); const s = document.createElement('span'); s.style.filter = 'blur(6px)'; s.textContent = m[0]; frag.append(s); last = m.index + m[0].length; }
        frag.append(n.nodeValue.slice(last)); n.replaceWith(frag);
      });
      document.querySelectorAll('select').forEach(sel => { if (cre.test(sel.selectedOptions[0]?.textContent || '')) sel.style.filter = 'blur(6px)'; });
      document.querySelectorAll('input[type=text],input:not([type])').forEach(i => { if (cre.test(i.value || '')) i.style.filter = 'blur(6px)'; });
      document.querySelectorAll('.choices__item,.select2-selection__rendered,.ts-control').forEach(e => { if (cre.test(e.textContent)) e.style.filter = 'blur(6px)'; });
    }
  }, { GROUPS: NAMES, COMPANIES });
}
export const visible = async (page, sel) => (await page.locator(sel).first().innerText().catch(() => '')).replace(/\s+/g, ' ');

// marcadores numerados (vermelhos) sobre elementos; dx/dy deslocam a partir do canto superior esquerdo do elemento
export async function mark(page, items) {
  for (const [n, loc, dx = -6, dy = -26] of items) {
    const b = await loc.first().boundingBox().catch(() => null);
    if (!b) { console.log('SEM BOX', n); continue; }
    await page.evaluate(([t, x, y]) => {
      const d = document.createElement('div'); d.className = '__m'; d.textContent = t;
      d.style.cssText = `position:fixed;left:${x}px;top:${y}px;width:30px;height:30px;border-radius:50%;background:#e5173f;color:#fff;font:700 17px/30px sans-serif;text-align:center;z-index:99999;box-shadow:0 0 0 3px #fff,0 2px 8px rgba(0,0,0,.4)`;
      document.body.appendChild(d);
    }, [String(n), b.x + dx, b.y + dy]);
  }
}
export const unmark = (page) => page.evaluate(() => document.querySelectorAll('.__m').forEach(e => e.remove()));
export async function go(page, path, wait = 1600) { await page.goto(BASE + path, { waitUntil: "load", timeout: 90000 }); await page.waitForTimeout(wait); }
export const shot = async (page, name) => { await mask(page); await page.screenshot({ path: `shots/pg/${name}.png` }); };
