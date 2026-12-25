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
// OTP bilan kirish; yangi raqam bo‘lsa xaridor akkaunti ochiladi
export async function login(p, phone, base = '') {
  await p.goto(base + '/kirish', { waitUntil: 'domcontentloaded' });
  await p.locator('input[type=tel], input[name=phone], input[inputmode=tel]').first().fill(phone.replace(/^998/, ''));
  const before = lastOtp(phone);
  await p.getByRole('button').filter({ hasText: /kod olish/i }).first().click();
  let code = null; for (let i = 0; i < 40 && (!code || code === before); i++) { await p.waitForTimeout(500); code = lastOtp(phone); }
  await p.locator('input[autocomplete=one-time-code], input[name=code], input[inputmode=numeric]').first().fill(code);
  await p.getByRole('button', { name: /^tasdiqlash/i }).first().click({ timeout: 5000 }).catch(() => {}); // 6-raqamda forma o‘zi yuborilishi mumkin
  await p.waitForURL((u) => !u.pathname.startsWith('/kirish'), { timeout: 30_000 }); await p.waitForTimeout(500); // kirish tugamasa sessiya saqlanmaydi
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
