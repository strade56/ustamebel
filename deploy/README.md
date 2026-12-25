# Produksiyaga chiqarish (Docker)

Fayllar: `Dockerfile` (app/worker/scheduler uchun bitta tasvir), `nginx.conf`, `docker-compose.prod.yml`.

1. `APP_KEY` yarating: `echo "base64:$(openssl rand -base64 32)"` va natijani `.env` ga yozing (konteynerda `.env` fayli yo‘q, `key:generate` ishlamaydi). `.env` ni `.env.example` dagi PRODUKSIYA blokiga ko‘ra to‘ldiring (`APP_ENV=production`, `APP_DEBUG=false`, `DB_HOST=pgsql`, `SMS_DRIVER=eskiz`, `PAYMENTS_SANDBOX=false`, `PAYME_ALLOWED_IPS` / `CLICK_ALLOWED_IPS` — provayder hujjatidagi IP lar).
2. `.env.db` ga `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD` yozing (`.env` dagi `DB_*` bilan bir xil).
3. `docker compose -f deploy/docker-compose.prod.yml --env-file .env up -d --build`
4. Birinchi marta (`docker compose -f deploy/docker-compose.prod.yml exec app ...`):
   - `php artisan migrate --force`
   - `php artisan db:seed --force` — faqat rollar, katalog va sozlamalar (prodda demo ma’lumot qo‘shilmaydi). Keyin qayta yurgizmang: admin o‘zgartirgan sozlama va tariflar boshlang‘ich qiymatga qaytadi.
   - `php artisan user:grant-role 998XXXXXXXXX admin` — birinchi admin; moderator va o‘lchovchi (`measurer`) ham shunday.
5. Har yangilanishda: tasvirni qayta quring, `migrate --force`, keyin `exec worker php artisan queue:restart`.

`worker` bo‘lmasa bildirishnomalar yuborilmaydi, `scheduler` bo‘lmasa taymerlar va eslatmalar ishlamaydi.

HOLAT: bu fayllar Docker daemon yo‘q mashinada yozilgan va ISHGA TUSHIRIB SINALMAGAN. Birinchi qurishda PHP kengaytmalari, `storage` ruxsatlari va ommaviy `storage` (KYC fayllari ochiq bo‘lmasligi) ni tekshiring. HTTPS/TLS terminatori alohida.
