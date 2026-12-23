import { test, expect } from '@playwright/test';
import { state } from './helpers.mjs';
const props = (html) => JSON.parse(html.match(/<script[^>]*data-page="app"[^>]*>([\s\S]*?)<\/script>/)[1]).props;
for (const davr of ['week', 'month', 'quarter', 'year']) test(`moliya ${davr}: jami = manbalar yig‘indisi, escrow guruhlari = balans, XLSX 200`, async ({ browser }) => {
  const c = await browser.newContext({ storageState: state('admin') });
  const p = props(await (await c.request.get(`/admin/moliya?davr=${davr}`)).text());
  expect(p.total).toBe(p.revenue.commission + p.revenue.subscriptions + p.revenue.leads);
  const sum = Object.values(p.escrow.buckets).reduce((a, b) => a + b.amount, 0);
  expect(sum).toBe(p.escrow.balance); // balansi >0 bo‘lgan holatlar guruhlarga to‘liq kiradi
  const x = await c.request.get(`/admin/moliya/eksport.xlsx?davr=${davr}`);
  expect(x.status()).toBe(200); expect(x.headers()['content-disposition']).toContain(`_${davr}_`);
  await c.close();
});
