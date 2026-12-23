import { test, expect } from '@playwright/test';
import { state } from './helpers.mjs';
// Begona rol bilan yozuv yo‘llari rad etilishi kerak (403). Ruxsatli rol bilan yuborilmaydi — ma’lumot o‘zgarmaydi.
const CASES = [
  ['buyer', 'PUT', '/usta/profil/narxlar'], ['buyer', 'POST', '/usta/moliya/yechish'],
  ['seller', 'POST', '/admin/sozlamalar'], ['seller', 'POST', '/olchovchi/buyurtma/1/dalolatnoma'],
  ['measurer', 'POST', '/usta/portfolio'], ['moderator', 'POST', '/admin/sozlamalar'],
  ['moderator', 'POST', '/admin/qaytarishlar/1/qolda'],
];
async function xsrf(ctx) { const c = (await ctx.storageState()).cookies.find((x) => x.name === 'XSRF-TOKEN'); return c ? decodeURIComponent(c.value) : ''; }
for (const [role, method, url] of CASES) test(`${role} ${method} ${url} → 403`, async ({ browser }) => {
  const c = await browser.newContext({ storageState: state(role) });
  const r = await c.request.fetch(url, { method, data: {}, maxRedirects: 0, headers: { 'X-XSRF-TOKEN': await xsrf(c) } });
  expect([403, 404]).toContain(r.status()); // 404 — model topilmasa (bog‘lash rol tekshiruvidan oldin)
  expect(r.status()).not.toBe(200); await c.close();
});
test('mehmon yozuv yo‘liga kirolmaydi', async ({ request }) => {
  const r = await request.put('/usta/profil/narxlar', { data: {}, maxRedirects: 0 });
  expect([302, 419]).toContain(r.status());
});
