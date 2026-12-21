// Har rol uchun bir marta kirib, storageState saqlaydi (OTP limitini tejash uchun mavjud sessiya qayta ishlatiladi).
import { chromium } from '@playwright/test';
import { existsSync } from 'node:fs';
import { ROLES, state, lastOtp } from './helpers.mjs';
export default async function globalSetup(config) {
  const base = config.projects[0].use.baseURL ?? process.env.QA_BASE_URL ?? 'http://localhost:8000';
  const b = await chromium.launch();
  for (const [role, phone] of Object.entries(ROLES)) {
    if (existsSync(state(role))) {
      const c = await b.newContext({ storageState: state(role) });
      const r = await c.request.get(base + '/hisob', { maxRedirects: 0 }); const loc = r.headers().location ?? '';
      await c.close(); if (!(r.status() === 302 && /kirish/.test(loc))) continue;
    }
    const c = await b.newContext(); const p = await c.newPage();
    await p.goto(base + '/kirish', { waitUntil: 'domcontentloaded' });
    await p.locator('input[type=tel], input[name=phone], input[inputmode=tel]').first().fill(phone.replace(/^998/, ''));
    const before = lastOtp(phone);
    await p.getByRole('button').filter({ hasText: /kod olish/i }).first().click();
    let code = null; for (let i = 0; i < 40 && (!code || code === before); i++) { await p.waitForTimeout(500); code = lastOtp(phone); }
    await p.locator('input[autocomplete=one-time-code], input[name=code], input[inputmode=numeric]').first().fill(code);
    await p.getByRole('button', { name: /^tasdiqlash/i }).first().click().catch(() => {});
    await p.waitForLoadState('domcontentloaded'); await p.waitForTimeout(3000);
    await c.storageState({ path: state(role) }); await c.close();
  }
  await b.close();
}
