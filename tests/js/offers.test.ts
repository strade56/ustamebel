import { test } from 'node:test';
import assert from 'node:assert/strict';
import { bestId, sortOffers, WEIGHTS } from '../../resources/js/lib/offers.ts';

// Takliflar preview’idagi to‘rtta taklif (so‘m → tiyin)
const o = (id: number, som: number, days: number, w: number, rating: number) => ({ id, price: som * 100, days, warrantyMonths: w, master: { rating } });
const OFFERS = [o(1, 8_600_000, 12, 24, 4.9), o(2, 7_900_000, 16, 18, 4.8), o(3, 8_200_000, 14, 12, 4.7), o(4, 9_300_000, 10, 24, 4.6)];

test('best balance is Akmal Mebel, as in the preview', () => {
    assert.equal(bestId(OFFERS), 1);
    assert.equal(bestId(OFFERS.slice(0, 1)), null);
});

test('sorts by price, speed and rating', () => {
    assert.deepEqual(sortOffers(OFFERS, 'cheaper').map((x) => x.id), [2, 3, 1, 4]);
    assert.deepEqual(sortOffers(OFFERS, 'faster').map((x) => x.id), [4, 1, 3, 2]);
    assert.deepEqual(sortOffers(OFFERS, 'rating').map((x) => x.id), [1, 2, 3, 4]);
    assert.equal(sortOffers(OFFERS, 'recommended')[0].id, 1);
});

test('published ranking weights add up to 100 %', () => {
    assert.equal(Object.values(WEIGHTS).reduce((a, b) => a + b), 100);
});
