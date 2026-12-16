<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kalkulyator natijasi: parametrlar va koeffitsientlar snapshot’i bilan (formula keyin o‘zgarsa ham tarix saqlanadi)
        Schema::create('price_estimates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('furniture_type_id')->constrained();
            $t->json('params');
            $t->unsignedBigInteger('low_tiyin');
            $t->unsignedBigInteger('high_tiyin');
            $t->unsignedInteger('formula_version');
            $t->timestamps();
        });

        // Xaridor so‘rovi (S-5512). Fotolar — medialibrary, "photos" kolleksiyasi (yopiq disk).
        Schema::create('requests', function (Blueprint $t) {
            $t->id();
            $t->string('number', 16)->nullable()->unique();
            $t->foreignId('buyer_id')->constrained('users');
            $t->foreignId('price_estimate_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('furniture_type_id')->constrained();
            $t->foreignId('district_id')->constrained();
            $t->string('address');
            $t->string('apartment', 20)->nullable();
            $t->string('floor', 40)->nullable();
            $t->decimal('lat', 9, 6)->nullable();
            $t->decimal('lng', 9, 6)->nullable();
            $t->unsignedBigInteger('budget_low_tiyin')->nullable();
            $t->unsignedBigInteger('budget_high_tiyin')->nullable();
            $t->date('preferred_date');
            $t->string('preferred_slot', 5); // 09-12 | 12-15 | 15-19
            $t->string('status', 16)->default('open'); // open | closed | cancelled | ordered
            $t->timestamp('closes_at');
            $t->unsignedSmallInteger('offers_count')->default(0);
            $t->timestamps();
            $t->index(['status', 'closes_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('requests');
        Schema::dropIfExists('price_estimates');
    }
};
