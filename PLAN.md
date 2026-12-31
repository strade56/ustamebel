# UstaMebel — MVP reja

> Holat: **tasdiq kutilmoqda.** Kod yozish shu reja tasdiqlangandan keyin boshlanadi.
> Manba: `CLAUDE_CODE_PROMPT.md`, `UstaMebel-dizayn/` (README, tokens, 27 ta preview, `source/Kalkulyator-desktop.dc.html` skripti).

## 0. Muhit va tuzilma

| Narsa | Qaror |
|---|---|
| Ildiz | `D:\Mebel EcoSystem\` — Laravel ilovasi shu yerda, `UstaMebel-dizayn/` ichida qoladi (faqat o‘qiladi). |
| Backend | Laravel (o‘rnatish paytidagi eng so‘nggi barqaror), PHP 8.4 (lokalda bor). |
| Baza, kesh | `docker-compose.yml`: PostgreSQL 17 + Redis 7 (lokalda yo‘q). PHP lokal ishlaydi. |
| Redis klienti | `predis` — Windows PHP’da `phpredis` kengaytmasi yo‘q. |
| Navbatlar | Horizon o‘rnatiladi, lekin u `pcntl` talab qiladi → Windows’da ishlamaydi. Lokalda `queue:work`, Horizon — Linux/prod’da. |
| Real-time | Laravel Reverb (`private-order.{id}`, `private-thread.{id}`, `private-seller.{id}`). |
| Frontend | Inertia + Vue 3 + TS + Tailwind; `design-tokens/tailwind.preset.js` preset sifatida. Shriftlar: Manrope, Golos Text. |
| PWA | `vite-plugin-pwa` (Workbox) + `idb` (IndexedDB), faqat `/olchovchi` qismi uchun. |
| Sifat | Pest (+ coverage uchun `pcov` o‘rnatish kerak, hozir yo‘q), Pint, Larastan, ESLint, `vue-tsc`. |
| Fayllar | `spatie/laravel-medialibrary`, disk `s3` (lokalda MinIO yoki `local` disk). |
| Ruxsatlar | `spatie/laravel-permission`: `buyer`, `seller`, `measurer`, `moderator`, `admin`. |
| i18n | `lang/uz.json` (lotin, asosiy), `lang/uz_Cyrl.json`, `lang/ru.json`; Vue’da `laravel-vue-i18n`. |

## 1. Ma’lumotlar modeli (ER)

Pul ustunlari — `bigint`, **tiyin**da (1 so‘m = 100 tiyin), nomi `*_tiyin`. Float yo‘q.

```mermaid
erDiagram
  users ||--o| sellers : "egasi"
  users ||--o{ sms_codes : ""
  sellers ||--o{ seller_documents : ""
  sellers ||--o{ seller_service_areas : ""
  sellers }o--o{ furniture_types : "seller_furniture_types"
  sellers ||--o{ portfolio_items : ""
  sellers ||--o| subscriptions : "joriy tarif"
  subscriptions }o--|| plans : ""
  districts ||--o{ seller_service_areas : ""
  users ||--o{ price_estimates : ""
  price_estimates ||--o| requests : ""
  requests ||--o{ request_photos : ""
  requests ||--o{ offers : ""
  sellers ||--o{ offers : ""
  offers ||--o| leads : "lid to‘lovi"
  offers ||--o| orders : "tanlangan"
  orders ||--|{ order_stages : "7 bosqich"
  order_stages ||--o{ stage_evidence : ""
  orders ||--o{ measurements : ""
  order_stages ||--o{ payments : "bosqich to‘lovi"
  payments ||--o{ provider_transactions : ""
  orders ||--o{ disputes : ""
  disputes ||--o{ dispute_events : ""
  orders ||--|| chat_threads : ""
  chat_threads ||--o{ messages : ""
  orders ||--o| reviews : ""
  ledger_transactions ||--|{ ledger_entries : ""
  ledger_accounts ||--o{ ledger_entries : ""
  sellers ||--o{ payouts : ""
```

### Jadvallar (asosiy ustunlar)

**Foydalanuvchi va sotuvchi**
- `users` — id, phone (unique, `998901234567`), name, locale (`uz`/`uz_Cyrl`/`ru`), telegram_chat_id, phone_verified_at.
- `sms_codes` — phone, code_hash, attempts, expires_at, sent_at (rate limit).
- `sellers` — user_id, brand_name (“Akmal Mebel”), legal_type (`yatt`/`mchj`), stir, workshop_address, workshop_lat/lng, district_id, experience_since, warranty_months, monthly_capacity, status (`draft`/`pending`/`needs_info`/`verified`/`rejected`), payout_enabled_at (bank rekvizitlari tasdiqlangach), rating_avg, rating_count, orders_done, avg_response_minutes.
- `seller_documents` — seller_id, type (`passport`/`license`/`workshop_photo`/`bank_details`), status (`pending`/`approved`/`rejected`), reviewer_id, note, media.
- `seller_service_areas` — seller_id, district_id. `districts` — Toshkentning 12 tumani + Yangihayot (seed). `furniture_types` — shkaf-kupe, oshxona, yotoqxona, ofis, bolalar xonasi.
- `portfolio_items` — seller_id, furniture_type_id, district_id, caption, media.
- `plans` — code (`free`/`standard`/`pro`), price_tiyin (0 / 29 000 000 / 69 000 000), commission_bps (700/600/500), lead_discount_bps (0/1000/2000), monthly_lead_quota (5/30/null). `subscriptions` — seller_id, plan_id, starts_at, ends_at, status.

**So‘rov va buyurtma**
- `price_estimates` — user_id (null bo‘lishi mumkin), furniture_type_id, params (jsonb: w, h, d, doors, material, color), low_tiyin, high_tiyin, formula_version.
- `pricing_formulas` — furniture_type_id, version, params jsonb (sozlamalardan tahrirlanadi), active.
- `requests` — № `S-5512`, buyer_id, price_estimate_id, furniture_type_id, district_id, address, apartment, floor, lat/lng, budget_low/high_tiyin, preferred_date, preferred_slot (`09-12`/`12-15`/`15-19`), status (`open`/`closed`/`cancelled`/`ordered`), closes_at (= created + 24 soat), offers_count.
- `request_photos` — request_id, media.
- `offers` — request_id, seller_id, price_tiyin, duration_days, warranty_months, material, hardware, measurement_fee_tiyin, comment, portfolio_item_ids, status (`sent`/`selected`/`rejected`/`expired`).
- `leads` — offer_id, seller_id, price_tiyin, discount_bps, ledger_transaction_id.
- `orders` — № `UM-24817`, request_id, offer_id, buyer_id, seller_id, measurer_id, total_tiyin, commission_bps (tanlash paytidagi tarifdan **snapshot**), split_bps (jsonb `[3000,5000,2000]` snapshot), status (holat mashinasi), status_before_dispute, deadline_at, is_late, closed_at.
- `order_stages` — order_id, code (`advance`/`measurement`/`estimate`/`production`/`installation`/`acceptance`/`closed`), position 1–7, status (`pending`/`active`/`awaiting_funding`/`awaiting_confirmation`/`confirmed`/`disputed`), amount_tiyin (faqat to‘lov bosqichlarida: advance, production, installation), due_at, submitted_at, confirmed_at, reminder_sent_at.
- `stage_evidence` — order_stage_id, uploaded_by, kind (`photo`/`act_pdf`/`video`), note, media.
- `measurements` — order_id, measurer_id, scheduled_at, address, dims jsonb (kenglik, balandlik, chuqurlik, egrilik, rozetka, plintus), wall_sketch jsonb, notes, buyer_signature (media), signed_at, client_uuid (offline idempotentlik uchun, unique), submitted_at.

**Pul**
- `payments` — order_stage_id, provider (`payme`/`click`/`installment`), amount_tiyin, status (`created`/`pending`/`paid`/`failed`/`cancelled`/`refunded`), paid_at.
- `provider_transactions` — payment_id, provider, external_id (unique per provider), method, request_payload, response_payload, state, created_at. Har bir callback shu yerda saqlanadi.
- `ledger_accounts`, `ledger_transactions`, `ledger_entries` — 3-bo‘limga qarang.
- `payouts` — seller_id, amount_tiyin, card_mask, status (`requested`/`sent`/`confirmed`/`failed`), provider_ref.

**Nizo va muloqot**
- `disputes` — № `N-1093`, order_id, order_stage_id, opened_by, reasons (jsonb: `quality`, `size_mismatch`, …), description, frozen_tiyin, status (`new`/`reviewing`/`resolved`), deadline_at (= ochilgan + 48 soat, uzaytirish mumkin), resolution (`full_refund`/`partial`/`release`), refund_tiyin, release_tiyin, justification, resolved_by, resolved_at; ruling (jsonb), appeal_until, appealed_at (shikoyat, pastda).
- `dispute_events` — dispute_id, actor_id, type (`opened`/`seller_reply`/`evidence`/`moderator_note`/`extended`/`resolved`), body, media.
- `chat_threads` — order_id (yoki request_id). `messages` — thread_id, sender_id, body, attachment (foto/PDF), kind (`text`/`estimate`), read_at.
- `reviews` — order_id (unique), buyer_id, seller_id, rating, quality, punctuality, communication, cleanliness (1–5), tags jsonb, body, hide_name, media.

**Tizim**
- `notifications` (Laravel standart: database + Telegram + SMS kanallari).
- `audit_log` — actor_id, subject (morph), event (`order.transition`, `ledger.posted`, `seller.verified`, …), from, to, reason, meta jsonb, ip, created_at. Faqat qo‘shiladi, tahrirlanmaydi.
- `settings` — key/value jsonb (escrow ulushlari, lid narx matritsasi, kalkulyator formulasi, SLA’lar).

## 2. Buyurtma holat mashinasi

```mermaid
stateDiagram-v2
  [*] --> awaiting_advance: taklif tanlandi
  awaiting_advance --> measuring: avans escrowga tushdi (callback)
  awaiting_advance --> cancelled: xaridor bekor qildi / 24 soat to‘lanmadi
  measuring --> estimate_approval: dalolatnoma + smeta yuklandi
  estimate_approval --> production: smeta tasdiqlandi va 50% escrowga tushdi
  estimate_approval --> cancelled: smeta rad etildi (avans qaytariladi — ochiq savol 6)
  production --> installation: xaridor ishlab chiqarishni tasdiqladi va 20% escrowga tushdi
  installation --> acceptance: usta o‘rnatishni yakunladi (foto + dalolatnoma)
  acceptance --> closed: xaridor qabul dalolatnomasiga imzo qo‘ydi
  measuring --> disputed
  estimate_approval --> disputed
  production --> disputed
  installation --> disputed
  acceptance --> disputed
  disputed --> cancelled: to‘liq qaytarish
  disputed --> production: qisman / chiqarish (oldingi holatdan davom)
  closed --> [*]
  cancelled --> [*]
```

Qoidalar:
- Ruxsat etilgan o‘tishlar bitta joyda — `App\Domain\Orders\OrderStateMachine` (jadval: `from → [to, kim, guard]`). Boshqa yo‘l bilan `status` o‘zgarmaydi (model’da `status` to‘g‘ridan-to‘g‘ri yozilsa — exception).
- Har bir o‘tish: `DB::transaction` ichida `orders` qatori `FOR UPDATE`, guard tekshiruvi, holat, `order_stages` yangilanishi, ledger postingi (agar bor bo‘lsa), `audit_log` (kim, qachon, nima uchun), keyin event → bildirishnoma + Reverb.
- `disputed` → `status_before_dispute` saqlanadi; “qisman” yoki “chiqarish” qarorida buyurtma shu holatdan keyingi bosqichga o‘tadi (diagrammadagi `production` — misol).
- Guard’lar: rol (masalan, faqat xaridor tasdiqlaydi), bosqich `awaiting_confirmation` da, kerakli dalil bor (ishlab chiqarish va o‘rnatishda foto + dalolatnoma), keyingi bosqich puli escrowda (`awaiting_funding` emas), nizo yo‘q.
- Taymerlar (scheduler):
  - `awaiting_confirmation` 72 soat → xaridorga eslatma (SMS + Telegram + in-app), pul joyida. Topshirilgan ish (ishlab chiqarish, qabul): 6-kuni oxirgi ogohlantirish, 7 kun jimlikdan keyin avtomatik tasdiq (egasi qarori, 2026-12-31). **Smeta avtomatik tasdiqlanmaydi.**
  - `due_at` o‘tdi → `is_late = true`, ikki tomonga xabar.
  - nizo `deadline_at` o‘tdi → moderatorlarga eskalatsiya (avtomatik qaror yo‘q).
  - nizo qarori e’lon qilingach 48 soat pul muzlatilgan turadi (`appeal_until`), keyin qaror o‘zi bajariladi. Shu vaqtda taraflardan biri bir marta shikoyat qilsa, ishni birinchi qarorni chiqarmagan xodim ko‘radi: uning qarori yakuniy va darhol bajariladi (egasi qarori, 2026-12-31).
  - so‘rov `closes_at` yoki `offers_count = 5` → `closed`.
- Testlar: har bir ruxsat etilgan o‘tish (yashil) + har bir taqiqlangan juftlik (jadvaldan generatsiya, qizil) + guard’lar + audit yozuvi. 100% qamrov.

## 3. Escrow hisob-kitobi (double-entry ledger)

**Hisoblar** (`ledger_accounts`: code, type, normal_side, owner, balance_tiyin, frozen_at):

| Hisob | Normal tomon | Ma’nosi |
|---|---|---|
| `clearing:{payme\|click\|installment\|bank}` | debet | “Xaridor to‘lovi” — provayderda turgan pul |
| `escrow:order:{id}` | kredit | Buyurtma bo‘yicha himoyalangan pul |
| `seller:{id}:balance` | kredit | Sotuvchi balansi (yechish mumkin) |
| `seller:{id}:lead_wallet` | kredit | Lid balansi |
| `platform:commission` | kredit | Komissiya daromadi |
| `platform:leads` / `platform:subscriptions` | kredit | Lid va obuna daromadi |
| `refunds:payable` | kredit | Xaridorga qaytarilishi kerak |
| `payouts:in_transit` | kredit | Sotuvchiga yo‘lda |

**Invariantlar**
- Har bir `ledger_transaction`da Σdebet = Σkredit; `amount > 0`; `idempotency_key` unique.
- `balance_tiyin >= 0` — Postgres `CHECK` cheklovi (normal tomonga nisbatan). Ya’ni balans **hech qachon** manfiy bo‘lmaydi, xato bo‘lsa butun tranzaksiya qaytariladi.
- Hisoblar `id` bo‘yicha tartibda `SELECT … FOR UPDATE` qilinadi (deadlock’siz).
- `frozen_at` qo‘yilgan hisobdan **hech qanday debet** yo‘q (servisda tekshiriladi + test). Muzlatish postingsiz, faqat belgi.

**Postinglar**

| Hodisa | Debet | Kredit |
|---|---|---|
| Bosqich to‘lovi tushdi | clearing:provider | escrow:order |
| Bosqich tasdiqlandi, summa A | escrow:order A | seller:balance (A − fee), platform:commission fee |
| Nizo ochildi | — (escrow:order `frozen_at`) | — |
| To‘liq qaytarish F | escrow:order F | refunds:payable F |
| Qisman: xaridorga B, ustaga S, B + S = F | escrow:order F | refunds:payable B, seller:balance (S − fee), platform:commission fee |
| Qaytarish provayderda bajarildi | refunds:payable | clearing:provider |
| Yechish so‘rovi | seller:balance | payouts:in_transit |
| Yechish tasdiqlandi / xato | payouts:in_transit / payouts:in_transit | clearing:bank / seller:balance |
| Lid balansini to‘ldirish | clearing:provider yoki seller:balance | seller:lead_wallet |
| Lid yechildi (taklif yuborildi) | seller:lead_wallet | platform:leads |
| Obuna | seller:lead_wallet yoki seller:balance | platform:subscriptions |

**Hisob qoidalari**
- Bosqich summalari: `split_bps` (standart 3000/5000/2000, `settings`da sozlanadi, buyurtmaga snapshot). `advance = floor(total × 3000 / 10000)`, `production = floor(total × 5000 / 10000)`, `installation = total − advance − production` — yig‘indi doim aniq `total`.
- Komissiya: `fee = intdiv(A × commission_bps + 5000, 10000)` (yarimdan yuqoriga yaxlitlash), faqat ustaga chiqarishda.
- Qisman qaytarish: `B + S === F` va `B, S >= 0` tekshiriladi, aks holda rad.
- Misol (preview’dan): 8 600 000 so‘m → 2 580 000 / 4 300 000 / 1 720 000; Pro 5%: 4 300 000 dan 215 000 komissiya.
- Testlar: har bir posting turi, balans yig‘indisi, manfiyga tushish urinishi, muzlatilgan hisobdan yechish urinishi, idempotent qayta chaqiruv, yaxlitlash chekka holatlari (1 tiyin, toq summalar). 100% qamrov.

**To‘lov callback’lari**: imzo/auth tekshiruvi → `provider_transactions`ga yozish → `(provider, external_id)` bo‘yicha idempotentlik → ledger posting → holat o‘tishi. Payme JSON-RPC (`CheckPerformTransaction`, `CreateTransaction`, `PerformTransaction`, `CancelTransaction`, `CheckTransaction`, `GetStatement`) va Click Prepare/Complete aniq maydonlari **5-bosqichda rasmiy hujjatdan tekshirib** yoziladi.

## 4. Biznes qoidalari (qisqa)

- **Lid narxi**: `settings.lead_price_matrix` — mebel turi × byudjet oralig‘i → narx (standart: 20 000 – 45 000 so‘m, preview’dagi misollar). Pro −20%, Standart −10%. Bepul tarif: oyiga 5 ta, Standart 30 ta, Pro cheksiz. Lid balansi yetmasa yoki sotuvchi `verified` bo‘lmasa — taklif yuborib bo‘lmaydi.
- **So‘rov**: 24 soat yoki 5 ta taklif → yopiladi. Mos ustalar: `verified` + hudud + mebel turi.
- **Yechish**: `payout_enabled_at` (bank rekvizitlari tasdiqlangan) bo‘lmasa — taqiqlangan.
- **Kalkulyator** (`Kalkulyator-desktop.dc.html` skriptidan): `area = w×h/10⁶`; `base = area × M[mat] × (d/600) + doors × 250 000`; M: LDSP 1 250 000, MDF 1 650 000, Akril 2 100 000; oraliq `base × 0,92 … base × 1,10`. Koeffitsientlar `pricing_formulas`da sozlanadi.
- **Formatlar**: `12 500 000 so‘m`, `7,9 – 9,4 mln so‘m`, `+998 90 123 45 67`, `18-dekabr`, `2400 × 2600 × 600 mm`. Bitta `money.ts` / `Money` helper (PHP va TS), test bilan.
- **Rate limit**: SMS (1 daqiqada 1, soatda 5), login urinishlari, callback’lar IP allowlist (provayder bersa), fayl ≤ 10 MB foto / 20 MB PDF / 50 MB video.

## 5. Marshrutlar

**Ochiq / xaridor** (Inertia, sessiya auth)
| Metod | Yo‘l | Ekran |
|---|---|---|
| GET | `/` | 1 Bosh sahifa |
| GET | `/kalkulyator/{type?}` | 2 Kalkulyator |
| POST | `/narx-hisobi` | taxminni saqlash |
| GET/POST | `/sorov/yangi`, `/sorov` | 3 So‘rov yuborish |
| GET | `/kirish`; POST `/kirish/sms`, `/kirish/tasdiq`, `/chiqish` | telefon + SMS |
| POST | `/til/{locale}` | O‘z / Ўз / Ру |
| GET | `/ustalar`, `/ustalar/{seller}` | usta ro‘yxati va profili |
| GET | `/buyurtmalarim` | ro‘yxat |
| GET | `/sorov/{request}/takliflar`; POST `/takliflar/{offer}/tanlash` | 4 Takliflar |
| GET | `/buyurtma/{order}` | 5 Kuzatuv (barcha holatlar) |
| POST | `/buyurtma/{order}/bosqich/{stage}/tasdiq` | bosqichni tasdiqlash |
| POST | `/buyurtma/{order}/smeta/tasdiq`, `/smeta/rad` | smeta |
| POST | `/buyurtma/{order}/nizo`; `/nizo/{dispute}/dalil`, `/nizo/{dispute}/shikoyat`, `/nizo/{dispute}/yopish` | “Muammo bor” |
| GET | `/buyurtma/{order}/tolov/{stage}`; POST `/tolov/{payment}/boshlash` | 6 To‘lov |
| GET/POST | `/buyurtma/{order}/chat`, `/chat/{thread}/xabar` | 7 Chat |
| GET/POST | `/buyurtma/{order}/sharh` | 8 Baho va sharh |

**Sotuvchi** (`/usta`, rol `seller`)
| `/usta/sorovlar` | 9 lenta (filtr: hudud, tur, byudjet, saralash) |
| `/usta/sorovlar/{request}/taklif` (GET/POST) | 10 Taklif formasi |
| `/usta/buyurtmalar` (kanban/ro‘yxat), POST `/usta/buyurtmalar/{order}/bosqich/{stage}/yopish`, POST `/usta/buyurtmalar/{order}/ican` | 11 Kanban |
| `/usta/moliya`, POST `/usta/moliya/yechish`, `/usta/lid-balans`, `/usta/tarif` | 12 Moliya |
| `/usta/profil`, `/usta/profil/hujjatlar`, `/usta/portfolio` | 13 Profil va tekshiruv |
| `/usta/xabarlar` | chatlar |
| GET `/usta/telegram/ulash` | bot deep-link |

**O‘lchovchi PWA** (`/olchovchi`, rol `measurer`)
| `/olchovchi` | 14 Bugungi vazifalar va yo‘l |
| `/olchovchi/vazifa/{measurement}` | 15 Dalolatnoma |
| POST `/api/olchovchi/dalolatnoma` (Sanctum token, `client_uuid` bilan idempotent) | offline navbatdan yuborish |

**Admin** (`/admin`, rol `moderator`/`admin`)
| `/admin/tekshirish`, `/admin/tekshirish/{seller}`, POST `…/tasdiq`, `…/qoshimcha`, `…/rad` | 16 |
| `/admin/nizolar`, `/admin/nizolar/{dispute}`, POST `…/qaror`, `…/uzaytirish` | 17 |
| `/admin/moliya`, GET `/admin/moliya/eksport.xlsx` | 18 |
| `/admin/sozlamalar` | escrow ulushlari, komissiya, lid matritsasi, kalkulyator formulasi |

**Webhook’lar** (CSRF’siz, imzo bilan): `POST /webhooks/payme`, `/webhooks/click/prepare`, `/webhooks/click/complete`, `/webhooks/installment/{provider}`, `/webhooks/telegram`.

**Dev**: `/ui` — komponentlar galereyasi (faqat `local`/`staging`).

## 6. Integratsiyalar (interfeys + adapter + fake)

| Interfeys | Adapterlar |
|---|---|
| `PaymentProvider` | `PaymeProvider`, `ClickProvider`, `FakePaymentProvider` (sandbox sahifasi bilan) |
| `InstallmentProvider` | `FakeInstallmentProvider` (3/6/12 oy) — bank aniq bo‘lgach |
| `SmsSender` | `EskizSmsSender`, `LogSmsSender` (kod logga) |
| `Geocoder` / xarita | Yandex Maps JS + Geocoder; `FakeGeocoder` |
| `TelegramNotifier` | Bot API kanal; `FakeTelegram` |
| `CuttingMapExporter` | `ICanStubExporter` (faqat log + “yuborildi” belgisi) |
| `PayoutProvider` | `FakePayoutProvider` (ochiq savol 11) |

Hamma kalitlar faqat `.env`da; `.env.example`da bo‘sh nomlar.

## 7. Bosqichlar

Har bosqich oxirida: `php artisan test` yashil, Pint/Larastan/ESLint/`vue-tsc` xatosiz, yangi ekranlar preview bilan 390/1440 px da yonma-yon solishtirilib farqlar ro‘yxati, alohida commit, qisqa hisobot va to‘xtash.

1. **Asos.** Laravel + Inertia/Vue/TS/Tailwind skeleti, docker-compose (pg, redis), tokenlar, komponentlar kutubxonasi (Button, Input, Select, Chip, Badge, Card, StageTimeline ×3, EscrowCard, MasterCard, OfferCard, MoneyText, EmptyState, Skeleton, ErrorState, BottomNav, SellerSidebar, AdminSidebar), `/ui`, i18n (3 til, almashtirgich), telefon + SMS (fake) auth, rollar, `Money`/format helperlari, seed (tumanlar, turlar, tariflar, preview’dagi ustalar va buyurtmalar).
2. **Xaridor: kashf qilish.** Bosh sahifa, kalkulyator (jonli eskiz, formula sozlamalardan), so‘rov yuborish (xarita, sana/slot, foto, SMS tasdiq).
3. **Sotuvchi: lidlar.** So‘rovlar lentasi, taklif formasi (lid yechish — ledger bilan), profil + tekshiruv hujjatlari, Telegram bildirishnomasi, so‘rov yopilish taymeri.
4. **Takliflar va buyurtma.** Solishtirish (Tavsiya/Arzonroq/Tezroq/Reyting), tanlash, buyurtma + 7 bosqich, holat mashinasi va to‘liq testlari, audit.
5. **Escrow va to‘lov.** Ledger + testlar, Payme/Click/muddatli sandbox, to‘lov oynasi (xato holati bilan), kuzatuv (mobil/desktop/nizo/yopilgan), bosqichni tasdiqlash va pul chiqarish, 72 soat eslatma, kechikish belgisi.
6. **Sotuvchi: ish jarayoni.** Kanban (bosqichni yopish: foto + dalolatnoma, ICan stub), Moliya (balans, escrowda, o‘tkazmalar, lidlar, tariflar, yechish).
7. **O‘lchovchi PWA.** Bugungi vazifalar va yo‘l, dalolatnoma (o‘lchamlar, devor sxemasi, 4 majburiy foto, canvas imzo), IndexedDB navbati, offline holat.
8. **Muloqot.** Chat (Reverb, foto, smeta PDF), baho va sharh, reyting hisoblanishi.
9. **Admin.** Tekshirish navbati (SLA), nizolar (qaror: to‘liq/qisman/chiqarish, asoslash ikki tomonga, uzaytirish), moliyaviy ko‘rinish + XLSX eksport, sozlamalar.
10. **Sayqal.** Barcha bo‘sh/yuklanayotgan/xato holatlari, tarjimalar, rate limit, fayl cheklovlari, audit, README (ishga tushirish, `.env`, sandbox kalitlari).

## 8. Dizayndagi topilgan nomuvofiqliklar

1. `Main.html` da “Ogohlantirish” rangi `#B07800`, `tokens.json` da `warning = #7A5000`. → **tokens** ishlatiladi (`#B07800` oq fonda 4.5:1 ga yetmaydi).
2. Kalkulyator formulasi 2400×2600×600, 3 eshik, LDSP uchun **7,9 – 9,4 mln** beradi; mobil kalkulyator, bosh sahifa va so‘rovlar lentasida **7,8 – 9,4** yozilgan. → Formula haqiqat manbai; seed’dagi `budget_low` formula bilan hisoblanadi.
3. Mobil kalkulyatorda “MDF +30%, Akril +65%”, formulada nisbat +32% / +68%. → Matn formuladan generatsiya qilinadi.
4. Moliya ekranida “to‘lovlar har kuni 18:00 da kartangizga” va “Kartaga yechish” tugmasi birga — avtomatik va qo‘lda yechish ikkalasi ham bor (ochiq savol 11).
5. Nizo misolida o‘rnatish bosqichida muzlatilgan summa 5 460 000 = shartnomaning 30% — bu avans summasiga teng, mantiqan esa escrowdagi summa bo‘lishi kerak. → Muzlatilgan = nizo paytida `escrow:order` balansi.

## 9. Ochiq savollar

1. **ICan** — API/fayl formati noma’lum. Hozircha `CuttingMapExporter` interfeysi + stub.
2. **Muddatli to‘lov** — qaysi hamkor bank (Uzum Nasiya, Alif, Anor…)? Taxmin: bank butun summani bir martada escrowga o‘tkazadi, bosqichlar baribir xaridor tasdig‘i bilan chiqariladi.
3. **Payme / Click** — merchant ID va sandbox kalitlari sizdan kerak (5-bosqichda). Protokol rasmiy hujjatdan tekshiriladi.
4. **Avans qachon ustaga o‘tadi?** Dizaynda — smeta tasdiqlangach. Shunday qilamanmi?
5. **Smeta narxi taklifdan farq qilsa** — ruxsatmi? Taxmin: ha, xaridor tasdiqlaydi, `total` yangilanadi, to‘lanmagan bosqichlar qayta hisoblanadi, to‘langan avans o‘zgarmaydi.
6. **Xaridor smetani rad etsa** — avans to‘liq qaytadimi yoki o‘lchash haqi ushlab qolinadimi?
7. **Nizo qaroridan keyin** — taxmin: to‘liq qaytarish → buyurtma bekor; qisman yoki chiqarish → buyurtma keyingi bosqichdan davom etadi (preview’dagi misol shunday).
8. **Qisman qaytarishda** ustaga tushgan qismdan komissiya olinadimi? Taxmin: ha.
9. **Lid qaytarish** — xaridor so‘rovni bekor qilsa yoki hech kimni tanlamasa, lid puli qaytadimi? Taxmin: yo‘q.
10. **Lid narx matritsasi** — aniq qiymatlar? Taxmin: byudjet < 7 mln → 20 000; 7–12 → 25 000; 12–18 → 35 000; ≥ 18 → 45 000 so‘m.
11. **Ustaga pul yechish** — qaysi kanal (Payme/Click payout, bank o‘tkazmasi)? Avtomatik kunlik 18:00 mi, qo‘lda mi, ikkalasimi? Hozircha qo‘lda: usta hisob raqamini kiritadi, admin tasdiqlaydi va pulni bank orqali o‘tkazib yopadi (`ManualPayoutProvider`).
12. **O‘lchovchi kim?** Preview’da bitta o‘lchovchi (Jasur Toshmatov) turli ustalar buyurtmalariga boradi va “Daromad 320 000” ko‘rsatiladi → platforma o‘lchovchilari. Kim tayinlaydi (admin, avtomatik)? Kim to‘laydi?
13. **O‘rnatuvchi** — alohida rol va ilova kerakmi yoki o‘rnatish dalillarini sotuvchi yuklaydimi? Qaror (2026-12-29): dalillarni sotuvchi yuklaydi, `installer` roli olib tashlandi.
14. **Fiskal cheklar** (yopilgan buyurtmada “Fiskal cheklar (3 ta)”) — OFD integratsiyasi kerakmi yoki provayder chekining havolasi yetarlimi?
15. **Yandex** Maps/Geocoder API kaliti, **Eskiz** login, **Telegram** bot tokeni — sizdan kerak (hozircha fake).
16. **Kalkulyator** faqat shkaf-kupe uchun chizilgan. Oshxona/yotoqxona/ofis uchun formula? Taxmin: oddiy “uzunlik metri × narx” formulasi, sozlamalarda.
17. **Tarjima** — kirill va rus matnlarini kim tekshiradi? Kirillni lotindan avtomatik transliteratsiya qilib, keyin tekshirishga beraman.
18. **Hosting** — server, S3 provayderi, domen; deploy profili (`/ship`) keyin.
19. **STIR tekshiruvi** (soliq.uz) — MVPda moderator qo‘lda belgilaydi.
