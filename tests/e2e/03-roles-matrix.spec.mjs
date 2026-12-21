import { test, expect } from '@playwright/test';
import { state } from './helpers.mjs';
// rol -> { url: kutilgan status }. 302 = kirishga yo'naltirish (mehmon) yoki dashboard.
const M = {
  buyer: { '/admin/moliya': 403, '/usta/moliya': 403, '/olchovchi': 403, '/usta/sorovlar': 403 },
  seller: { '/admin/moliya': 403, '/usta/moliya': 200, '/usta/hisobotlar/eksport.csv': 200, '/olchovchi': 403 },
  measurer: { '/admin/moliya': 403, '/usta/moliya': 403, '/olchovchi': 200 },
  moderator: { '/admin/moliya': 200, '/admin/nizolar': 200, '/usta/moliya': 403, '/olchovchi': 403 },
  admin: { '/admin/moliya': 200, '/admin/qaytarishlar': 200, '/usta/moliya': 403 },
};
for (const [role, urls] of Object.entries(M)) for (const [u, code] of Object.entries(urls))
  test(`${role} ${u} -> ${code}`, async ({ browser }) => {
    const c = await browser.newContext({ storageState: state(role) });
    const r = await c.request.get(u, { maxRedirects: 0 }); expect(r.status()).toBe(code); await c.close();
  });
test('mehmon himoyalangan yo‘llarga kira olmaydi', async ({ request }) => {
  for (const u of ['/admin/moliya', '/usta/moliya', '/olchovchi', '/buyurtma/1']) expect([302, 401, 403, 404]).toContain((await request.get(u, { maxRedirects: 0 })).status());
});
