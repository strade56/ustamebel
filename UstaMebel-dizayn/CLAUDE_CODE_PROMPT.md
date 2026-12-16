# Claude Code uchun prompt — UstaMebel

> Bu faylni loyiha papkasiga `UstaMebel-dizayn/` bilan birga qo‘ying va quyidagi chiziqdan pastdagi matnni Claude Code’ga bering.
> “Texnologiyalar” bo‘limidagi stekni boshlashdan oldin o‘zingizga moslab o‘zgartirishingiz mumkin.

---

Sen tajribali fullstack muhandissan. Vazifa — **UstaMebel** marketplace’ini ishlaydigan MVP darajasida qurish. Dizayn tayyor va `./UstaMebel-dizayn/` papkasida turibdi. Interfeysni shu dizayn bo‘yicha aniq chiz, o‘zingdan yangi ko‘rinish o‘ylab topma.

## 0. Ishni boshlashdan oldin

1. Quyidagilarni o‘qib chiq:
   - `UstaMebel-dizayn/README.md`
   - `UstaMebel-dizayn/design-tokens/tokens.json`
   - `UstaMebel-dizayn/preview/` ichidagi **barcha** HTML fayllar. Bu ko‘rinish bo‘yicha yagona haqiqat manbai: ranglar, o‘lchamlar, matnlar, holatlar shu yerdan olinadi.
2. Agar brauzer vositasi (Playwright va h.k.) bo‘lsa, har bir preview’ni skrinshot qilib ko‘r.
3. Ildiz papkada `PLAN.md` yoz:
   - ma’lumotlar modeli (ER);
   - buyurtma holat mashinasi;
   - escrow hisob-kitobi;
   - marshrutlar ro‘yxati;
   - quyidagi bosqichlar bo‘yicha ish rejasi.
4. Rejani menga ko‘rsat va tasdiqlashimni kut. Kod yozishni faqat shundan keyin boshla.
5. Noaniq joy chiqsa (masalan, ICan integratsiyasi), o‘zing to‘qib chiqarma: so‘ra yoki interfeys + stub qoldir va `PLAN.md` dagi “Ochiq savollar” bo‘limiga yoz.

## 1. Mahsulot

UstaMebel — O‘zbekistonda buyurtma asosidagi korpus mebel (shkaf-kupe, oshxona, yotoqxona, ofis) uchun platforma. Asosiy g‘oya — **ishonch**: tekshirilgan ustalar, himoyalangan to‘lov (escrow), muddat nazorati.

**Asosiy oqim:**

1. Xaridor kalkulyatorda o‘lcham kiritadi va taxminiy narx oralig‘ini ko‘radi.
2. So‘rov yuboradi: manzil, o‘lchash sanasi, foto, SMS orqali tasdiq.
3. So‘rov hudud va mebel turi bo‘yicha mos tekshirilgan ustalarga boradi. Usta taklif berganda lid uchun to‘laydi.
4. Xaridor 3–5 ta taklifni solishtirib, bittasini tanlaydi.
5. Buyurtma 7 bosqichdan o‘tadi: **Avans kutilmoqda → O‘lchash → Smeta tasdig‘i → Ishlab chiqarish → O‘rnatish → Qabul → Yopilgan**.
6. To‘lov uch qismda escrowga tushadi: avans 30%, ishlab chiqarish 50%, o‘rnatish 20%. Ulushlar sozlanadigan bo‘lsin.
7. Pul ustaga **faqat xaridor bosqichni tasdiqlagandan keyin** o‘tadi. Avtomatik chiqarish yo‘q.
8. “Muammo bor” → nizo ochiladi. Bosqich to‘xtaydi, escrow muzlatiladi. Moderator 48 soat ichida qaror chiqaradi:
   - to‘liq qaytarish;
   - qisman qaytarish (summa ikki tomonga bo‘linadi);
   - sotuvchiga chiqarish.
9. Yopilgandan keyin xaridor baho va sharh qoldiradi: umumiy baho + sifat, muddat, muloqot, tozalik + teglar + fotolar.

**Rollar:**

- **Xaridor** — ko‘pincha telefondan kiradi.
- **Sotuvchi** (ustaxona egasi) — telefon va Telegram, ba’zan kompyuter.
- **O‘lchovchi / o‘rnatuvchi** — joyida mobil qurilmadan ishlaydi; offline rejim kerak.
- **Moderator / admin** — kompyuterda ishlaydi.

## 2. Texnologiyalar (o‘zgartirish mumkin)

- **Backend:** Laravel (eng so‘nggi barqaror versiya), PHP 8.3+, PostgreSQL, Redis, navbatlar (Horizon), Laravel Reverb (chat va real-time holatlar).
- **Frontend:** Inertia.js + Vue 3 + TypeScript + Tailwind CSS. `design-tokens/tailwind.preset.js` ni preset sifatida ula.
- **O‘lchovchi ilovasi:** PWA (service worker + IndexedDB), dalolatnomani offline saqlab, keyin yuborish.
- **Auth:** telefon + SMS kod (Sanctum). Rollar uchun `spatie/laravel-permission`, fayllar uchun `spatie/laravel-medialibrary` (S3-mos saqlash).
- **Testlar:** Pest. Holat mashinasi va escrow hisobi 100% test bilan qoplansin.
- **Integratsiyalar** — har biri interfeys + adapter + sandbox/fake shaklida:
  - **Payme:** Merchant API, JSON-RPC.
  - **Click:** Prepare/Complete.
  - **Muddatli to‘lov:** hamkor bank uchun abstrakt provayder.
  - **SMS:** Eskiz.uz adapteri.
  - **Xarita:** Yandex Maps.
  - **Telegram bot:** sotuvchiga yangi so‘rov va bosqich bildirishnomalari.
  - **ICan:** kesish xaritasini yuborish — hozircha faqat interfeys va stub.

  To‘lov provayderlarining aniq protokolini **joriy rasmiy hujjatlaridan tekshir**, xotiradan yozma.

## 3. Ma’lumotlar va biznes qoidalari

- **Pul:** faqat butun son, **tiyin**da (`bigint`). Float ishlatma. Ko‘rsatish formati: `12 500 000 so‘m`, qisqasi `7,8 – 9,4 mln so‘m`.
- **Escrow:** ikki tomonlama yozuvli (double-entry) ledger. Hisoblar:
  - xaridor to‘lovi;
  - escrow (buyurtma bo‘yicha);
  - sotuvchi balansi;
  - platforma komissiyasi;
  - qaytarishlar.

  Har bir harakat bitta tranzaksiya ichida yoziladi, balans hech qachon manfiy bo‘lmaydi. Nizo summasi muzlatilganda hech qanday chiqim bo‘lmaydi. Qisman qaytarishda `xaridorga + ustaga = muzlatilgan summa` sharti tekshirilsin.
- **Komissiya** tarifga bog‘liq: Bepul 7%, Standart 6%, Pro 5%. Komissiya ustaga o‘tkazishda chegiriladi.
- **Lid:** taklif yuborilganda balansdan yechiladi. Narxi so‘rov turi va byudjetiga bog‘liq. Pro tarifda −20%, Standart tarifda −10%.
- **So‘rov** 24 soatdan keyin yoki 5 ta taklif to‘lganda yopiladi.
- **Bosqich tasdig‘i:** ishlab chiqarish va o‘rnatish bosqichida usta foto va dalolatnoma yuklaydi, xaridor tasdiqlaydi.
  - 72 soat javob bo‘lmasa — xaridorga eslatma yuboriladi, pul escrowda qoladi.
  - Muddat o‘tsa — “kechikdi” belgisi qo‘yiladi va xabar yuboriladi.
- **Holat mashinasi:** o‘tishlar faqat ruxsat etilgan yo‘nalishda bo‘ladi. Har bir o‘tish audit jurnaliga yoziladi (kim, qachon, nima uchun).
- **To‘lov callback’lari** idempotent bo‘lsin, imzosi tekshirilsin. Har bir provayder tranzaksiyasi saqlansin.
- **Sotuvchini tekshirish:** pasport, YaTT/MChJ guvohnomasi, ustaxona manzili va fotosi, bank rekvizitlari.
  - Hammasi tasdiqlanmaguncha usta taklif bera olmaydi.
  - Bank rekvizitlari tasdiqlanmaguncha balansdan pul yecha olmaydi.
- **Interfeys tili:** o‘zbek (lotin) asosiy, qo‘shimcha o‘zbek (kirill) va rus; almashtirgichda O‘z / Ўз / Ру. Barcha matnlar tarjima fayllarida bo‘lsin. O‘zbek lotinida o‘ va g‘ uchun ‘ (U+2018), tutuq belgisi uchun ’ (U+2019) ishlatiladi.
- **Telefon formati:** `+998 90 123 45 67` (mask bilan).

**Asosiy jadvallar (taxminiy):**

- Foydalanuvchi va sotuvchilar: `users`, `sellers`, `seller_documents`, `seller_service_areas`, `districts`, `furniture_types`.
- So‘rov va buyurtma: `price_estimates`, `requests`, `request_photos`, `offers`, `orders`, `order_stages`, `stage_evidence`, `measurements`.
- Pul: `payments`, `ledger_accounts`, `ledger_entries`, `payouts`, `leads`, `subscriptions`, `plans`.
- Nizo va muloqot: `disputes`, `dispute_events`, `chat_threads`, `messages`, `reviews`.
- Tizim: `notifications`, `audit_log`.

## 4. Dizaynga sodiqlik

- Ranglar, shriftlar (Manrope + Golos Text), radiuslar va o‘lchamlar faqat `tokens.json` dan olinadi.
- Avval qayta ishlatiladigan komponentlarni yarat va har birini dizayn tizimi sahifasidagi (`preview/Main.html`) ko‘rinish bilan solishtir:
  - Button (primary, secondary, ghost, danger, sm, loading, disabled);
  - Input, Select, Chip, Badge (verified, escrow, rating, status);
  - Card, StageTimeline (gorizontal, vertikal, ixcham segmentli; holatlari — bajarilgan, joriy, kutilmoqda, nizo, yopilgan);
  - EscrowCard, MasterCard, OfferCard, MoneyText, EmptyState, Skeleton, ErrorState;
  - BottomNav (mobil), SellerSidebar, AdminSidebar.
- Ishonch belgilari har joyda ko‘rinsin: “Tekshirilgan usta”, “Pul himoyalangan”, reyting, bajarilgan buyurtmalar soni.
- Mobil ekranlar 390 px da preview bilan mos kelsin. Desktop sahifalar 1440 px da mos kelsin va telefonda ham ishlasin.
- Bo‘sh, yuklanayotgan va xato holatlari `preview/Holatlar.html` dagi uslubda: skelet qum gradientida, spinner yo‘q, har bir holatda keyingi qadam taklif qilinadi. Nizo (qizil) va yopilgan (yashil) holatlari `Kuzatuv-nizo.html` va `Kuzatuv-yopilgan.html` da.
- Kirish imkoniyati (accessibility):
  - haqiqiy `<button>`, `<a>`, `<label>` ishlatilsin;
  - faqat ikonkadan iborat tugmalarda `aria-label` bo‘lsin;
  - matn kontrasti ≥ 4.5:1;
  - bosiladigan maydon ≥ 44 px.
- Lorem ipsum ishlatma. Seed ma’lumotlari real ko‘rinsin: Toshkent tumanlari, o‘zbekcha ismlar, haqiqiy mebel nomlari va narxlari (preview’dagi misollardan foydalan).

## 5. Bosqichlar (har biri tugagach to‘xta, qisqa hisobot ber)

1. **Asos.** Loyiha skeleti, tokenlar, komponentlar kutubxonasi, i18n, auth (telefon + SMS fake), rollar, seed. `/ui` sahifasida barcha komponentlar ko‘rinsin.
2. **Xaridor: kashf qilish.**
   - Bosh sahifa (1).
   - Kalkulyator (2) — narx formulasi sozlamalardan olinadi; jonli eskiz `Kalkulyator-desktop.dc.html` dagi kabi.
   - So‘rov yuborish (3).
3. **Sotuvchi: lidlar.**
   - So‘rovlar lentasi (9) — hudud va tur filtri, qolgan vaqt, lid narxi.
   - Taklif formasi (10).
   - Tekshiruv bilan profil (13).
   - Telegram bildirishnomasi.
4. **Takliflar va buyurtma.** Takliflarni solishtirish (4), tanlash, buyurtma yaratish, holat mashinasi va testlari.
5. **Escrow va to‘lov.**
   - Ledger.
   - Payme / Click / muddatli to‘lov sandbox’i.
   - To‘lov oynasi (6).
   - Buyurtma kuzatuvi (5) barcha holatlari bilan.
   - Bosqichni tasdiqlash va pulni chiqarish.
6. **Sotuvchi: ish jarayoni.**
   - Kanban (11) — bosqichni yopish: foto + dalolatnoma; “ICan’ga yuborish” stub.
   - Moliya (12) — balans, escrowda kutilayotgan summa, o‘tkazmalar tarixi, lid to‘lovlari, tariflar.
7. **O‘lchovchi PWA.**
   - Bugungi vazifalar va yo‘l (14).
   - Dalolatnoma (15) — o‘lchamlar, devor sxemasi, 4 ta majburiy foto, xaridor imzosi (canvas), offline navbat.
8. **Muloqot.** Chat (7) — Reverb, foto va fayl (smeta PDF). Baho va sharh (8). Reyting hisoblanishi.
9. **Admin.**
   - Sotuvchilarni tekshirish navbati (16).
   - Nizolar (17) — buyurtma tarixi, chat parchalari, fotolar; to‘liq yoki qisman qaytarish yoki sotuvchiga chiqarish; ikki tomonga asoslash.
   - Moliyaviy ko‘rinish (18) — escrow balansi, komissiya, lid va obuna daromadi, XLSX eksport.
10. **Sayqal.**
    - Barcha bo‘sh, yuklanayotgan va xato holatlari.
    - O‘z / Ўз / Ру tarjimalari.
    - Rate limit, fayl hajmi cheklovlari, audit.
    - README (ishga tushirish, `.env` namunasi, sandbox kalitlari qayerga qo‘yiladi).

## 6. Har bir bosqichda qabul mezonlari

- `php artisan test` yashil.
- Lint va type-check xatosiz.
- Yangi ekranlar preview bilan yonma-yon solishtirilgan; farqlar ro‘yxatda ko‘rsatilgan.
- Pul bilan bog‘liq har qanday o‘zgarish ledger testlari bilan himoyalangan.
- Sirlar (API kalitlari) faqat `.env` da. Kodga yoki commit’ga tushmaydi.
- Har bir bosqich alohida commit, aniq xabar bilan.

Boshla: 0-bandni bajar va `PLAN.md` ni ko‘rsat.
