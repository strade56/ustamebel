<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Usta lid hamyonini to‘ldirish: to‘lov buyurtmasiz (purpose=lead_topup), seller_id bilan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $t) {
            $t->foreignId('order_id')->nullable()->change();
            $t->foreignId('order_stage_id')->nullable()->change();
            $t->foreignId('seller_id')->nullable()->after('order_stage_id')->constrained()->restrictOnDelete();
            $t->string('purpose', 16)->default('order')->after('seller_id'); // order | lead_topup
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('seller_id');
            $t->dropColumn('purpose');
        });
    }
};
