// lang/uz.json (lotin) -> lang/uz_Cyrl.json (kirill) qoralamasi.
// Ishlatish: node scripts/translit-uz.mjs
// :placeholder va brend nomlari o‘zgarmaydi. Natijani ona tili egasi tekshirishi kerak (PLAN.md, ochiq savol 17).
import { readFileSync, writeFileSync } from 'node:fs';

const KEEP = ['UstaMebel', 'Payme', 'Click', 'Telegram', 'Pro', 'SMS', 'PDF', 'STIR', 'LDSP', 'MDF', 'Egger', 'Blum', 'Humo', 'Uzcard', 'Visa', 'Up', 'Sandbox', 'JPG', 'PNG', 'XLSX', 'ID', 'stub'];
const PAIRS = [
    ['O‘', 'Ў'], ['o‘', 'ў'], ['G‘', 'Ғ'], ['g‘', 'ғ'],
    ['Yo‘', 'Йў'], ['yo‘', 'йў'], ['Yu‘', 'Йў'], ['yu‘', 'йў'],
    ['Sh', 'Ш'], ['sh', 'ш'], ['Ch', 'Ч'], ['ch', 'ч'],
    ['Yo', 'Ё'], ['yo', 'ё'], ['Yu', 'Ю'], ['yu', 'ю'], ['Ya', 'Я'], ['ya', 'я'], ['Ye', 'Е'], ['ye', 'е'],
    ['’', 'ъ'],
];
const SINGLE = {
    a: 'а', b: 'б', d: 'д', e: 'е', f: 'ф', g: 'г', h: 'ҳ', i: 'и', j: 'ж', k: 'к', l: 'л', m: 'м', n: 'н', o: 'о', p: 'п',
    q: 'қ', r: 'р', s: 'с', t: 'т', u: 'у', v: 'в', x: 'х', y: 'й', z: 'з', c: 'с', w: 'в',
};

// Lotin imlosi bilan to‘g‘ri chiqmaydigan o‘zlashma so‘zlar (qo‘shimchasi bilan ham ishlaydi)
const STEMS = [['escrow', 'эскроу'], ['Escrow', 'Эскроу'], ['smeta', 'смета'], ['Smeta', 'Смета'], ['navigatsiya', 'навигация'], ['Navigatsiya', 'Навигация'], ['ICan’ga', 'ICan’га']];

function word(w) {
    if (KEEP.includes(w)) return w;
    const stem = STEMS.find(([lat]) => w.startsWith(lat));
    if (stem) return stem[1] + word(w.slice(stem[0].length));
    let out = '';
    for (let i = 0; i < w.length; ) {
        // so‘z boshidagi "e" -> "э"
        if ((w[i] === 'e' || w[i] === 'E') && i === 0) { out += w[i] === 'e' ? 'э' : 'Э'; i++; continue; }
        const pair = PAIRS.find(([lat]) => w.startsWith(lat, i));
        if (pair) { out += pair[1]; i += pair[0].length; continue; }
        const lower = w[i].toLowerCase();
        const cyr = SINGLE[lower];
        out += cyr ? (w[i] === lower ? cyr : cyr.toUpperCase()) : w[i];
        i++;
    }
    return out;
}

const translit = (s) => s.replace(/:[a-z_]+|[A-Za-z‘’]+/g, (m) => (m.startsWith(':') ? m : word(m)));

const src = JSON.parse(readFileSync('lang/uz.json', 'utf8'));
const out = Object.fromEntries(Object.entries(src).map(([k, v]) => [k, translit(v)]));
writeFileSync('lang/uz_Cyrl.json', JSON.stringify(out, null, 4) + '\n');
console.log(`uz_Cyrl.json: ${Object.keys(out).length} ta kalit`);
