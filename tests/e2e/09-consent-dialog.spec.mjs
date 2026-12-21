import { test, expect } from '@playwright/test';
import { state } from './helpers.mjs';
test('kirgan foydalanuvchida rozilik oynasi bloklamaydi yoki "Roziman" bilan yopiladi', async ({ browser }) => {
  const c = await browser.newContext({ storageState: state('buyer') }); const p = await c.newPage();
  await p.goto('/hisob', { waitUntil: 'domcontentloaded' }); await p.waitForTimeout(2000);
  const d = p.locator('dialog[open]');
  if (await d.count()) { await d.getByRole('button', { name: 'Roziman' }).click(); await p.waitForTimeout(2500); }
  expect(await p.locator('dialog[open]').count()).toBe(0); await c.close();
});
