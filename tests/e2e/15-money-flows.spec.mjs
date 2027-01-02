// Pul oqimlari to‘liq UI orqali: oddiy savdo, narx taklifi, nizo (release). Har yurgizish 3 ta QA_ buyurtma qoldiradi (faqat test bazasi).
import { test, expect } from '@playwright/test';
import { P, act, deliver, diff, estimate, go, measure, money, onOrder, order, pay, props, revise, usePeople, vis } from './flows.mjs';

test.skip(({ browserName }) => browserName !== 'chromium', 'ma’lumot yaratadi, xaridorda kunlik so‘rov limiti bor: bitta brauzer yetadi');
test.describe.configure({ timeout: 600_000 });

usePeople();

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
