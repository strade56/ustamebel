<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ARCH-15: eslatma "yuborildi" belgisi keshda emas, bazada (kesh tozalansa ham takror yuborilmaydi). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requests', fn (Blueprint $t) => $t->timestamp('expiry_reminded_at')->nullable());
        Schema::table('orders', fn (Blueprint $t) => $t->timestamp('review_reminded_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('requests', fn (Blueprint $t) => $t->dropColumn('expiry_reminded_at'));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('review_reminded_at'));
    }
};
