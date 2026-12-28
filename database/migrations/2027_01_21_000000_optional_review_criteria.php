<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CRITERIA = ['quality', 'deadline', 'communication', 'cleanliness'];

    public function up(): void
    {
        // Faqat umumiy baho majburiy (UX-123)
        Schema::table('reviews', function (Blueprint $t) {
            foreach (self::CRITERIA as $c) {
                $t->unsignedTinyInteger($c)->nullable()->change();
            }
        });
        Schema::table('orders', fn (Blueprint $t) => $t->index(['measurer_id', 'status'])); // o‘lchovchi vazifalari (ARCH-111)
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropIndex(['measurer_id', 'status']));
        foreach (self::CRITERIA as $c) {
            DB::table('reviews')->whereNull($c)->update([$c => DB::raw('rating')]);
        }
        Schema::table('reviews', function (Blueprint $t) {
            foreach (self::CRITERIA as $c) {
                $t->unsignedTinyInteger($c)->nullable(false)->change();
            }
        });
    }
};
