<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// PostgreSQL FK ustunlarga o‘zi indeks qo‘ymaydi (ARCH-12): tez-tez filtrlanadigan ustunlar.
return new class extends Migration
{
    private const INDEXES = [
        'orders' => [['buyer_id'], ['seller_id']],
        'offers' => [['seller_id', 'status']],
        'payments' => [['order_id', 'status'], ['status']],
        'subscriptions' => [['seller_id', 'status']],
        'reviews' => [['seller_id']],
        'requests' => [['buyer_id', 'status']],
        'disputes' => [['order_id'], ['status']],
        'dispute_events' => [['dispute_id']],
        'stage_evidence' => [['order_stage_id']],
        'portfolio_items' => [['seller_id']],
        'price_estimates' => [['user_id']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $sets) {
            foreach ($sets as $cols) {
                Schema::table($table, fn (Blueprint $t) => $t->index($cols));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $sets) {
            foreach ($sets as $cols) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($cols));
            }
        }
    }
};
