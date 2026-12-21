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
