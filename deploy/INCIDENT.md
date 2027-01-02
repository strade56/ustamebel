# Hodisa rejasi va kirish ko‘rigi

`dc` — `docker compose -f deploy/docker-compose.prod.yml --env-file .env`. Mas’ul shaxs va zaxira shaxs telefonini bu ochiq repoda emas, jamoaning yopiq joyida saqlang.

## Hodisa bo‘lsa

1. **To‘xtating.** Pul yoki ma’lumot ketayotgan bo‘lsa: `dc exec app php artisan down` (sayt va to‘lov webhook’lari 503 qaytaradi) va `dc stop scheduler worker` (taymerlar va avtomatik to‘lovlar to‘xtaydi).
2. **Dalilni saqlang**, hech narsani o‘chirmang: `dc logs --no-color > hodisa.log`, so‘ng `dc exec backup sh /backup.sh`. Kim nima qilgani `audit_log` jadvalida, uni o‘zgartirib bo‘lmaydi.
3. **Kirishni yoping.** Xodim hisobi: `dc exec app php artisan user:revoke-role 998XXXXXXXXX <rol>`. Telefoni yoki 2FA yo‘qolgan bo‘lsa: `user:reset-2fa`. Xaridor yoki usta: admin paneldagi «Bloklash».
4. **Kalit tarqalgan bo‘lsa almashtiring**: Payme, Click, Eskiz, Telegram va Turnstile kalitlari o‘z kabinetida, keyin `.env` va `dc up -d`. `APP_KEY` almashsa, eskisini `APP_PREVIOUS_KEYS` ga yozing, aks holda shifrlangan manzil va hujjatlar o‘qilmaydi.
5. **Pulni tekshiring**: `dc exec app php artisan ledger:verify` va `payments:reconcile`. Farq bo‘lsa, Payme va Click kabineti bilan solishtiring, ledger’ni qo‘lda tuzatmang.
6. **Tiklang**: README’dagi «Orqaga qaytarish» yoki «Tiklash», keyin `dc up -d` va `dc exec app php artisan up`.
7. **Xabar bering.** Shaxsiy ma’lumot tarqalgan bo‘lsa, foydalanuvchilar va davlat organini xabardor qilish tartibi va muddatini yurist darhol aytadi.
8. **Yozib qo‘ying** (3 kun ichida): nima bo‘ldi, qachon sezildi, kimga ta’sir qildi, sababi, qayta bo‘lmasligi uchun nima qilindi.

## Oyiga bir marta: kirish ko‘rigi

- `dc exec app php artisan user:staff` — har qator hali ishlayotgan odammi, roli kerakmi, admin va moderatorda 2FA ulanganmi.
- Ortiqchasi: `user:revoke-role`. Xodim ketgan kuni ham shu buyruq beriladi.
- Server SSH kalitlari, GitHub, Payme, Click, Eskiz, domen va zaxira xotirasiga kim kira oladi.
- Zaxiradan tiklash sinovi (README, «Tiklash»).
