import { readFileSync, existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
export const ROLES = {
  buyer: '998934562108', seller: '998901234567', measurer: '998935550011',
  moderator: '998901112233', admin: '998901112200',
};
export const state = (role) => fileURLToPath(new URL(`./.auth/${role}.json`, import.meta.url));
const LOG = process.env.QA_LOG ?? fileURLToPath(new URL('../../storage/logs/laravel.log', import.meta.url));
// SMS_DRIVER=log: OTP laravel.log'dan o'qiladi (faqat lokal/test muhit!)
export function lastOtp(phone) {
  const t = existsSync(LOG) ? readFileSync(LOG, 'utf8') : '';
  const m = [...t.matchAll(new RegExp(`\\[SMS\\] ${phone}: .*?(\\d{6})`, 'g'))];
  return m.length ? m[m.length - 1][1] : null;
}
export const attachConsole = (page) => {
  const errs = [];
  page.on('pageerror', (e) => errs.push(String(e)));
  page.on('console', (m) => m.type() === 'error' && !/fonts\.g|favicon/.test(m.text()) && errs.push(m.text()));
  return errs;
};
export async function acceptConsent(page) {
  const d = page.locator('dialog[open]');
  if (await d.count()) { await d.getByRole('button', { name: 'Roziman' }).click(); await page.waitForTimeout(2500); }
}
