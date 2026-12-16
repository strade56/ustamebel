<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Double-entry ledger (PLAN.md §3). Balans normal tomonga nisbatan saqlanadi va hech qachon manfiy emas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_accounts', function (Blueprint $t) {
            $t->id();
            $t->string('code', 64)->unique(); // seller:12:lead_wallet, escrow:order:5, clearing:payme …
            $t->string('normal_side', 6); // debit | credit
            $t->bigInteger('balance_tiyin')->default(0);
            $t->timestamp('frozen_at')->nullable();
            $t->timestamps();
        });

        Schema::create('ledger_transactions', function (Blueprint $t) {
            $t->id();
            $t->string('idempotency_key', 128)->unique();
            $t->string('type', 32); // lead.topup | lead.charge | stage.funded …
            $t->nullableMorphs('subject');
            $t->json('meta')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('ledger_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ledger_transaction_id')->constrained()->restrictOnDelete();
            $t->foreignId('ledger_account_id')->constrained()->restrictOnDelete();
            $t->string('side', 6); // debit | credit
            $t->bigInteger('amount_tiyin');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['ledger_account_id', 'id']);
        });

        // Bazadagi oxirgi himoya: servis xato qilsa ham balans manfiy bo‘lmaydi, summa musbat
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ledger_accounts ADD CONSTRAINT ledger_balance_nonnegative CHECK (balance_tiyin >= 0)');
            DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT ledger_amount_positive CHECK (amount_tiyin > 0)');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE TRIGGER ledger_balance_nonnegative BEFORE UPDATE ON ledger_accounts WHEN NEW.balance_tiyin < 0 BEGIN SELECT RAISE(ABORT, 'ledger_balance_nonnegative'); END");
            DB::statement("CREATE TRIGGER ledger_amount_positive BEFORE INSERT ON ledger_entries WHEN NEW.amount_tiyin <= 0 BEGIN SELECT RAISE(ABORT, 'ledger_amount_positive'); END");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('ledger_transactions');
        Schema::dropIfExists('ledger_accounts');
    }
};
