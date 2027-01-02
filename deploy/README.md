# Produksiyaga chiqarish (Docker)

Fayllar: `Dockerfile` (app/worker/scheduler uchun bitta tasvir), `nginx.conf`, `docker-compose.prod.yml`, `backup.sh` va `restore.sh`.

1. `APP_KEY` yarating: `echo "base64:$(openssl rand -base64 32)"` va natijani `.env` ga yozing (konteynerda `.env` fayli yo‘q, `key:generate` ishlamaydi). `.env` ni `.env.example` dagi PRODUKSIYA blokiga ko‘ra to‘ldiring (`APP_ENV=production`, `APP_DEBUG=false`, `DB_HOST=pgsql`, `SMS_DRIVER=eskiz`, `PAYMENTS_SANDBOX=false`, `SESSION_SECURE_COOKIE=true`, `DOMAIN` — TLS sertifikati olinadigan domen (DNS shu serverga qaragan, 80 va 443 portlar ochiq bo‘lsin), `TRUSTED_PROXIES=*`, `APP_URL` — haqiqiy domen (boshqa domen yoki IP bilan kelgan so‘rov 400 oladi), `PAYME_ALLOWED_IPS` / `CLICK_ALLOWED_IPS` — provayder hujjatidagi IP lar, `OPERATOR_*` — ofertada ko‘rinadigan yuridik shaxs rekvizitlari, `TURNSTILE_*` — Cloudflare Turnstile kalitlari (bo‘sh bo‘lsa CAPTCHA o‘chiq)).
2. `.env.db` ga `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD` yozing (`.env` dagi `DB_*` bilan bir xil).
3. `docker compose -f deploy/docker-compose.prod.yml --env-file .env up -d --build`
4. Birinchi marta (`docker compose -f deploy/docker-compose.prod.yml exec app ...`):
   - `php artisan migrate --force`
   - `php artisan db:seed --force` — faqat rollar, katalog va sozlamalar (prodda demo ma’lumot qo‘shilmaydi). Keyin qayta yurgizmang: admin o‘zgartirgan sozlama va tariflar boshlang‘ich qiymatga qaytadi.
   - `php artisan user:grant-role 998XXXXXXXXX admin` — birinchi admin; moderator va o‘lchovchi (`measurer`) ham shunday. Admin va moderator uchun buyruq 8 xonali 2FA ulash kodini chiqaradi (3 kun, bir martalik): uni xodimga shaxsan bering. Muddati o‘tsa — `php artisan user:reset-2fa 998XXXXXXXXX`.
5. Yangilash — quyidagi "Yangilash va orqaga qaytarish" bo‘limi.

Quyida `dc` — `docker compose -f deploy/docker-compose.prod.yml --env-file .env`.

## Yangilash va orqaga qaytarish

1. `export TAG=$(git rev-parse --short HEAD)` — har versiya o‘z tegi bilan quriladi, eskisi serverda qoladi. Ishlab turgan tegni yozib qo‘ying.
2. `dc build`
3. `dc exec backup sh /backup.sh` — migratsiyadan oldingi zaxira.
4. `dc run --rm app php artisan migrate --force` — sayt shu paytda eski kod bilan ishlab turadi.
5. `dc up -d` — konteynerlar almashadi (bir necha soniya uzilish), `worker` ham yangi kodni oladi.
6. `dc ps` da hammasi `healthy`, `https://<domen>/up` 200 bo‘lsin.

Orqaga: `TAG=<oldingi teg> dc up -d --no-build`. Baza orqaga qaytarilmaydi, shuning uchun migratsiya qoidasi: bir relizda ustun yoki jadval faqat **qo‘shiladi**, keyin to‘ldiriladi, eskisi esa hech bir ishlayotgan kod ishlatmaydigan **keyingi** relizda o‘chiriladi. `migrate:rollback` prodda ishlatilmaydi.

## Zaxira

`backup` xizmati bazani har soatda (14 kun saqlanadi), yuklangan fayllarni kuniga bir marta (7 kun) `BACKUP_DIR` ga yozadi (`.env` da; standart `/var/backups/ustamebel`). Dump yozilgach to‘liq o‘qib tekshiriladi. 6 soat yangi zaxira bo‘lmasa xodimlar guruhiga xabar keladi.

- **Boshqa joyga nusxa majburiy:** server diski yo‘qolsa shu papka ham yo‘qoladi. Serverning cron’ida, masalan, `rclone copy /var/backups/ustamebel zaxira:ustamebel`. Ichida shaxsiy hujjatlar bor: `zaxira` shifrlangan (`rclone crypt`) bo‘lsin.
- **`APP_KEY` ni alohida, xavfsiz joyda saqlang.** Manzillar va hujjatlar shu kalit bilan shifrlangan: kalitsiz zaxira ularni qaytarmaydi. Zaxira papkasiga `.env` qo‘shilmaydi.
- Eng ko‘p yo‘qotish: bazada 1 soat, fayllarda 1 kun. Kamrog‘i kerak bo‘lsa — WAL arxivi yoki boshqariladigan PostgreSQL.

## Tiklash

1. `dc exec backup sh /restore.sh` (yoki aniq fayl: `/backups/db/<nom>.dump`) — dump **yangi** `restore_...` bazasiga tiklanadi, ishlayotgan bazaga tegilmaydi. Oxirida baza nomi va yozuvlar soni chiqadi.
2. `dc run --rm -e DB_DATABASE=restore_... app php artisan ledger:verify` — pul yozuvlari butunmi.
3. Haqiqiy avariyada: `dc stop web worker scheduler backup`, `.env` da `DB_DATABASE`, `.env.db` da `POSTGRES_DB` ni yangi nomga o‘zgartiring, `dc up -d`. Zaxira vaqtidan keyingi to‘lovlarni Payme va Click kabinetidan solishtiring.
4. Fayllar: `dc exec -T app tar -xzf - -C /var/www/html/storage < /var/backups/ustamebel/files/<sana>.tar.gz`

Oyiga bir marta 1–2-qadamni sinov uchun bajaring, keyin `dc exec backup sh -c 'PGPASSWORD=$POSTGRES_PASSWORD dropdb -h pgsql -U $POSTGRES_USER restore_...'`.

## Eslatmalar

Hodisa (buzib kirish, pul farqi, kalit tarqalishi) va oylik kirish ko‘rigi: [INCIDENT.md](INCIDENT.md).

Qidiruv tizimlari: `https://<domen>/sitemap.xml` ni Google Search Console va Yandex Webmaster’ga qo‘shing (`robots.txt` statik fayl, domenni bilmaydi, shuning uchun unda yo‘q).

CSP sarlavhasi faqat o‘z domenimizdan skript, rasm va so‘rovlarga ruxsat beradi. Tashqi xizmat (xarita, analitika, CAPTCHA, CDN) qo‘shilsa, manzilini `app/Http/Middleware/SecurityHeaders.php` ga yozing.

`worker` bo‘lmasa bildirishnomalar yuborilmaydi, `scheduler` bo‘lmasa taymerlar va eslatmalar ishlamaydi.

Ogohlantirish: botni xodimlar guruhiga qo‘shing va guruh ID sini `STAFF_ALERT_CHAT_ID` ga yozing — pul nomuvofiqligi, to‘xtagan navbat, yangilanmagan zaxira, SMS byudjeti, 24 soatdan beri kutayotgan qaytarish va noto‘g‘ri Payme kaliti haqida xabar keladi. Baza yoki `scheduler` to‘xtaganini esa faqat `https://<domen>/up` ni kuzatadigan tashqi xizmat biladi (500 qaytadi).

Birinchi migratsiyagacha `worker` va logda `relation "cache" does not exist` xatosi chiqadi, bu normal: migratsiyadan keyin o‘zi ishlab ketadi.

HOLAT: 2026-12-25 da Docker 29 da qurilib, shu tartib bo‘yicha toza bazada sinalgan (sahifalar, seed, birinchi admin, yuklash chegaralari, yopiq `storage`). Sinalmagan: haqiqiy SMS bilan kirish, to‘lov, `tls` xizmati (sertifikat faqat haqiqiy domen bilan olinadi). 2026-12-28 da zaxira va tiklash shu compose bilan sinalgan: barcha jadvallar soni, indeks va triggerlar teng, `ledger:verify` toza. 2027-01-02 da `app` ning ishga tushishdagi keshi (`php artisan optimize`) prod sozlamasi bilan konteynerda sinalgan: `.env` o‘zgarsa `dc up -d` keshni ham yangilaydi.
