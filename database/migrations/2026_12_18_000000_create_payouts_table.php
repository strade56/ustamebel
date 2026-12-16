<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $t) {
            $t->string('payout_card_brand', 16)->nullable(); // humo | uzcard
            $t->string('payout_card_last4', 4)->nullable();
        });

        // Ustaga yechish: so‘rov → ledger (balans → payouts:payable) → provayder (PayoutProvider) → paid/failed
        Schema::create('payouts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('seller_id')->constrained();
            $t->unsignedBigInteger('amount_tiyin');
            $t->string('card_last4', 4);
            $t->string('status', 12)->default('pending'); // pending | paid | failed
            $t->string('source', 8); // manual | auto
            $t->string('external_ref')->nullable();
            $t->string('error')->nullable();
            $t->timestamps();
            $t->index(['seller_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payouts');
        Schema::table('sellers', fn (Blueprint $t) => $t->dropColumn(['payout_card_brand', 'payout_card_last4']));
    }
};
