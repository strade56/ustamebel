<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requests', function (Blueprint $table) {
            // Usta profilidan yuborilgan murojaat: so‘rov baribir hamma mos ustalarga ochiq, bu usta esa alohida xabar oladi
            $table->foreignId('invited_seller_id')->nullable()->constrained('sellers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invited_seller_id');
        });
    }
};
