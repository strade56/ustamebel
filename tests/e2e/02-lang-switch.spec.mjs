import { test, expect } from '@playwright/test';
for (const l of ['uz-Cyrl', 'ru', 'uz']) test(`til almashtirish ${l}`, async ({ page }) => {
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.locator(`button[lang=${l}]`).first().click(); await page.waitForTimeout(3000);
  await expect(page.locator('html')).toHaveAttribute('lang', new RegExp(l.split('-')[0]));
  const t = await page.evaluate(() => document.body.innerText);
  expect(t).not.toMatch(/\b(nav|home|common|order|offer)\.[a-z_]+\b/);
});
