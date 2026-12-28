<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->text('estimate_note')->nullable()); // ustaning smetaga izohi
        Schema::table('leads', fn (Blueprint $t) => $t->timestamp('refunded_at')->nullable());
        Schema::table('requests', fn (Blueprint $t) => $t->timestamp('offers_seen_at')->nullable()); // xaridor takliflarni oxirgi ko‘rgan payt
        // Eski so‘rovlarda ko‘rilgani noma’lum: ularning lidi ommaviy qaytarilib ketmasin
        DB::table('requests')->update(['offers_seen_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('estimate_note'));
        Schema::table('leads', fn (Blueprint $t) => $t->dropColumn('refunded_at'));
        Schema::table('requests', fn (Blueprint $t) => $t->dropColumn('offers_seen_at'));
    }
};
