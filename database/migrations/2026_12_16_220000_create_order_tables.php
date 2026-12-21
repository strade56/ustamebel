<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Solishtirish jadvali (Takliflar-desktop): material, furnitura, o‘lchash narxi
        Schema::table('offers', function (Blueprint $table) {
            $table->string('material', 80)->nullable()->after('warranty_months');
            $table->string('hardware', 80)->nullable()->after('material');
            $table->unsignedBigInteger('measurement_fee_tiyin')->default(0)->after('hardware');
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 16)->nullable()->unique();
            $table->foreignId('request_id')->unique()->constrained('requests');
            $table->foreignId('offer_id')->unique()->constrained();
            $table->foreignId('buyer_id')->constrained('users');
            $table->foreignId('seller_id')->constrained();
            $table->foreignId('measurer_id')->nullable()->constrained('users');
            $table->unsignedBigInteger('total_tiyin');
            $table->unsignedSmallInteger('commission_bps'); // tanlash paytidagi tarifdan snapshot
            $table->json('split_bps'); // [avans, ishlab chiqarish, o‘rnatish] snapshot
            $table->string('status', 24)->index();
            $table->string('status_before_dispute', 24)->nullable();
            $table->timestamp('deadline_at')->nullable();
            $table->boolean('is_late')->default(false);
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('code', 16);
            $table->unsignedTinyInteger('position');
            $table->string('status', 24)->default('pending');
            $table->unsignedBigInteger('amount_tiyin')->nullable(); // faqat advance, production, installation
            $table->timestamp('funded_at')->nullable(); // bosqich puli escrowga tushdi (5-bosqich)
            $table->timestamp('due_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'code']);
        });

        Schema::create('stage_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_stage_id')->constrained()->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users');
            $table->string('kind', 16); // photo|act_pdf|video
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_evidence');
        Schema::dropIfExists('order_stages');
        Schema::dropIfExists('orders');
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn(['material', 'hardware', 'measurement_fee_tiyin']));
    }
};
