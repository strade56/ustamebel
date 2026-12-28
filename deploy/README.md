# Produksiyaga chiqarish (Docker)

Fayllar: `Dockerfile` (app/worker/scheduler uchun bitta tasvir), `nginx.conf`, `docker-compose.prod.yml`.

1. `APP_KEY` yarating: `echo "base64:$(openssl rand -base64 32)"` va natijani `.env` ga yozing (konteynerda `.env` fayli yo‘q, `key:generate` ishlamaydi). `.env` ni `.env.example` dagi PRODUKSIYA blokiga ko‘ra to‘ldiring (`APP_ENV=production`, `APP_DEBUG=false`, `DB_HOST=pgsql`, `SMS_DRIVER=eskiz`, `PAYMENTS_SANDBOX=false`, `APP_URL` — haqiqiy domen (boshqa domen yoki IP bilan kelgan so‘rov 400 oladi), `PAYME_ALLOWED_IPS` / `CLICK_ALLOWED_IPS` — provayder hujjatidagi IP lar).
2. `.env.db` ga `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD` yozing (`.env` dagi `DB_*` bilan bir xil).
3. `docker compose -f deploy/docker-compose.prod.yml --env-file .env up -d --build`
4. Birinchi marta (`docker compose -f deploy/docker-compose.prod.yml exec app ...`):
   - `php artisan migrate --force`
   - `php artisan db:seed --force` — faqat rollar, katalog va sozlamalar (prodda demo ma’lumot qo‘shilmaydi). Keyin qayta yurgizmang: admin o‘zgartirgan sozlama va tariflar boshlang‘ich qiymatga qaytadi.
   - `php artisan user:grant-role 998XXXXXXXXX admin` — birinchi admin; moderator va o‘lchovchi (`measurer`) ham shunday. Admin va moderator uchun buyruq 8 xonali 2FA ulash kodini chiqaradi (3 kun, bir martalik): uni xodimga shaxsan bering. Muddati o‘tsa — `php artisan user:reset-2fa 998XXXXXXXXX`.
5. Har yangilanishda: tasvirni qayta quring, `migrate --force`, keyin `exec worker php artisan queue:restart`.

CSP sarlavhasi faqat o‘z domenimizdan skript, rasm va so‘rovlarga ruxsat beradi. Tashqi xizmat (xarita, analitika, CAPTCHA, CDN) qo‘shilsa, manzilini `app/Http/Middleware/SecurityHeaders.php` ga yozing.

`worker` bo‘lmasa bildirishnomalar yuborilmaydi, `scheduler` bo‘lmasa taymerlar va eslatmalar ishlamaydi.

Ogohlantirish: botni xodimlar guruhiga qo‘shing va guruh ID sini `STAFF_ALERT_CHAT_ID` ga yozing — pul nomuvofiqligi, to‘xtagan navbat, 24 soatdan beri kutayotgan qaytarish va noto‘g‘ri Payme kaliti haqida xabar keladi. Baza yoki `scheduler` to‘xtaganini esa faqat `https://<domen>/up` ni kuzatadigan tashqi xizmat biladi (500 qaytadi).

Birinchi migratsiyagacha `worker` va logda `relation "cache" does not exist` xatosi chiqadi, bu normal: migratsiyadan keyin o‘zi ishlab ketadi.

HOLAT: 2026-12-25 da Docker 29 da qurilib, shu tartib bo‘yicha toza bazada sinalgan (sahifalar, seed, birinchi admin, yuklash chegaralari, yopiq `storage`). Sinalmagan: haqiqiy SMS bilan kirish, to‘lov, HTTPS. HTTPS/TLS terminatori alohida.
