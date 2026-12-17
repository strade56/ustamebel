<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->unsignedSmallInteger('lead_days_min')->nullable(); // buyurtmadan tayyor mebelgacha, kun
            $table->unsignedSmallInteger('lead_days_max')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sellers', fn (Blueprint $table) => $table->dropColumn(['lead_days_min', 'lead_days_max']));
    }
};
