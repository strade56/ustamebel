import { test, expect } from '@playwright/test';
for (const w of [1366, 768]) for (const u of ['/', '/ustalar', '/kalkulyator'])
  test(`gorizontal siljish yo‘q ${u} @${w}`, async ({ page }) => {
    await page.setViewportSize({ width: w, height: 900 });
    await page.goto(u, { waitUntil: 'domcontentloaded' }); await page.waitForTimeout(1200);
    expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);
  });
