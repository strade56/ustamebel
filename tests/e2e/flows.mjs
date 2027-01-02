// Pul oqimlari uchun umumiy qadamlar (15, 16): hammasi UI orqali, har yurgizishda yangi xaridor.
import { test, expect } from '@playwright/test';
import { login, state } from './helpers.mjs';

const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
export const png = (name) => ({ name, mimeType: 'image/png', buffer: PNG });
const pdf = { name: 'akt.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF') };
export const props = (html) => JSON.parse(html.match(/<script[^>]*data-page="app"[^>]*>([\s\S]*?)<\/script>/)[1]).props;

// Kunlik so‘rov limitiga urilmaslik uchun har yurgizishda yangi xaridor
export const P = {};
let buyerState;
export function usePeople() {
  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000); // kirish va rozilik oynalari: sekin kompyuterda 90 soniyaga sig‘maydi
    const c = await browser.newContext(), p = await c.newPage();
    await login(p, `998900${String(Date.now()).slice(-6)}`);
    await p.locator('dialog[open]').getByRole('button', { name: 'Roziman' }).click(); await p.locator('dialog[open]').waitFor({ state: 'hidden' });
    buyerState = await c.storageState(); await c.close();
    // toza seed bazasida xodim/usta hali rozilik bermagan: oyna tugmalarni to‘sadi
    for (const r of ['seller', 'measurer', 'moderator', 'admin']) {
      const x = await browser.newContext({ storageState: state(r) }), q = await x.newPage(); await q.goto('/hisob'); await q.waitForTimeout(1000);
      const d = q.locator('dialog[open]'); if (await d.count()) { await d.getByRole('button', { name: 'Roziman' }).click(); await d.waitFor({ state: 'hidden' }); }
      await x.close();
    }
  });
  test.beforeEach(async ({ browser }) => {
    P.buyer = await (await browser.newContext({ storageState: buyerState, viewport: { width: 1366, height: 1500 } })).newPage();
    P.buyer.setDefaultTimeout(30_000);
    for (const r of ['seller', 'measurer', 'moderator', 'admin']) {
      P[r] = await (await browser.newContext({ storageState: state(r), viewport: { width: 1366, height: 1500 } })).newPage();
      P[r].setDefaultTimeout(30_000);
    }
  });
  test.afterEach(async () => { for (const p of Object.values(P)) await p.context().close(); });
}

export const go = async (p, u) => { await p.goto(u, { waitUntil: 'domcontentloaded' }); await p.locator('main').filter({ visible: true }).first().waitFor(); await p.waitForTimeout(400); };
export const vis = (p, name) => p.getByRole('button', { name }).filter({ visible: true }).first();
// Tugmani bosadi, `yes` bo‘lsa oynani tasdiqlaydi (matn bo‘lsa, avval izohga yozadi), yozuv so‘rovi javobini va undan keyingi sahifani kutadi
export async function act(p, btn, yes = false) {
  const w = p.waitForResponse((r) => ['POST', 'PUT', 'DELETE'].includes(r.request().method()) && !/_inertia/.test(r.url()), { timeout: 90_000 });
  w.catch(() => {});
  await btn.click();
  let ask = null;
  if (yes) { const d = p.locator('dialog[open]'); ask = (await d.innerText()).replaceAll('\u00a0', ' '); if (typeof yes === 'string') await d.locator('input').fill(yes); await d.getByRole('button').last().click(); }
  expect((await w).status()).toBeLessThan(400);
  await p.waitForTimeout(2500);
  return ask;
}
export const money = async () => {
  const s = props(await (await P.seller.request.get('/usta/moliya')).text());
  const m = props(await (await P.admin.request.get('/admin/moliya?davr=year')).text());
  return { balance: s.balance, commission: m.revenue.commission, escrow: m.escrow.balance };
};
export const diff = (a, b) => ({ balance: b.balance - a.balance, commission: b.commission - a.commission, escrow: b.escrow - a.escrow });

export async function order(tag, price) {
  const b = P.buyer, s = P.seller;
  await go(b, '/sorov/yangi');
  const t = b.locator('main input:not([type=file])');
  await t.nth(0).fill(`QA_${tag} Chilonzor 9-kvartal`);
  await b.locator('select').nth(1).selectOption({ label: 'Chilonzor' });
  await act(b, vis(b, /So‘rovni yuborish/));
  await b.waitForURL(/takliflar/);
  const req = b.url().match(/sorov\/(\d+)/)[1];
  await go(s, `/usta/sorovlar/${req}/taklif`);
  if (await vis(s, /Taklifni yuborish/).isDisabled()) { // ko‘p yurgizilgan bazada lid hamyoni tugaydi
    await go(s, '/usta/moliya');
    await vis(s, 'Click orqali to‘lash').click(); await s.waitForURL(/sinov/);
    await act(s, vis(s, /Muvaffaqiyatli/));
    await go(s, `/usta/sorovlar/${req}/taklif`);
  }
  const i = s.locator('main input:not([type=file]):not([type=checkbox])');
  await i.nth(0).fill(String(price)); await i.nth(1).fill('12');
  await s.locator('main textarea').first().fill(`QA_${tag} taklif`);
  await act(s, vis(s, /Taklifni yuborish/));
  await go(b, `/sorov/${req}/takliflar`);
  await act(b, vis(b, /tanlash/i), true);
  await b.waitForURL(/buyurtma\/\d+/);
  const id = b.url().match(/buyurtma\/(\d+)/)[1];
  await go(b, `/buyurtma/${id}`);
  return { id, number: (await b.locator('main').filter({ visible: true }).first().innerText()).match(/UM-\d+/)[0] };
}
export async function pay(id, stage) {
  const b = P.buyer;
  await go(b, `/buyurtma/${id}/tolov/${stage}`);
  await vis(b, /so‘m to‘lash$/).click(); await b.waitForURL(/sinov/);
  await act(b, vis(b, /Muvaffaqiyatli/));
}
export async function measure(id) {
  const p = P.measurer;
  await go(p, `/olchovchi/buyurtma/${id}/dalolatnoma`);
  for (const [l, v] of Object.entries({ Kenglik: '2400', Balandlik: '2600', 'Chuqurlik (maks.)': '600', 'Devor egriligi': '5', 'Rozetka balandligi': '300', Plintus: '80' })) await p.getByLabel(l).first().fill(v);
  for (const l of ['Umumiy', 'Burchak', 'Rozetka', 'Shift']) await p.getByLabel(l, { exact: true }).setInputFiles(png(`${l}.png`));
  const cv = p.locator('canvas'); await cv.scrollIntoViewIfNeeded(); const x = await cv.boundingBox();
  await p.mouse.move(x.x + 20, x.y + 20); await p.mouse.down(); await p.mouse.move(x.x + 100, x.y + 60, { steps: 6 }); await p.mouse.move(x.x + 160, x.y + 30, { steps: 6 }); await p.mouse.up();
  await p.getByLabel('Imzo qo‘ygan shaxs').fill('QA_Imzo'); await p.getByRole('checkbox').check();
  await act(p, vis(p, 'Dalolatnomani yuborish'));
}
export async function panel(num) {
  const p = P.seller; await go(p, '/usta/buyurtmalar');
  await p.getByText('#' + num).first().click(); await p.locator('aside').getByText('#' + num).waitFor(); await p.waitForTimeout(500);
  return p;
}
// O‘lchovdan keyin usta smetani yuboradi (kelishilgan narxda yoki yangi narx bilan)
export async function estimate(o, price) {
  const p = await panel(o.number);
  if (price) await p.getByLabel(/Jami narx/).fill(String(price));
  await act(p, vis(p, 'Smetani yuborish'), true);
}
export async function revise(o, price) {
  const p = await panel(o.number);
  await p.getByLabel(/Yangi jami narx/).fill(String(price)); await act(p, vis(p, 'Narxni yuborish'), true);
}
// Usta ishni topshiradi, xaridor tasdiqlaydi — bosqich puli chiqadi
export async function deliver(o) {
  const p = await panel(o.number), f = p.locator('aside input[type=file]');
  await f.nth(0).setInputFiles([png('a.png'), png('b.png'), png('c.png')]); await f.nth(1).setInputFiles(pdf);
  await act(p, p.locator('aside form').last().locator('button[type=submit]'));
  return onOrder(o.id, /tasdiqla|qabul/i);
}
export async function onOrder(id, name) { await go(P.buyer, `/buyurtma/${id}`); return act(P.buyer, vis(P.buyer, name), true); }
