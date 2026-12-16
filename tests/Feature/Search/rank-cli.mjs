// Ponte do teste: recebe o índice e as perguntas em JSON e devolve os ids na ordem do resources/js/search/rank.js.
import { readFileSync } from 'node:fs';
import { createSearch } from '../../../resources/js/search/rank.js';

const { data, queries } = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const search = createSearch(data);
console.log(JSON.stringify(queries.map(([text, context]) => search.find(text, context || {}).map((e) => e.id))));
