// Pul oqimlari to‘liq UI orqali: oddiy savdo, narx taklifi, nizo (release). Har yurgizish 3 ta QA_ buyurtma qoldiradi (faqat test bazasi).
import { test, expect } from '@playwright/test';
import { login, state } from './helpers.mjs';

test.skip(({ browserName }) => browserName !== 'chromium', 'ma’lumot yaratadi, xaridorda kunlik so‘rov limiti bor: bitta brauzer yetadi');
test.describe.configure({ timeout: 600_000 });

const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
const png = (name) => ({ name, mimeType: 'image/png', buffer: PNG });
const pdf = { name: 'akt.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF') };
const props = (html) => JSON.parse(html.match(/<script[^>]*data-page="app"[^>]*>([\s\S]*?)<\/script>/)[1]).props;

// Kunlik so‘rov limitiga urilmaslik uchun har yurgizishda yangi xaridor
let P, buyerState;
test.beforeAll(async ({ browser }) => {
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
  P = { buyer: await (await browser.newContext({ storageState: buyerState, viewport: { width: 1366, height: 1500 } })).newPage() };
  P.buyer.setDefaultTimeout(30_000);
  for (const r of ['seller', 'measurer', 'moderator', 'admin']) {
    P[r] = await (await browser.newContext({ storageState: state(r), viewport: { width: 1366, height: 1500 } })).newPage();
    P[r].setDefaultTimeout(30_000);
  }
});
test.afterEach(async () => { for (const p of Object.values(P)) await p.context().close(); });

const go = async (p, u) => { await p.goto(u, { waitUntil: 'domcontentloaded' }); await p.locator('main').filter({ visible: true }).first().waitFor(); await p.waitForTimeout(400); };
const vis = (p, name) => p.getByRole('button', { name }).filter({ visible: true }).first();
// Tugmani bosadi, `yes` bo‘lsa oynani tasdiqlaydi, yozuv so‘rovi javobini va undan keyingi sahifani kutadi
async function act(p, btn, yes = false) {
  const w = p.waitForResponse((r) => ['POST', 'PUT', 'DELETE'].includes(r.request().method()) && !/_inertia/.test(r.url()));
  w.catch(() => {});
  await btn.click();
  let ask = null;
  if (yes) { const d = p.locator('dialog[open]'); ask = await d.innerText(); await d.getByRole('button').last().click(); }
  expect((await w).status()).toBeLessThan(400);
  await p.waitForTimeout(2500);
  return ask;
}
const money = async () => {
  const s = props(await (await P.seller.request.get('/usta/moliya')).text());
  const m = props(await (await P.admin.request.get('/admin/moliya?davr=year')).text());
  return { balance: s.balance, commission: m.revenue.commission, escrow: m.escrow.balance };
};
const diff = (a, b) => ({ balance: b.balance - a.balance, commission: b.commission - a.commission, escrow: b.escrow - a.escrow });

async function order(tag, price) {
  const b = P.buyer, s = P.seller;
  await go(b, '/sorov/yangi');
  const t = b.locator('main input:not([type=file])');
  await t.nth(0).fill(`QA_${tag} Chilonzor 9-kvartal`);
  await b.locator('select').nth(1).selectOption({ label: 'Chilonzor' });
  await act(b, vis(b, /So‘rovni yuborish/));
  await b.waitForURL(/takliflar/);
  const req = b.url().match(/sorov\/(\d+)/)[1];
  await go(s, `/usta/sorovlar/${req}/taklif`);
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
async function pay(id, stage) {
  const b = P.buyer;
  await go(b, `/buyurtma/${id}/tolov/${stage}`);
  await vis(b, /so‘m to‘lash$/).click(); await b.waitForURL(/sinov/);
  await act(b, vis(b, /Muvaffaqiyatli/));
}
async function measure(id) {
  const p = P.measurer;
  await go(p, `/olchovchi/buyurtma/${id}/dalolatnoma`);
  for (const [l, v] of Object.entries({ Kenglik: '2400', Balandlik: '2600', 'Chuqurlik (maks.)': '600', 'Devor egriligi': '5', 'Rozetka balandligi': '300', Plintus: '80' })) await p.getByLabel(l).first().fill(v);
  for (const l of ['Umumiy', 'Burchak', 'Rozetka', 'Shift']) await p.getByLabel(l, { exact: true }).setInputFiles(png(`${l}.png`));
  const cv = p.locator('canvas'); await cv.scrollIntoViewIfNeeded(); const x = await cv.boundingBox();
  await p.mouse.move(x.x + 20, x.y + 20); await p.mouse.down(); await p.mouse.move(x.x + 100, x.y + 60, { steps: 6 }); await p.mouse.move(x.x + 160, x.y + 30, { steps: 6 }); await p.mouse.up();
  await p.getByLabel('Imzo qo‘ygan shaxs').fill('QA_Imzo'); await p.getByRole('checkbox').check();
  await act(p, vis(p, 'Dalolatnomani yuborish'));
}
async function panel(num) {
  const p = P.seller; await go(p, '/usta/buyurtmalar');
  await p.getByText('#' + num).first().click(); await p.locator('aside').getByText('#' + num).waitFor(); await p.waitForTimeout(500);
  return p;
}
// O‘lchovdan keyin usta smetani yuboradi (kelishilgan narxda yoki yangi narx bilan)
async function estimate(o, price) {
  const p = await panel(o.number);
  if (price) await p.getByLabel(/Jami narx/).fill(String(price));
  await act(p, vis(p, 'Smetani yuborish'), true);
}
async function revise(o, price) {
  const p = await panel(o.number);
  await p.getByLabel(/Yangi jami narx/).fill(String(price)); await act(p, vis(p, 'Narxni yuborish'), true);
}
// Usta ishni topshiradi, xaridor tasdiqlaydi — bosqich puli chiqadi
async function deliver(o) {
  const p = await panel(o.number), f = p.locator('aside input[type=file]');
  await f.nth(0).setInputFiles([png('a.png'), png('b.png'), png('c.png')]); await f.nth(1).setInputFiles(pdf);
  await act(p, p.locator('aside form').last().locator('button[type=submit]'));
  return onOrder(o.id, /tasdiqla|qabul/i);
}
async function onOrder(id, name) { await go(P.buyer, `/buyurtma/${id}`); return act(P.buyer, vis(P.buyer, name), true); }

const pro = (tiyin) => Math.floor((tiyin * 500 + 5000) / 10000); // seed ustasi Pro: 5 %, yarimdan yuqoriga

test('oddiy savdo 7 777 777 so‘m: usta sofi va komissiya tiyingacha, escrow 0 ga qaytadi', async () => {
  const m0 = await money(), o = await order('E2E_A', 7_777_777);
  await pay(o.id, 'advance');
  expect(diff(m0, await money()).escrow).toBe(233_333_310);
  await measure(o.id); await estimate(o); await onOrder(o.id, 'Smetani tasdiqlash');
  await pay(o.id, 'production'); await deliver(o);
  await pay(o.id, 'installation'); await deliver(o);
  const fee = [233_333_310, 388_888_850, 155_555_540].map(pro).reduce((a, b) => a + b);
  expect(fee).toBe(38_888_886);
  expect(diff(m0, await money())).toEqual({ balance: 738_888_814, commission: fee, escrow: 0 });
});

test('narx taklifi: 10 mln rad, 9 mln qabul — yakuniy hisob 9 mln bo‘yicha', async () => {
  const m0 = await money(), o = await order('E2E_B', 8_000_000);
  await pay(o.id, 'advance'); await measure(o.id);
  await estimate(o, 10_000_000); await onOrder(o.id, 'Rad etish');
  await revise(o, 9_000_000); await onOrder(o.id, 'Yangi narxni qabul qilish');
  await onOrder(o.id, 'Smetani tasdiqlash');
  await pay(o.id, 'production'); await deliver(o);
  await pay(o.id, 'installation'); await deliver(o);
  expect(diff(m0, await money())).toEqual({ balance: 855_000_000, commission: 45_000_000, escrow: 0 });
});

test('nizo «release», shikoyat va yakuniy qaror: bosqich puli bir marta chiqadi, buyurtma oxirigacha boradi', async () => {
  const m0 = await money(), o = await order('E2E_C', 6_000_000), b = P.buyer, m = P.moderator;
  await pay(o.id, 'advance'); await measure(o.id); await estimate(o); await onOrder(o.id, 'Smetani tasdiqlash'); await pay(o.id, 'production');
  await go(b, `/buyurtma/${o.id}/nizo`);
  await b.getByText('Sifat nuqsoni', { exact: true }).click(); await b.locator('textarea').fill('QA_Nizo: sinov, sifat nuqsoni bor');
  await act(b, b.getByRole('button', { name: /Nizo ochish/ }).last());
  // Qaror boshqa nizoga tushmasligi uchun aniq id bilan ochamiz va buyurtma raqamini tekshiramiz
  const row = props(await (await m.request.get('/admin/nizolar')).text()).rows.find((r) => r.order.includes(o.number));
  await go(m, `/admin/nizolar?nizo=${row.id}`);
  expect(props(await (await m.request.get(`/admin/nizolar?nizo=${row.id}`)).text()).selected.order.number).toContain(o.number);
  await m.locator('input[name=decision]').nth(2).check({ force: true }); await m.locator('#just').fill('QA_Asos: dalillar ko‘rib chiqildi');
  expect(await act(m, vis(m, 'Qarorni chiqarish'), true)).toContain('48 soatdan keyin');
  expect(diff(m0, await money()).escrow).toBe(300_000_000); // shikoyat muddati: pul hali joyida
  await go(b, `/buyurtma/${o.id}`);
  await vis(b, 'Qarordan shikoyat qilish').click(); await b.locator('#ev-body').filter({ visible: true }).fill('QA_Shikoyat: qarorga rozi emasman');
  await act(b, vis(b, 'Yuborish'));
  await go(m, `/admin/nizolar?nizo=${row.id}`);
  await expect(vis(m, 'Qarorni chiqarish')).toHaveCount(0); // birinchi qarorni chiqargan xodim qayta ko‘rmaydi
  const a = P.admin;
  await go(a, `/admin/nizolar?nizo=${row.id}`);
  await a.locator('input[name=decision]').nth(2).check({ force: true }); await a.locator('#just').fill('QA_Asos: qayta ko‘rildi, usta haq');
  expect(await act(a, vis(a, 'Qarorni chiqarish'), true)).toContain('yakuniy qaror');
  expect(diff(m0, await money()).escrow).toBe(0);
  expect(await deliver(o)).toContain('yangi o‘tkazma bo‘lmaydi'); // puli nizo qarori bilan taqsimlangan
  await pay(o.id, 'installation'); expect(await deliver(o)).toContain('ustaga o‘tadi');
  expect(diff(m0, await money())).toEqual({ balance: 570_000_000, commission: 30_000_000, escrow: 0 });
});
