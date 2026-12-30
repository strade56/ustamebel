<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('measurement_reports', function (Blueprint $t) {
            $t->unsignedBigInteger('fee_tiyin')->default(0); // topshirilgan paytdagi haq: sozlama keyin o‘zgarsa eski oylar o‘zgarmaydi
        });
    }

    public function down(): void
    {
        Schema::table('measurement_reports', fn (Blueprint $t) => $t->dropColumn('fee_tiyin'));
    }
};
