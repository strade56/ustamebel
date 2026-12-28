<?php

use App\Models\WebhookLog;
use Illuminate\Support\Facades\Schedule;

// withoutOverlapping(daqiqa): jarayon majburan o‘ldirilsa qulf shu vaqtdan keyin ochiladi (standart — 24 soat, ARCH-103)

// So‘rov 24 soatdan keyin yopiladi (PLAN §2, taymerlar)
Schedule::command('requests:close')->everyMinute()->withoutOverlapping(10);

// Buyurtma taymerlari: to‘lanmagan avans, 72 soat eslatma, kechikish, nizo eskalatsiyasi
Schedule::command('orders:tick')->everyFiveMinutes()->withoutOverlapping(10);

// Ustalarga kunlik avtomatik yechish (ochiq savol 11: ikkala usul ham bor)
Schedule::command('payouts:daily')->dailyAt('18:00')->withoutOverlapping(60);

// Eski SMS kodlar tozalanadi
Schedule::command('sms:prune')->daily()->withoutOverlapping(60);

// Provayder so‘rovlari jurnali: rad etilganlar 30 kun, qolganlari bir yil (SEC-104)
Schedule::command('model:prune', ['--model' => [WebhookLog::class]])->dailyAt('03:30')->withoutOverlapping(60);

// Xaridorga qaytarishlar: provayder xatosida so‘rov navbatda qoladi (RefundService::MAX_ATTEMPTS gacha)
Schedule::command('refunds:process')->hourly()->withoutOverlapping(60);

// Ledger yaxlitligi: nomuvofiqlikda Log::critical
Schedule::command('ledger:verify')->dailyAt('03:00')->withoutOverlapping(60);

// Navbat to‘xtasa xodimlarga xabar (ARCH-21)
Schedule::command('system:check')->everyFiveMinutes();

// To‘lovlar muvofiqligi: yopilmay qolgan to‘lovlarni tiklash, ziddiyatlarni Log::critical ga yozish
Schedule::command('payments:reconcile')->everyTenMinutes()->withoutOverlapping(10);

// Pullik obuna: muddati tugaganda lid balansidan yangilanadi, mablag‘ yetmasa bepul tarifga tushadi (FUNC-18)
Schedule::command('subscriptions:renew')->dailyAt('04:00')->withoutOverlapping(60);
