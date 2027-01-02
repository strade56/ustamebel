# E2E (Playwright)

Faqat **lokal/test muhit** uchun: `SMS_DRIVER=log` (OTP `storage/logs/laravel.log` dan o‘qiladi), `payments.sandbox=true`.
Productionga qarshi yuritmang. Test ma'lumotlari `QA_` prefiksi bilan.

```
php artisan migrate:fresh --seed     # toza seed (ixtiyoriy)
npx playwright install chromium firefox webkit
npx playwright test -c tests/e2e                       # 3 brauzer
npx playwright test -c tests/e2e --project=chromium    # tezkor
```
Sozlamalar: `QA_BASE_URL` (standart http://localhost:8000), `QA_LOG` (laravel.log yo‘li).
Sessiyalar `tests/e2e/.auth/*.json` (gitignore, commit qilinmaydi). SMS limiti (IP 20/soat) tufayli sessiya qayta ishlatiladi.

## QA 2026-12-23 qo‘shimchalari (11–14)
Faqat o‘qish/rad etish tekshiruvlari — ma’lumot o‘zgartirmaydi, qayta-qayta yuritish xavfsiz:
- `11-discovery` — `/sitemap.xml`, `/robots.txt`.
- `12-role-writes` — begona rol bilan yozuv yo‘llari 403 (ruxsatli rol bilan yuborilmaydi).
- `13-admin-finance-consistency` — 4 davr: jami = manbalar yig‘indisi, escrow guruhlari = balans, XLSX nomida davr.
- `14-file-access` — buyurtma fayli va smeta PDF ruxsatlari.

## Pul oqimlari (15)
`15-money-flows` — oddiy savdo, narx taklifi (rad → qabul), nizo «release»: usta balansi, komissiya va escrow o‘zgarishi tiyingacha tekshiriladi.
**Ma’lumot yaratadi**: har yurgizishda yangi xaridor va 3 ta `QA_E2E_` buyurtma. Faqat Chromium, taxminan 10 daqiqa.
Boshqa joyda bir vaqtda to‘lov bo‘lmasin: farqlar umumiy hisoblardan o‘qiladi.
```
npx playwright test -c tests/e2e --project=chromium 15-money
```

## Kelishuvlar (16)
`16-agreements` — kelishib bekor qilish (rad → rozi), kafolat murojaati (javob → yopish, moderatorga), rekvizit tasdig‘i va pul yechish. Qadamlar 15 bilan umumiy: `flows.mjs`.
**Ma’lumot yaratadi**: 2 ta `QA_E2E_` buyurtma, usta balansini yechadi. Faqat Chromium; 15 bilan ketma-ket (bir vaqtda emas).
```
npx playwright test -c tests/e2e --project=chromium 16-agreements
```
