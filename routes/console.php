<?php

use Illuminate\Support\Facades\Schedule;

// So‘rov 24 soatdan keyin yopiladi (PLAN §2, taymerlar)
Schedule::command('requests:close')->everyMinute()->withoutOverlapping();

// Buyurtma taymerlari: to‘lanmagan avans, 72 soat eslatma, kechikish, nizo eskalatsiyasi
Schedule::command('orders:tick')->everyFiveMinutes()->withoutOverlapping();

// Ustalarga kunlik avtomatik yechish (ochiq savol 11: ikkala usul ham bor)
Schedule::command('payouts:daily')->dailyAt('18:00')->withoutOverlapping();

// Eski SMS kodlar tozalanadi
Schedule::command('sms:prune')->daily()->withoutOverlapping();

// Xaridorga qaytarishlar: provayder xatosida so‘rov navbatda qoladi (RefundService::MAX_ATTEMPTS gacha)
Schedule::command('refunds:process')->hourly()->withoutOverlapping();

// Ledger yaxlitligi: nomuvofiqlikda Log::critical
Schedule::command('ledger:verify')->dailyAt('03:00')->withoutOverlapping();

// To‘lovlar muvofiqligi: yopilmay qolgan to‘lovlarni tiklash, ziddiyatlarni Log::critical ga yozish
Schedule::command('payments:reconcile')->everyTenMinutes()->withoutOverlapping();

// Pullik obuna: muddati tugaganda lid balansidan yangilanadi, mablag‘ yetmasa bepul tarifga tushadi (FUNC-18)
Schedule::command('subscriptions:renew')->dailyAt('04:00')->withoutOverlapping();
