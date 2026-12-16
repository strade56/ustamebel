<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('request_id')->constrained('requests');
            $t->foreignId('seller_id')->constrained();
            $t->unsignedBigInteger('price_tiyin');
            $t->unsignedSmallInteger('duration_days');
            $t->unsignedSmallInteger('warranty_months');
            $t->text('comment')->nullable();
            $t->json('portfolio_item_ids')->nullable();
            $t->string('status', 16)->default('sent'); // sent | selected | rejected | expired
            $t->timestamps();
            $t->unique(['request_id', 'seller_id']);
        });

        // Lid to‘lovi: taklif yuborilganda lid balansidan yechilgan summa (ledger bilan bog‘langan)
        Schema::create('leads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('offer_id')->unique()->constrained();
            $t->foreignId('seller_id')->constrained();
            $t->unsignedBigInteger('price_tiyin');
            $t->unsignedSmallInteger('discount_bps')->default(0);
            $t->foreignId('ledger_transaction_id')->constrained();
            $t->timestamps();
            $t->index(['seller_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
        Schema::dropIfExists('offers');
    }
};
