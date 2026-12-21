<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** FUNC-09: usta smeta bosqichida yangi narx taklif qiladi; xaridor qabul qilguncha shu yerda turadi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->unsignedBigInteger('proposed_total_tiyin')->nullable());
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('proposed_total_tiyin'));
    }
};
