// node --test tests/js — Node 24 TypeScript turlarini o‘zi olib tashlaydi, qo‘shimcha paket kerak emas.
// tests/Unit/MoneyTest.php bilan bir xil holatlar: PHP va TS formatlari mos bo‘lishi shart.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { decimal, maskPhone, millions, money, moneyRange, normalizePhone, parseSom, phone } from '../../resources/js/lib/format.ts';

const plain = (s: string) => s.replaceAll(' ', ' ');

test('money', () => {
    assert.equal(plain(money(1_250_000_000)), '12 500 000 so‘m');
    assert.equal(plain(money(0)), '0 so‘m');
    assert.equal(plain(money(99)), '1 so‘m');
    assert.equal(plain(money(149)), '1 so‘m');
    assert.equal(plain(money(150)), '2 so‘m');
    assert.equal(plain(money(-28_250_000)), '−282 500 so‘m');
    assert.equal(plain(money(100_000, 'ru')), '1 000 сум');
    assert.equal(plain(money(100_000, 'uz_Cyrl')), '1 000 сўм');
});

test('range', () => {
    assert.equal(plain(moneyRange(786_600_000, 940_500_000)), '7,9 – 9,4 mln so‘m');
    assert.equal(millions(5_000_000), '0,1');
    assert.equal(millions(4_999_999), '0');
    assert.equal(millions(1_800_000_000), '18');
});

test('phone', () => {
    assert.equal(normalizePhone('+998 90 123 45 67'), '998901234567');
    assert.equal(normalizePhone('90 123-45-67'), '998901234567');
    assert.equal(normalizePhone('+998 90 123 45'), null);
    assert.equal(phone('998901234567'), '+998 90 123 45 67');
    assert.equal(maskPhone('901234567'), '+998 90 123 45 67');
    assert.equal(maskPhone('+998 90 12'), '+998 90 12');
    assert.equal(maskPhone('+998 90 123 45 67 89'), '+998 90 123 45 67');
});

test('decimal uses a comma', () => {
    assert.equal(decimal(4.8), '4,8');
    assert.equal(decimal('7'), '7');
    assert.equal(decimal(5, 1), '5,0');
});

test('parseSom never multiplies the price', () => {
    for (const v of ['1000000', '1 000 000', '1.000.000', '1,000,000', '1000000.5', '1000000,50', '1,000,000.50', '1000000.555', '1000000.', '1\u00a0000.000', '1\u00a0000\u00a0000.5']) assert.equal(parseSom(v), 1_000_000, v);
    for (const v of ['', '-5', '−1000000', 'abc']) assert.equal(parseSom(v), null, v);
});
