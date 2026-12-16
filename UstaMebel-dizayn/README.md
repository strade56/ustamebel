# UstaMebel — UI dizayn paketi

Buyurtma asosidagi korpus mebel marketplace’i uchun 27 ta ekran dizayni. Ekranlarning tirik kanvasi Claude’dagi Design artefaktida.

## Papkalar

| Papka | Nima bor |
|---|---|
| `preview/` | Har bir ekran — brauzerda ochiladigan oddiy HTML. **`preview/index.html` dan boshlang.** |
| `source/` | Kanvasning asl fayllari (`*.dc.html` + `canvas.json`). Faqat ma’lumot uchun: ular Claude Design muharriri ichida ishlaydi. |
| `design-tokens/` | `tokens.json` (ranglar, shriftlar, o‘lchamlar, formatlar), `tokens.css` (CSS o‘zgaruvchilar), `tailwind.preset.js`. |
| `CLAUDE_CODE_PROMPT.md` | Shu dizayn asosida loyihani qurish uchun Claude Code’ga beriladigan prompt. |

## Ekranlar xaritasi

| № | Ekran | Rol | Fayl(lar) `preview/` ichida |
|---|---|---|---|
| — | Dizayn tizimi | — | `Main.html` |
| 1 | Bosh sahifa | Xaridor | `Bosh-mobil.html`, `Bosh-desktop.html` |
| 2 | Kalkulyator (shkaf-kupe) | Xaridor | `Kalkulyator-mobil.html`, `Kalkulyator-desktop.html` |
| 3 | So‘rov yuborish (xarita, sana, foto, SMS) | Xaridor | `Sorov-yuborish.html` |
| 4 | Takliflarni solishtirish | Xaridor | `Takliflar-mobil.html`, `Takliflar-desktop.html` |
| 5 | Buyurtma kuzatuvi | Xaridor | `Kuzatuv-mobil.html`, `Kuzatuv-desktop.html`, `Kuzatuv-nizo.html`, `Kuzatuv-yopilgan.html` |
| 6 | To‘lov (Payme, Click, muddatli) | Xaridor | `Tolov.html` |
| 7 | Chat | Xaridor | `Chat.html` |
| 8 | Baho va sharh | Xaridor | `Sharh.html` |
| 9 | So‘rovlar lentasi | Sotuvchi | `Sorovlar-mobil.html`, `Sorovlar-desktop.html` |
| 10 | Taklif berish formasi | Sotuvchi | `Taklif-forma.html` |
| 11 | Buyurtmalar — kanban | Sotuvchi | `Buyurtmalar-kanban.html` |
| 12 | Moliya | Sotuvchi | `Moliya.html` |
| 13 | Profil va portfolio | Sotuvchi | `Profil.html` |
| 14 | Bugungi vazifalar | O‘lchovchi | `Olchovchi-vazifalar.html` |
| 15 | O‘lchash dalolatnomasi | O‘lchovchi | `Olchash-dalolatnoma.html` |
| 16 | Sotuvchilarni tekshirish | Admin | `Admin-tekshirish.html` |
| 17 | Nizolar | Admin | `Admin-nizolar.html` |
| 18 | Moliyaviy ko‘rinish | Admin | `Admin-moliya.html` |
| — | Bo‘sh / yuklanmoqda / xato holatlari | Hammasi | `Holatlar.html` |

## Eslatmalar

- Mobil ekranlar 390 px, desktop sahifalar 1440 px kenglikda chizilgan. Desktop sahifalar moslashuvchan (responsive).
- Rasm o‘rinlari (portfolio, ish fotolari, hujjat skanlari) bej rangli bo‘sh bloklar bilan belgilangan.
- Kalkulyator previewda statik holatda (2400 × 2600 × 600, 3 eshik, LDSP). Narx formulasi `source/Kalkulyator-desktop.dc.html` ichidagi skriptda.
- Shriftlar Google Fonts’dan yuklanadi, shuning uchun internet kerak.
- Ilovadagi raqamlar namuna sifatida qo‘yilgan: escrow ulushlari 30/50/20, komissiya 5–7%, lid narxi 20–45 ming so‘m, tariflar 290 000 / 690 000 so‘m.
