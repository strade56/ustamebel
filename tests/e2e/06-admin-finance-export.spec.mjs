import { test, expect } from '@playwright/test';
import { state } from './helpers.mjs';
test('admin moliya eksporti XLSX qaytaradi', async ({ browser }) => {
  const c = await browser.newContext({ storageState: state('admin') });
  const r = await c.request.get('/admin/moliya/eksport.xlsx');
  expect(r.status()).toBe(200); expect(r.headers()['content-type']).toMatch(/spreadsheet|octet/);
  const b = await r.body(); expect(b.subarray(0, 2).toString()).toBe('PK'); await c.close();
});
test('admin moliya sahifasi bosqichlar jadvalini ko‘rsatadi', async ({ browser }) => {
  const c = await browser.newContext({ storageState: state('admin') }); const p = await c.newPage();
  await p.goto('/admin/moliya', { waitUntil: 'domcontentloaded' }); await p.waitForTimeout(2500);
  await expect(p.locator('main')).toContainText(/Komissiya/); await c.close();
});
