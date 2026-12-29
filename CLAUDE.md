# UstaMebel

Mebel marketpleysi MVP. Reja va bosqichlar: `PLAN.md`. Dizayn manbasi: `UstaMebel-dizayn/preview/` (UI aynan shunga mos bo‘lishi shart).

## Buyruqlar (Windows, PHP 8.4)
- Testlar: `php artisan test`
- JS testlar: `npm run test:js`
- Lint: `npx eslint .`, `vendor/bin/pint --test`, `vendor/bin/phpstan analyse`, `npx vue-tsc --noEmit`
- Build: `npx vite build`
- Dev server: `.claude/launch.json` → `ustamebel` (php -S + scripts/dev-router.php, :8000)
- Baza: hozircha SQLite (`database/database.sqlite`); prod/5-bosqichdan PostgreSQL (`docker-compose.yml`)

## Qoidalar
- Pul faqat butun tiyin (int). Ko‘rsatish: `App\Support\Money` / `resources/js/lib/format.ts` (ikkalasi bir xil qoida).
- Telefon `998XXXXXXXXX` saqlanadi (`App\Support\Phone`).
- Tarjima: `lang/{uz,ru}.json` qo‘lda, `uz_Cyrl.json` — `npm run lang:cyrl` bilan generatsiya. Apostrof: ‘ (U+2018), ’ (U+2019).
- Ranglar faqat tokenlardan (preset + `resources/css/app.css` @theme), xom hex yo‘q.
- Tashqi integratsiyalar: interfeys + adapter + fake. To‘lov protokollari rasmiy hujjatdan tekshiriladi.
- `audit_log` faqat qo‘shiladi (update/delete taqiqlangan).
- Har bosqich alohida commit.
- Yangi migratsiya nomi doim eng oxirgisidan keyin (`ls database/migrations`): eski nomlar kelajak sana bilan, `make:migration` bergan bugungi sana ularning oldiga tushib qoladi.
