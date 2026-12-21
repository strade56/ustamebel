import { test, expect } from '@playwright/test';
import { state } from './helpers.mjs';
// Seed: 1,7,9 -> usta 1 (xaridorlar boshqa); 2,3 -> boshqa ustalar.
test('usta begona buyurtmani ko‘ra olmaydi', async ({ browser }) => {
  const c = await browser.newContext({ storageState: state('seller') });
  for (const id of [2, 3]) expect((await c.request.get(`/buyurtma/${id}`, { maxRedirects: 0 })).status()).toBe(404);
  expect((await c.request.get('/buyurtma/1', { maxRedirects: 0 })).status()).toBe(200); await c.close();
});
test('o‘lchovchi bosqichi o‘tgan buyurtmani ko‘rmaydi (SEC-11)', async ({ browser }) => {
  const c = await browser.newContext({ storageState: state('measurer') });
  expect((await c.request.get('/buyurtma/3', { maxRedirects: 0 })).status()).toBe(404); await c.close();
});
test('begona buyurtmaga to‘lov boshlash taqiqlangan', async ({ browser }) => {
  const c = await browser.newContext({ storageState: state('seller') });
  const r = await c.request.get('/buyurtma/2/tolov/advance', { maxRedirects: 0 }); expect([403, 404]).toContain(r.status()); await c.close();
});
