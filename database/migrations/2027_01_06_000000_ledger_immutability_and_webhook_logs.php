<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ARCH-07: ledger/audit DB darajasida o‘zgarmas; ARCH-21: provayder callback tarixi (faqat qo‘shiladi).
return new class extends Migration
{
    private const IMMUTABLE = ['ledger_entries', 'ledger_transactions', 'audit_log', 'webhook_logs'];

    public function up(): void
    {
        Schema::table('ledger_transactions', function (Blueprint $t) {
            $t->string('payload_hash', 64)->nullable(); // type + qatorlar sha256: kalit bir xil, mazmun boshqa bo‘lsa — xato
        });

        Schema::create('webhook_logs', function (Blueprint $t) {
            $t->id();
            $t->string('provider', 16);
            $t->string('method', 32)->nullable();
            $t->json('request')->nullable();
            $t->json('response')->nullable();
            $t->string('status', 12); // ok | error | exception
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['provider', 'id']);
            $t->index(['status', 'id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared("CREATE OR REPLACE FUNCTION forbid_mutation() RETURNS trigger AS \$\$ BEGIN RAISE EXCEPTION '% is append-only', TG_TABLE_NAME; END; \$\$ LANGUAGE plpgsql");
            foreach (self::IMMUTABLE as $table) {
                DB::unprepared("CREATE TRIGGER {$table}_immutable BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION forbid_mutation()");
            }
        } elseif (DB::getDriverName() === 'sqlite') {
            foreach (self::IMMUTABLE as $table) {
                foreach (['UPDATE', 'DELETE'] as $op) {
                    DB::unprepared("CREATE TRIGGER {$table}_no_".strtolower($op)." BEFORE {$op} ON {$table} BEGIN SELECT RAISE(ABORT, '{$table} is append-only'); END");
                }
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (self::IMMUTABLE as $table) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$table}_immutable ON {$table}");
            }
            DB::unprepared('DROP FUNCTION IF EXISTS forbid_mutation()');
        } elseif (DB::getDriverName() === 'sqlite') {
            foreach (self::IMMUTABLE as $table) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_update");
                DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_delete");
            }
        }
        Schema::dropIfExists('webhook_logs');
        Schema::table('ledger_transactions', fn (Blueprint $t) => $t->dropColumn('payload_hash'));
    }
};
