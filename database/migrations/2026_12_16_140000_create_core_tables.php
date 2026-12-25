<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 1-bosqich jadvallari: katalog, sotuvchilar, tariflar, SMS, sozlamalar, audit.
// Pul ustunlari — tiyinda (bigint).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 12)->index();
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('districts', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->json('name'); // {"uz": "...", "uz_Cyrl": "...", "ru": "..."}
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('furniture_types', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->json('name');
            $table->unsignedBigInteger('from_price_tiyin');
            $table->unsignedSmallInteger('days_min');
            $table->unsignedSmallInteger('days_max');
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // free | standard | pro
            $table->unsignedBigInteger('price_tiyin');
            $table->unsignedSmallInteger('commission_bps');
            $table->unsignedSmallInteger('lead_discount_bps');
            $table->unsignedSmallInteger('monthly_lead_quota')->nullable(); // null = cheksiz
        });

        Schema::create('sellers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('brand_name');
            $table->string('legal_type', 8); // yatt | mchj
            $table->string('stir', 16)->nullable();
            $table->string('workshop_address')->nullable();
            $table->decimal('workshop_lat', 9, 6)->nullable();
            $table->decimal('workshop_lng', 9, 6)->nullable();
            $table->foreignId('district_id')->nullable()->constrained();
            $table->unsignedSmallInteger('experience_since')->nullable();
            $table->unsignedSmallInteger('warranty_months')->default(12);
            $table->string('monthly_capacity', 32)->nullable();
            $table->string('status', 16)->default('draft')->index(); // draft|pending|needs_info|verified|rejected|suspended
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('payout_enabled_at')->nullable();
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);
            $table->unsignedInteger('orders_done')->default(0);
            $table->unsignedInteger('avg_response_minutes')->nullable();
            $table->string('avatar_color', 7)->nullable();
            $table->timestamps();
        });

        Schema::create('seller_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->string('type', 24); // passport|license|workshop_photo|bank_details
            $table->string('status', 16)->default('pending'); // pending|approved|rejected
            $table->json('data')->nullable(); // masalan, bank nomi va karta niqobi
            $table->foreignId('reviewer_id')->nullable()->constrained('users');
            $table->text('note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['seller_id', 'type']);
        });

        Schema::create('seller_service_areas', function (Blueprint $table) {
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('district_id')->constrained()->cascadeOnDelete();
            $table->primary(['seller_id', 'district_id']);
        });

        Schema::create('seller_furniture_types', function (Blueprint $table) {
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('furniture_type_id')->constrained()->cascadeOnDelete();
            $table->primary(['seller_id', 'furniture_type_id']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        Schema::create('portfolio_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->foreignId('furniture_type_id')->nullable()->constrained();
            $table->foreignId('district_id')->nullable()->constrained();
            $table->string('caption')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value');
            $table->timestamps();
        });

        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->nullableMorphs('subject');
            $table->string('event', 64)->index();
            $table->string('from', 32)->nullable();
            $table->string('to', 32)->nullable();
            $table->text('reason')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['audit_log', 'settings', 'portfolio_items', 'subscriptions', 'seller_furniture_types',
            'seller_service_areas', 'seller_documents', 'sellers', 'plans', 'furniture_types', 'districts', 'sms_codes'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
