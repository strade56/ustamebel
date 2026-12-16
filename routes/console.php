<?php

use Illuminate\Support\Facades\Schedule;

// So‘rov 24 soatdan keyin yopiladi (PLAN §2, taymerlar)
Schedule::command('requests:close')->everyMinute()->withoutOverlapping();

// Buyurtma taymerlari: to‘lanmagan avans, 72 soat eslatma, kechikish, nizo eskalatsiyasi
Schedule::command('orders:tick')->everyFiveMinutes()->withoutOverlapping();

// Ustalarga kunlik avtomatik yechish (ochiq savol 11: ikkala usul ham bor)
Schedule::command('payouts:daily')->dailyAt('18:00')->withoutOverlapping();
