import { test, expect } from '@playwright/test';
import { state, acceptConsent } from './helpers.mjs';
test.use({ storageState: state('buyer') });
test('bo‘sh so‘rov formasi yuborilmaydi', async ({ page }) => {
  await page.goto('/sorov/yangi', { waitUntil: 'domcontentloaded' }); await page.waitForTimeout(1500); await acceptConsent(page);
  await page.getByRole('button', { name: /So‘rovni yuborish/ }).click(); await page.waitForTimeout(1500);
  expect(page.url()).toContain('/sorov/yangi');
});
test('XSS satri bajarilmaydi (QA_ prefiks)', async ({ page }) => {
  let fired = 0; page.on('dialog', async (d) => { fired++; await d.dismiss(); });
  await page.goto('/sorov/yangi', { waitUntil: 'domcontentloaded' }); await page.waitForTimeout(1500); await acceptConsent(page);
  const t = page.locator('input:not([type=file])');
  await t.nth(0).fill('QA_<img src=x onerror=alert(1)>'); await page.locator('select').nth(1).selectOption({ index: 1 });
  await t.nth(1).fill('3'); await t.nth(2).fill('2');
  await page.getByRole('button', { name: /So‘rovni yuborish/ }).click(); await page.waitForTimeout(4000);
  expect(fired).toBe(0); expect(await page.locator('img[src=x]').count()).toBe(0);
});
