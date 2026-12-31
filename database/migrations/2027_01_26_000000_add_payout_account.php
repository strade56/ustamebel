<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// FUNC-03: ustaning bank hisob raqami (shifrlangan) va qo‘lda o‘tkaziladigan yechishlar
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', fn (Blueprint $t) => $t->text('payout_account')->nullable()); // {account, mfo, bank}
        Schema::table('payouts', function (Blueprint $t) {
            $t->text('destination')->nullable(); // so‘rov paytidagi rekvizit: usta keyin almashtirsa ham o‘zgarmaydi
            $t->timestamp('manual_at')->nullable(); // xodim bank orqali o‘tkazishi kerak
        });
    }

    public function down(): void
    {
        Schema::table('sellers', fn (Blueprint $t) => $t->dropColumn('payout_account'));
        Schema::table('payouts', fn (Blueprint $t) => $t->dropColumn(['destination', 'manual_at']));
    }
};
