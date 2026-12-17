<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->json('work_days')->nullable(); // [1..7], 1 = dushanba
            $table->string('work_from', 5)->nullable();
            $table->string('work_to', 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sellers', fn (Blueprint $table) => $table->dropColumn(['work_days', 'work_from', 'work_to']));
    }
};
