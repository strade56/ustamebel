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

Pul harakatini o‘zgartiradigan oqimlar (narx taklifi, nizo, qaytarish tasdig‘i) bu to‘plamga **kiritilmagan**: ular yangi `QA_` buyurtma talab qiladi va bazani o‘zgartiradi. Ular `docs/qa/tools/f2-*.mjs`, `f2b-*.mjs` skriptlarida (git'ga kiritilmagan, faqat lokal) qo‘lda yuritiladi.
