// Prova de atividades no navegador (docs/upgrade/PROVAS_ATIVIDADES.md).
// Abre cada tela do roteiro como o usuário real, interage sem gravar nada e registra erros.
// Roda no container mcr.microsoft.com/playwright (ver run.sh). Uso: node crawl.cjs <base-url> <sessoes.json> <roteiro.json> <saida.jsonl>
const fs = require('fs');
const { chromium } = require('playwright');

const [, , BASE, SESS, ROT, OUT] = process.argv;
const sess = JSON.parse(fs.readFileSync(SESS, 'utf8'));
const rot = JSON.parse(fs.readFileSync(ROT, 'utf8'));
const SHOTS = OUT.replace(/\.jsonl$/, '') + '-falhas';

// Verbos que gravam: nunca clicar (a cópia de produção tem que ficar igual entre as rodadas).
const PERIGO = /(save|salv|finish|finaliz|conclu|complet|delete|remov|exclu|destroy|assum|att|go_|reject|rejeit|recus|aprov|approv|cancel|transfer|dispatch|despach|send|envi|confirm|store|update|atualiz|import|upload|logout|reset|clear|limpar|toggle|status|select|check|mark|assign|atribu|reabr|reopen|devolv|return|retorn|liber|releas|sync|refresh|export|excel|download|gerar|print)/i;
const ABRE = /(\$emit|emitTo|show|open|abrir|view|ver|info|detail|detalh|modal)/i;

function pages() {
    const list = [];
    for (const folder of rot.atividades) {
        const uuid = sess.servicos[folder];
        if (!uuid) continue;
        for (const p of rot.porAtividade) {
            const persona = p.persona === 'exec' ? `exec_${folder}` : p.persona;
            list.push({ id: `${folder}:${p.path}`, persona, grupo: p.grupo, path: p.path.replace('{s}', uuid), atividade: folder });
        }
    }
    for (const p of rot.paginas) list.push({ id: `${p.persona}:${p.path}`, ...p });
    return list;
}

async function waitLivewire(page) {
    await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
}

// Espera a tela "assentar": sem skeleton/indicador de carregamento visível e a contagem de linhas igual
// em 3 leituras seguidas (listas com wire:init carregam depois do networkidle). Máx. ~15 s.
async function settle(page) {
    let last = -1;
    let same = 0;
    for (let i = 0; i < 30 && same < 3; i++) {
        await page.waitForTimeout(500);
        const s = await page.evaluate(() => {
            const loading = [...document.querySelectorAll('.ops-skeleton, [wire\\:loading], .loading-aurora[aria-busy="true"]')].some((el) => el.offsetParent !== null);
            // Tabelas do debugbar não contam (a versão 4, do Laravel 13, injeta outro número de linhas que a 3).
            return { rows: [...document.querySelectorAll('table tbody tr')].filter((tr) => !tr.closest('.phpdebugbar')).length, loading };
        }).catch(() => ({ rows: -2, loading: false }));
        if (!s.loading && s.rows === last) same++;
        else same = 0;
        last = s.rows;
    }
    return last;
}

async function probe(context, item) {
    const page = await context.newPage();
    const r = { id: item.id, grupo: item.grupo, persona: item.persona, path: item.path, status: null, final: null, erros: [], externos: [], livewire: { ok: 0, falhas: [] }, passos: [], linhas: null, titulo: null, ms: 0 };
    const origin = new URL(BASE).origin;
    const own = (u) => u.startsWith(origin);
    const short = (u) => u.replace(origin, '').slice(0, 160);
    const t0 = Date.now();

    // "Failed to load resource" do console não diz a URL: quem registra recurso com falha são os handlers de
    // response/requestfailed abaixo, separando o que é do SICODE (falha) do que é externo/CDN (só registro).
    page.on('console', (m) => { if (m.type() === 'error' && !/^Failed to load resource/.test(m.text())) r.erros.push(`console: ${m.text().slice(0, 300)}`); });
    page.on('requestfailed', (req) => {
        const msg = `rede: ${req.failure()?.errorText || '?'} ${short(req.url())}`;
        if (own(req.url()) && !/ERR_ABORTED/.test(msg)) r.erros.push(msg); else r.externos.push(msg);
    });
    page.on('pageerror', (e) => r.erros.push(`js: ${String(e.message).slice(0, 300)}`));
    page.on('response', (res) => {
        const u = res.url();
        if (res.status() >= 400 && res.request().resourceType() !== 'document') {
            // Arquivo gerenciado (evidência, anexo, foto) não existe nesta cópia: o banco é da produção, os arquivos
            // físicos ficam no servidor. É limite do ambiente de provas, não quebra do código.
            const semArquivo = res.status() === 404 && /^\/(files|storage)\//.test(short(u));
            (own(u) && !semArquivo ? r.erros : r.externos).push(`http ${res.status()} ${short(u)}`);
        }
        if (!/\/livewire[^/]*\/(message|update)/.test(u)) return;
        // Tamanho da requisição (limites payload.* do Livewire 4: max_size, max_components, max_calls).
        try {
            const body = res.request().postData() || '';
            const json = JSON.parse(body || '{}');
            const comps = Array.isArray(json.components) ? json.components : [];
            const calls = comps.reduce((m, c) => Math.max(m, (c.calls || []).length), 0);
            const p = r.livewire.payload || (r.livewire.payload = { bytes: 0, componentes: 0, chamadas: 0 });
            p.bytes = Math.max(p.bytes, Buffer.byteLength(body));
            p.componentes = Math.max(p.componentes, comps.length);
            p.chamadas = Math.max(p.chamadas, calls);
        } catch (e) { /* corpo não-JSON: ignora */ }
        if (res.status() >= 400) r.livewire.falhas.push(`${res.status()} ${u.replace(BASE, '')}`);
        else r.livewire.ok++;
    });

    try {
        const resp = await page.goto(BASE + item.path, { waitUntil: 'domcontentloaded', timeout: 60000 });
        r.status = resp ? resp.status() : null;
        await waitLivewire(page);
        r.linhas = await settle(page);
        r.final = page.url().replace(BASE, '');

        const html = await page.content();
        if (/Whoops|ignition|Server Error|SQLSTATE|ErrorException/.test(html) && (r.status >= 500 || /ignition/.test(html))) r.erros.push('pagina: tela de erro do Laravel');
        r.titulo = (await page.locator('h1, h2, .mp-hero-title, .ops-hero-title').first().textContent({ timeout: 2000 }).catch(() => null))?.trim().slice(0, 80) || null;

        // 1) busca
        const busca = await page.evaluateHandle(() => [...document.querySelectorAll('input')].find((el) => el.offsetParent && [...el.attributes].some((a) => a.name.startsWith('wire:model') && /search|busca|filtro|query|term/i.test(a.value))));
        if (busca && (await busca.asElement())) {
            const el = busca.asElement();
            await el.fill('a');
            await page.waitForTimeout(900);
            await waitLivewire(page);
            await el.fill('');
            await page.waitForTimeout(900);
            await waitLivewire(page);
            r.passos.push('busca');
        }

        // 2) paginação
        // O template de paginação do Livewire 3 tem duas navegações (a de celular, escondida, vem antes): pega a VISÍVEL.
        const prox = page.locator('.pagination a[rel="next"], .pagination button[wire\\:click*="nextPage"], [wire\\:click*="nextPage"]').filter({ visible: true }).first();
        if (await prox.count()) {
            await prox.click({ timeout: 5000 }).catch(() => {});
            await waitLivewire(page);
            r.passos.push('pagina2');
        }

        // 3) abrir o primeiro botão que só mostra (modal/detalhe) e fechar
        const alvo = await page.evaluateHandle(({ abre, perigo }) => {
            const A = new RegExp(abre, 'i');
            const P = new RegExp(perigo, 'i');
            return [...document.querySelectorAll('[wire\\:click], [wire\\:click\\.prevent]')].find((el) => {
                if (!el.offsetParent || el.disabled) return false;
                // $dispatch/$dispatchTo do Livewire 3 = $emit/$emitTo do v2: normaliza para o critério ser o mesmo nas duas
                // versões (sem isso a palavra "dispatch" caía na lista de verbos que gravam e o botão de "ver" era ignorado).
                const v = (el.getAttribute('wire:click') || el.getAttribute('wire:click.prevent') || '').replace(/\$dispatch(To|Self)?\(/g, '$emit$1(');
                const txt = (el.textContent || '') + ' ' + (el.getAttribute('title') || '');
                return A.test(v) && !P.test(v) && !P.test(txt);
            });
        }, { abre: ABRE.source, perigo: PERIGO.source });
        if (alvo && (await alvo.asElement())) {
            await alvo.asElement().click({ timeout: 5000 }).catch(() => {});
            await waitLivewire(page);
            const modal = await page.locator('.modal.show').count();
            r.passos.push(modal ? 'abriu-modal' : 'clicou-ver');
            await page.keyboard.press('Escape').catch(() => {});
            await waitLivewire(page);
        }
    } catch (e) {
        r.erros.push(`crawl: ${String(e.message).split('\n')[0].slice(0, 200)}`);
    }

    r.ms = Date.now() - t0;
    if (r.erros.length || r.livewire.falhas.length || (r.status && r.status >= 500)) {
        fs.mkdirSync(SHOTS, { recursive: true });
        await page.screenshot({ path: `${SHOTS}/${item.id.replace(/[^a-z0-9]+/gi, '_')}.png`, fullPage: false }).catch(() => {});
    }
    await page.close();
    return r;
}

(async () => {
    const browser = await chromium.launch();
    const out = fs.createWriteStream(OUT);
    const host = new URL(BASE).hostname;
    const contexts = {};

    const filtro = process.env.PROVAS_FILTRO ? new RegExp(process.env.PROVAS_FILTRO) : null;
    for (const item of pages()) {
        if (filtro && !filtro.test(item.id)) continue;
        const persona = sess.personas[item.persona];
        if (!persona) { out.write(JSON.stringify({ id: item.id, path: item.path, erros: [`persona ${item.persona} ausente`] }) + '\n'); continue; }
        if (!contexts[item.persona]) {
            contexts[item.persona] = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'pt-BR' });
            await contexts[item.persona].addCookies([{ name: sess.cookie, value: persona.cookie, domain: host, path: '/', httpOnly: true }]);
        }
        const r = await probe(contexts[item.persona], item);
        out.write(JSON.stringify(r) + '\n');
        const flag = r.erros.length || r.livewire.falhas.length || (r.status >= 500) ? 'FALHA' : 'ok';
        console.log(`${flag.padEnd(5)} ${String(r.status).padEnd(4)} ${r.id.padEnd(48)} lw=${r.livewire.ok}/${r.livewire.falhas.length} linhas=${r.linhas} ${r.passos.join(',')} ${r.erros[0] ? '| ' + r.erros[0].slice(0, 90) : ''}`);
    }
    out.end();
    await browser.close();
})();
