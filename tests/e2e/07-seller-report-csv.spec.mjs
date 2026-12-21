import { test, expect } from '@playwright/test';
import { state } from './helpers.mjs';
test('usta hisoboti CSV: sarlavha va 6 oy', async ({ browser }) => {
  const c = await browser.newContext({ storageState: state('seller') });
  const r = await c.request.get('/usta/hisobotlar/eksport.csv'); expect(r.status()).toBe(200);
  const lines = (await r.text()).replace(/^\uFEFF/, '').trim().split(/\r?\n/);
  expect(lines[0]).toBe('month,offers,won,conversion_pct,closed_orders,turnover_tiyin,avg_rating,reviews');
  expect(lines.length).toBe(7); await c.close();
});
