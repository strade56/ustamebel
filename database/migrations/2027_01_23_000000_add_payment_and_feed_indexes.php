<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Qolgan indekssiz tashqi kalitlar (ARCH-12): reconcile, qaytarish, ledger va usta lentasi so‘rovlari.
return new class extends Migration
{
    private const INDEXES = [
        'provider_transactions' => [['payment_id', 'state']],
        'refunds' => [['payment_id'], ['order_id']],
        'requests' => [['district_id', 'furniture_type_id', 'id']],
        'ledger_entries' => [['ledger_transaction_id']],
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
