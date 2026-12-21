import { test, expect } from '@playwright/test';
import { attachConsole } from './helpers.mjs';
const PAGES = ['/', '/kalkulyator', '/ustalar', '/usta-bolish', '/kirish', '/sorov/yangi'];
for (const u of PAGES) test(`ochiq sahifa ${u}: 200, console xatosiz`, async ({ page }) => {
  const errs = attachConsole(page);
  const r = await page.goto(u, { waitUntil: 'domcontentloaded' });
  expect(r.status()).toBe(200); await page.waitForTimeout(800);
  expect(errs).toEqual([]);
});
test('404 sahifasi', async ({ page }) => { expect((await page.goto('/yoq-sahifa-qa', { waitUntil: 'domcontentloaded' })).status()).toBe(404); });
