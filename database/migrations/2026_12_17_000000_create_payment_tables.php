<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** To‘lovlar, provayder tranzaksiyalari va nizolar (PLAN §1 "Pul", "Nizo"). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->foreignId('order_stage_id')->constrained()->restrictOnDelete(); // muddatli to‘lovda — shu paytdagi bosqich
            $t->string('provider', 16); // payme | click | installment
            $t->bigInteger('amount_tiyin');
            $t->json('stage_codes'); // shu to‘lov qoplaydigan bosqichlar (muddatli: qolgan hammasi)
            $t->unsignedTinyInteger('months')->nullable(); // muddatli: 3 / 6 / 12
            $t->string('status', 12)->default('created'); // created | pending | paid | failed | cancelled | refunded
            $t->string('error_code', 16)->nullable();
            $t->string('error_note')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('failed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('provider_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->constrained()->restrictOnDelete();
            $t->string('provider', 16);
            $t->string('external_id', 64);
            $t->string('method', 32); // oxirgi chaqiruv: CreateTransaction, prepare, complete …
            $t->json('request_payload')->nullable();
            $t->json('response_payload')->nullable();
            $t->smallInteger('state')->default(1); // Payme: 1, 2, -1, -2; Click: 1 prepare, 2 complete, -1 bekor
            $t->unsignedBigInteger('provider_time')->nullable(); // Payme params.time (ms)
            $t->unsignedBigInteger('create_time')->nullable(); // ms (Payme)
            $t->unsignedBigInteger('perform_time')->nullable();
            $t->unsignedBigInteger('cancel_time')->nullable();
            $t->smallInteger('reason')->nullable();
            $t->timestamps();
            $t->unique(['provider', 'external_id']);
        });

        Schema::create('disputes', function (Blueprint $t) {
            $t->id();
            $t->string('number', 16)->nullable()->unique(); // N-1093
            $t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->foreignId('order_stage_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('opened_by')->constrained('users');
            $t->json('reasons');
            $t->text('description');
            $t->bigInteger('frozen_tiyin')->default(0);
            $t->string('status', 12)->default('new'); // new | reviewing | resolved
            $t->timestamp('deadline_at');
            $t->timestamp('escalated_at')->nullable();
            $t->string('resolution', 16)->nullable(); // full_refund | partial | release | withdrawn
            $t->bigInteger('refund_tiyin')->nullable();
            $t->bigInteger('release_tiyin')->nullable();
            $t->text('justification')->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users');
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
        });

        Schema::create('dispute_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('dispute_id')->constrained()->restrictOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->string('type', 16); // opened | seller_reply | evidence | moderator_note | extended | resolved | withdrawn
            $t->text('body')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispute_events');
        Schema::dropIfExists('disputes');
        Schema::dropIfExists('provider_transactions');
        Schema::dropIfExists('payments');
    }
};
