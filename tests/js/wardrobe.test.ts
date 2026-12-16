import { test } from 'node:test';
import assert from 'node:assert/strict';
import { area, estimate, surchargePct, type Formula } from '../../resources/js/lib/wardrobe.ts';
import { moneyRange } from '../../resources/js/lib/format.ts';

const F: Formula = { materials: { LDSP: 1_250_000, MDF: 1_650_000, Akril: 2_100_000 }, doorPrice: 250_000, baseDepth: 600, lowBps: 9200, highBps: 11000 };
const plain = (s: string) => s.replaceAll(' ', ' ');

test('preview misoli: 2400×2600×600, 3 eshik, LDSP -> 7,9 – 9,4 mln', () => {
    const r = estimate({ w: 2400, h: 2600, d: 600, doors: 3, material: 'LDSP', color: 0 }, F);
    assert.equal(r.low, 786_600_000);
    assert.equal(r.high, 940_500_000);
    assert.equal(plain(moneyRange(r.low, r.high)), '7,9 – 9,4 mln so‘m');
    assert.equal(area({ w: 2400, h: 2600, d: 600, doors: 3, material: 'LDSP', color: 0 }), '6,24');
});

test('eng katta qiymatlarda aniqlik yo‘qolmaydi', () => {
    const r = estimate({ w: 4000, h: 3000, d: 900, doors: 4, material: 'Akril', color: 0 }, F);
    assert.equal(r.low, Math.floor((3_780_000_000 + 100_000_000) * 0.92));
});

test('material ustamasi formuladan', () => {
    assert.equal(surchargePct(F, 'MDF'), 32);
    assert.equal(surchargePct(F, 'Akril'), 68);
});
