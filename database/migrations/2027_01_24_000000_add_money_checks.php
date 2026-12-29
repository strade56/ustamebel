<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Xato holat yoki noto‘g‘ri summa bazaga ham tushmaydi (ARCH-13). Yangi holat qo‘shilsa — shu ro‘yxatni ham yangi migratsiyada kengaytiring.
// shortcut: CHECK faqat PostgreSQL’da (SQLite uchun jadvalni qayta qurish kerak), SQLite faqat lokal ishlatiladi.
return new class extends Migration
{
    private const CHECKS = [
        'orders' => [
            'status' => "status IN ('awaiting_advance', 'measuring', 'estimate_approval', 'production', 'installation', 'acceptance', 'closed', 'disputed', 'cancelled')",
            'amount' => 'total_tiyin > 0 AND commission_bps BETWEEN 0 AND 10000',
        ],
        'order_stages' => [
            'status' => "status IN ('pending', 'active', 'awaiting_funding', 'awaiting_confirmation', 'confirmed', 'disputed')",
            'amount' => 'amount_tiyin >= 0',
        ],
        'payments' => ['status' => "status IN ('created', 'pending', 'paid', 'failed', 'cancelled')", 'amount' => 'amount_tiyin > 0'],
        'payouts' => ['status' => "status IN ('pending', 'paid', 'failed')", 'amount' => 'amount_tiyin > 0'],
        'refunds' => ['status' => "status IN ('pending', 'sending', 'refunded', 'failed')", 'amount' => 'amount_tiyin > 0'],
        'disputes' => ['status' => "status IN ('new', 'reviewing', 'resolved')", 'amount' => 'frozen_tiyin >= 0 AND refund_tiyin >= 0 AND release_tiyin >= 0'],
        'sellers' => ['status' => "status IN ('draft', 'pending', 'needs_info', 'verified', 'rejected', 'suspended')"],
    ];

    public function up(): void
    {
        // Buyurtmada bitta faol to‘lov (PaymentService::start qoidasi)
        DB::statement("CREATE UNIQUE INDEX payments_one_active_per_order ON payments (order_id) WHERE status IN ('created', 'pending')");
        if (DB::getDriverName() === 'pgsql') {
            foreach (self::CHECKS as $table => $checks) {
                foreach ($checks as $name => $sql) {
                    DB::statement("ALTER TABLE $table ADD CONSTRAINT {$table}_{$name}_check CHECK ($sql)");
                }
            }
        }
    }

    public function down(): void
    {
        DB::statement('DROP INDEX payments_one_active_per_order');
        if (DB::getDriverName() === 'pgsql') {
            foreach (self::CHECKS as $table => $checks) {
                foreach (array_keys($checks) as $name) {
                    DB::statement("ALTER TABLE $table DROP CONSTRAINT {$table}_{$name}_check");
                }
            }
        }
    }
};
