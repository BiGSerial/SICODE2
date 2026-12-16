// Busca de telas (docs/BUSCA_DE_TELAS.md): do que a pessoa digitou para a ordem dos resultados. Sem DOM, para o teste rodar no Node.
// O texto manda; o contexto (atividade aberta, papel, uso) só desempata.
const POINTS = { literal: 30, exactName: 100, exactAlias: 90, name: 40, alias: 30, path: 25, phrase: 15, service: 25, role: 15, uses: 20 };

const singular = (word) => {
    if (word.length < 4) {
        return word === 'ovs' ? 'ov' : word === 'ris' ? 'ri' : word;
    }

    return word.replace(/(oes|aes)$/, 'ao').replace(/ais$/, 'al').replace(/eis$/, 'el').replace(/res$/, 'r').replace(/([^s])s$/, '$1');
};

const distance = (a, b, max) => {
    if (Math.abs(a.length - b.length) > max) {
        return max + 1;
    }

    const rows = [Array.from({ length: b.length + 1 }, (_, j) => j)];

    for (let i = 1; i <= a.length; i += 1) {
        rows[i] = [i];

        for (let j = 1; j <= b.length; j += 1) {
            const same = a[i - 1] === b[j - 1] ? 0 : 1;
            rows[i][j] = Math.min(rows[i - 1][j] + 1, rows[i][j - 1] + 1, rows[i - 1][j - 1] + same);

            if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) {
                rows[i][j] = Math.min(rows[i][j], rows[i - 2][j - 2] + 1); // letras trocadas
            }
        }
    }

    return rows[a.length][b.length];
};

export const createSearch = ({ entries, vocabulary }) => {
    const stop = new Set(vocabulary.stop);
    const phrases = Object.entries(vocabulary.phrases);
    const same = new Map();
    vocabulary.synonyms.forEach((group) => group.forEach((word) => same.set(word, new Set([...(same.get(word) || []), ...group]))));

    const plain = (text) => {
        const clean = ` ${String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim()} `;

        return phrases.reduce((value, [from, to]) => value.replaceAll(` ${from} `, ` ${to} `), clean).trim();
    };
    const words = (text) => {
        const all = plain(text).split(' ').filter(Boolean);
        const useful = all.filter((word) => !stop.has(word));

        return [...new Set((useful.length ? useful : all).map(singular))];
    };
    const literal = (text) => plain(text).split(' ').map(singular).join(' '); // com as palavras vazias: "meus ris" é diferente de "ri"
    const key = (list) => [...list].sort().join(' ');

    const indexed = entries.map((entry) => {
        const aliases = entry.aliases.map(words);

        return { entry, literal: literal(entry.name), name: words(entry.name), aliases, alias: [...new Set(aliases.flat())], path: words(entry.path), phrase: words(entry.phrase) };
    });

    const similar = (word, list) => word.length >= 4 && list.some((item) => item.length >= 4 && distance(word, item, word.length >= 8 ? 2 : 1) <= (word.length >= 8 ? 2 : 1));

    // Quanto a palavra vale neste texto: igual, começo da palavra (a pessoa ainda está digitando), sinônimo ou letra trocada.
    const match = (word, list, typing) => {
        if (list.includes(word)) {
            return 1;
        }

        if (typing && word.length >= 2 && list.some((item) => item.startsWith(word))) {
            return 0.85;
        }

        if (same.has(word) && list.some((item) => same.get(word).has(item))) {
            return 0.7;
        }

        return similar(word, list) ? 0.5 : 0;
    };

    const score = (item, query, typed, context) => {
        let total = 0;
        let found = 0;

        query.forEach((word, i) => {
            const typing = i === query.length - 1 || word.length >= 4;
            const points = Math.max(
                POINTS.name * match(word, item.name, typing),
                POINTS.alias * match(word, item.alias, typing),
                POINTS.path * match(word, item.path, typing),
                POINTS.phrase * match(word, item.phrase, typing),
            );
            found += points > 0 ? 1 : 0;
            total += points;
        });

        // Palavra que não casou com nada derruba o resultado: "ads da fiscalização" não pode trazer tudo da Fiscalização na frente.
        if (found < Math.ceil(query.length / 2)) {
            return 0;
        }

        total *= (found / query.length) ** 2;
        const wanted = key(query);

        if (key(item.name) === wanted) {
            total += POINTS.exactName;
        } else if (item.aliases.some((alias) => key(alias) === wanted)) {
            total += POINTS.exactAlias;
        }

        // O nome da tela inteiro dentro da pergunta: "onde estão meus ris".
        total += item.literal === typed || (item.literal.includes(' ') && ` ${typed} `.includes(` ${item.literal} `)) ? POINTS.literal : 0;
        const { entry } = item;
        total += entry.service && entry.service === context.service ? POINTS.service : 0;
        total += entry.role && entry.role === context.role ? POINTS.role : 0;
        total += Math.min(POINTS.uses, (entry.uses || 0) * 4);
        total += entry.weight || 0;

        return total - item.name.length; // empate: o nome mais curto é o mais direto
    };

    // Mesmo nome em muitas atividades ("Despachar uma obra") não pode ocupar a lista inteira.
    const spread = (list, limit, perName) => {
        const seen = new Map();

        return list.filter(({ entry }) => {
            const times = (seen.get(`${entry.kind}:${entry.name}`) || 0) + 1;
            seen.set(`${entry.kind}:${entry.name}`, times);

            return times <= perName;
        }).slice(0, limit);
    };

    return {
        find: (text, context = {}, limit = 12) => {
            const query = words(text);
            const typed = literal(text);

            if (!query.length) {
                return [];
            }

            const ranked = indexed.map((item) => ({ entry: item.entry, score: score(item, query, typed, context) })).sort((a, b) => b.score - a.score);
            const floor = Math.max(4, ranked[0]?.score * 0.2); // muito abaixo do primeiro só polui

            return spread(ranked.filter((r) => r.score > floor), limit, 3).map((r) => r.entry);
        },
        // Nada digitado: o que a pessoa mais abre pela busca e as telas da atividade em que ela está.
        start: (context = {}) => {
            const used = entries.filter((e) => e.uses > 0).sort((a, b) => b.uses - a.uses).slice(0, 5);
            const here = entries.filter((e) => e.kind === 'tela' && e.service && e.service === context.service && e.role === context.role && !used.includes(e)).slice(0, 7);

            // Fora de uma atividade: a porta de entrada de cada uma.
            const doors = here.length ? [] : entries.filter((e) => e.kind === 'tela' && e.role === 'service' && ['services.main', 'construction.main'].includes(e.route) && !e.id.includes(':') && !used.includes(e)).slice(0, 7);

            return { used, here, doors };
        },
    };
};
