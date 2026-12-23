import { test, expect } from '@playwright/test';
import { state } from './helpers.mjs';
test('buyurtma fayli: mehmon → kirish, mavjud bo‘lmagan media → 404', async ({ request, browser }) => {
  expect((await request.get('/buyurtma/1/fayl/1', { maxRedirects: 0 })).status()).toBe(302);
  const c = await browser.newContext({ storageState: state('buyer') });
  expect((await c.request.get('/buyurtma/1/fayl/99999999')).status()).toBe(404); await c.close();
});
test('smeta.pdf: egasi PDF oladi, o‘lchovchi olmaydi', async ({ browser }) => {
  const b = await browser.newContext({ storageState: state('buyer') });
  const r = await b.request.get('/buyurtma/1/smeta.pdf');
  expect(r.status()).toBe(200); expect(r.headers()['content-type']).toContain('application/pdf');
  expect((await r.body()).subarray(0, 4).toString()).toBe('%PDF'); await b.close();
  const m = await browser.newContext({ storageState: state('measurer') });
  expect((await m.request.get('/buyurtma/1/smeta.pdf')).status()).toBe(404); await m.close();
});
