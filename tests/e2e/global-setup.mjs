// Har rol uchun bir marta kirib, storageState saqlaydi (OTP limitini tejash uchun mavjud sessiya qayta ishlatiladi).
import { chromium } from '@playwright/test';
import { existsSync } from 'node:fs';
import { ROLES, state, login } from './helpers.mjs';
export default async function globalSetup(config) {
  const base = config.projects[0].use.baseURL ?? process.env.QA_BASE_URL ?? 'http://localhost:8000';
  const b = await chromium.launch();
  for (const [role, phone] of Object.entries(ROLES)) {
    if (existsSync(state(role))) {
      const c = await b.newContext({ storageState: state(role) });
      const r = await c.request.get(base + '/hisob', { maxRedirects: 0 }); const loc = r.headers().location ?? '';
      const alive = !(r.status() === 302 && /kirish/.test(loc));
      if (alive) await c.storageState({ path: state(role) }); // “eslab qolish” sessiyani yangilagan bo‘lishi mumkin: CSRF tokeni ham yangi
      await c.close(); if (alive) continue;
    }
    const c = await b.newContext(); await login(await c.newPage(), phone, base);
    await c.storageState({ path: state(role) }); await c.close();
  }
  await b.close();
}
