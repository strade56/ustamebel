<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Usta e‘lon qilgan boshlang‘ich narx (tiyin); tasdiqlangan buyurtmalardagi haqiqiy narxlardan alohida
        Schema::table('seller_furniture_types', fn (Blueprint $table) => $table->unsignedBigInteger('from_price_tiyin')->nullable());
    }

    public function down(): void
    {
        Schema::table('seller_furniture_types', fn (Blueprint $table) => $table->dropColumn('from_price_tiyin'));
    }
};
