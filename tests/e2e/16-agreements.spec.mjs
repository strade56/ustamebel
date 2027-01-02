// Kelishib bekor qilish, kafolat va pul yechishni tasdiqlash — to‘liq UI orqali. Har yurgizish 2 ta QA_ buyurtma qoldiradi (faqat test bazasi).
import { test, expect } from '@playwright/test';
import { P, act, deliver, diff, estimate, go, measure, money, onOrder, order, panel, pay, props, usePeople, vis } from './flows.mjs';

test.skip(({ browserName }) => browserName !== 'chromium', 'ma’lumot yaratadi: bitta brauzer yetadi');
test.describe.configure({ timeout: 600_000 });
usePeople();

const toProduction = async (tag, price) => {
  const o = await order(tag, price);
  await pay(o.id, 'advance'); await measure(o.id); await estimate(o); await onOrder(o.id, 'Smetani tasdiqlash'); await pay(o.id, 'production');
  return o;
};

test('kelishib bekor qilish: rad etilsa hech narsa o‘zgarmaydi, rozi bo‘linsa faqat escrow qaytadi', async () => {
  const m0 = await money(), o = await toProduction('E2E_D', 4_000_000), b = P.buyer, aside = P.seller.locator('aside');
  await panel(o.number);
  await act(P.seller, aside.getByRole('button', { name: 'Bekor qilishni taklif qilish' }), 'QA_sabab: material yo‘q');
  await go(b, `/buyurtma/${o.id}`);
  await act(b, vis(b, 'Rad etish'));
  expect(diff(m0, await money()).escrow).toBe(200_000_000); // rad: pul joyida
  await act(b, vis(b, 'Bekor qilishni taklif qilish'), 'QA_sabab: fikrim o‘zgardi');
  await panel(o.number);
  expect(await act(P.seller, aside.getByRole('button', { name: 'Roziman, bekor qilish' }), true)).toContain('2 000 000 so‘m xaridorga qaytadi');
  // avans (30 %) ustada, undan 5 % komissiya; ishlab chiqarish puli xaridorga
  expect(diff(m0, await money())).toEqual({ balance: 114_000_000, commission: 6_000_000, escrow: 0 });
});

test('kafolat: usta javobi, xaridor yopadi; ikkinchi murojaat moderatorga o‘tadi', async () => {
  const o = await toProduction('E2E_W', 1_000_000), b = P.buyer, s = P.seller;
  await deliver(o); await pay(o.id, 'installation'); await deliver(o);
  const claim = async (text) => {
    await go(b, `/buyurtma/${o.id}`);
    await vis(b, 'Kafolat bo‘yicha murojaat').click();
    await b.getByLabel('Nima buzildi yoki ishlamayapti?').filter({ visible: true }).fill(text);
    await act(b, vis(b, 'Yuborish'));
    await expect(vis(b, 'Kafolat bo‘yicha murojaat')).toHaveCount(0); // ochiq murojaat bor: ikkinchisi yozilmaydi
  };
  const reply = async (text) => {
    await go(s, `/buyurtma/${o.id}`); // yopilgan buyurtma usta panelida emas, o‘z sahifasida ochiladi
    const form = s.locator('form').filter({ has: s.getByLabel(/^Xaridorga javob/) }).filter({ visible: true }).first();
    await form.getByLabel(/^Xaridorga javob/).fill(text); await act(s, form.locator('button[type=submit]'));
  };
  await claim('QA_Kafolat: eshik g‘ijirlayapti'); await reply('QA_Javob: ertaga kelaman');
  await onOrder(o.id, 'Muammo hal bo‘ldi');
  await claim('QA_Kafolat 2: yana buzildi'); await reply('QA_Javob 2: bu holat qoplanmaydi');
  await onOrder(o.id, 'Moderatorga murojaat');
  await expect(b.getByText('Moderator ko‘rib chiqmoqda').filter({ visible: true }).first()).toBeVisible();
  await go(P.moderator, '/admin/murojaatlar');
  await expect(P.moderator.getByText('QA_Kafolat 2: yana buzildi').first()).toBeVisible();
});

test('pul yechish: yangi rekvizit tasdiqlanmaguncha yopiq, keyin butun balans yechiladi', async () => {
  const s = P.seller, a = P.admin, withdraw = () => vis(s, 'Pulni yechish');
  await go(s, '/usta/moliya');
  const edit = s.getByRole('button', { name: 'O‘zgartirish' }).filter({ visible: true });
  if (await edit.count()) await edit.first().click();
  const save = vis(s, 'Tekshiruvga yuborish'), f = s.locator('form').filter({ has: save }).locator('input');
  const account = '20208000' + String(Date.now()).slice(-12);
  await f.nth(0).fill(account); await f.nth(1).fill('00014'); await f.nth(2).fill('QA_Bank'); await act(s, save);
  await go(s, '/usta/moliya');
  await expect(withdraw()).toBeDisabled();
  await go(a, '/admin/yechishlar');
  await act(a, a.locator('article').filter({ hasText: account.slice(-4) }).getByRole('button', { name: 'Tasdiqlash', exact: true }).first(), true);
  await go(s, '/usta/moliya');
  const before = props(await (await s.request.get('/usta/moliya')).text()).balance;
  await act(s, withdraw(), true);
  const after = props(await (await s.request.get('/usta/moliya')).text()).balance;
  expect(before).toBeGreaterThan(5_000_000); expect(after).toBe(before % 100); // faqat butun so‘m yechiladi
});
