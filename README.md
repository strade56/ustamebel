# UstaMebel

Mebel marketpleysi MVP: xaridor so‘rov qoldiradi, ustalar taklif beradi, to‘lov escrow orqali himoyalanadi, o‘lchovchi va moderator jarayonni to‘ldiradi.
Reja: `PLAN.md`. Dizayn manbasi: `UstaMebel-dizayn/preview/`. Qoidalar: `CLAUDE.md`.

Stek: Laravel 13 / PHP 8.4, Inertia + Vue 3 + TypeScript, Tailwind. Baza: SQLite (lokal), PostgreSQL (prod, `docker-compose.yml`).

## Ishga tushirish (lokal)

Talab: PHP 8.4 (`pdo_sqlite`, `gd`, `intl`), Composer, Node 22+.

```powershell
composer setup
php artisan migrate:fresh --seed
npx vite build
php -d extension=pdo_sqlite -S 127.0.0.1:8000 -t public scripts/dev-router.php
```

`composer setup` `.env` yaratadi, kalit generatsiya qiladi, migratsiya va build qiladi. Lokal uchun `.env` da `DB_CONNECTION=sqlite` qiling.
Postgres kerak bo‘lsa: `docker compose up -d` (pgsql + redis), `.env.example` dagi `DB_*` qiymatlari mos.

Rejalashtirilgan vazifalar (taymerlar, kunlik yechish) uchun scheduler ishlashi kerak: `php artisan schedule:work`.

Bildirishnomalar (Telegram/SMS) navbat orqali ketadi (`QUEUE_CONNECTION=database`), shuning uchun alohida jarayon kerak: `php artisan queue:work --tries=1`.

## Demo hisoblar (seed)

Kirish — telefon + SMS kodi. `SMS_DRIVER=log` da kod `storage/logs/laravel.log` ga yoziladi.

| Rol | Telefon |
|---|---|
| Xaridor (Nodira) | 998934562108 |
| Usta (Akmal Mebel) | 998901234567 |
| O‘lchovchi (Jasur) | 998935550011 |
| Moderator | 998901112233 |
| Admin | 998901112200 |

Kabinetlar: usta `/usta` (telefonga o‘rnatiladi, `public/usta.webmanifest`), o‘lchovchi `/olchovchi` (PWA), moderator/admin `/admin`, komponentlar galereyasi `/ui`.

## `.env` kalitlari

Hamma tashqi kalitlar faqat `.env` da; `.env.example` da bo‘sh nomlar bor. Lokalda kalit bo‘lmasa tizim fake adapterlarda ishlaydi (SMS va Telegram logga yoziladi, to‘lov sandbox). Prodda (`APP_ENV=production`) fake yo‘q: `PAYMENTS_SANDBOX` yoqilgan yoki `SMS_DRIVER` `eskiz` bo‘lmasa ilova ishga tushmaydi, yechish onlayn kanal ulanmaguncha qo‘lda: admin bank orqali o‘tkazib, Admin → Yechishlar’da yopadi.

| Guruh | Kalitlar | Izoh |
|---|---|---|
| SMS | `SMS_DRIVER` (`log`/`eskiz`), `ESKIZ_*` | `log` — kod logga yoziladi |
| Telegram | `TELEGRAM_DRIVER`, `TELEGRAM_BOT_TOKEN`, `TELEGRAM_BOT_USERNAME`, `TELEGRAM_WEBHOOK_SECRET` | webhook: `POST /webhooks/telegram` |
| To‘lov | `PAYMENTS_SANDBOX`, `PAYME_*`, `CLICK_*` | webhooklar: `/webhooks/payme`, `/webhooks/click/prepare`, `/webhooks/click/complete` |
| Fayllar | `FILESYSTEM_DISK`, `AWS_*` | shaxsiy hujjatlar va dalillar maxfiy `local` diskda |

### Sandbox

`PAYMENTS_SANDBOX` ko‘rsatilmasa production bo‘lmagan muhitda sandbox yoqiq (production da o‘chiq). Yoqiq bo‘lsa provayder o‘rniga sandbox sahifa ochiladi (`/tolov/sinov/{payment}`): to‘lovni "muvaffaqiyatli" qilib yakunlash mumkin. Payme/Click rasmiy sandbox kalitlari olinganda `PAYME_*` / `CLICK_*` to‘ldiriladi; protokollar rasmiy hujjat bilan tekshirilishi kerak (PLAN ochiq savollari 11, 15).

## Tekshiruvlar

```powershell
php artisan test
npm run test:js
vendor/bin/pint --test
php -d memory_limit=1G vendor/bin/phpstan analyse --no-progress
npx eslint .
npx vue-tsc --noEmit
npx vite build
```

`PolishTest` himoya testlari: 3 tilning kalitlari mos, ishlatilgan har kalit tarjimada bor, har o‘zgartiruvchi marshrutda rate limit, har fayl qoidasida o‘lcham cheklovi, `audit_log` faqat qo‘shiladi.

## Tarjima

`lang/uz.json` va `lang/ru.json` qo‘lda; `lang/uz_Cyrl.json` — `npm run lang:cyrl` bilan generatsiya (kirill matnini tekshirtirish kerak). Apostrof: ‘ (U+2018), ’ (U+2019).

## Arxitektura qisqacha

- Pul — butun tiyin; ikki yozuvli `Ledger` (escrow, komissiya, to‘lovlar, qaytarishlar).
- Buyurtma holati faqat `OrderStateMachine` orqali o‘zgaradi; pul harakati `EscrowService` da.
- Integratsiyalar: interfeys + adapter + fake (SMS, Telegram, to‘lov, yechish, ICan eksport).
- `audit_log` faqat qo‘shiladi (model update/delete ni rad etadi).

## Ma’lum cheklovlar

- Chat real vaqtda emas, 5 soniyalik polling (Reverb ulanmagan).
- Click protokoli, Payme test hosti, bo‘lib to‘lash (faqat sandbox) va yechish provayderi hali tasdiqlanmagan (`PLAN.md`, ochiq savollar).
- Kalkulyator formulasi sozlamalarda tahrirlanmaydi; faqat shkaf-kupe.
