<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Telegramga yuborilmaydigan bildirishnoma guruhlari (bo‘sh = hammasi yoqilgan)
        Schema::table('sellers', fn (Blueprint $table) => $table->json('notify_off')->nullable());
    }

    public function down(): void
    {
        Schema::table('sellers', fn (Blueprint $table) => $table->dropColumn('notify_off'));
    }
};
