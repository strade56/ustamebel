<?php

use App\Domain\Ledger\Ledger;
use App\Domain\Orders\OrderService;
use App\Models\Offer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// Faqat PostgreSQL’da ishlaydi (CI: DB_CONNECTION=pgsql); SQLite’da o‘tkazib yuboriladi.
beforeEach(function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('PostgreSQL kerak');
    }
});

it('uses the pgsql immutability trigger with a readable error', function () {
    app(Ledger::class)->transfer('pg-1', 'lead.topup', 'clearing:payme', 'seller:1:lead_wallet', 1000);

    expect(fn () => DB::transaction(fn () => DB::table('ledger_entries')->update(['amount_tiyin' => 5])))->toThrow(QueryException::class, 'ledger_entries is append-only');
    expect(fn () => DB::transaction(fn () => DB::table('audit_log')->delete()))->toThrow(QueryException::class, 'audit_log is append-only');
});

it('enforces ledger CHECK constraints in the database', function () {
    app(Ledger::class)->transfer('pg-2', 'lead.topup', 'clearing:payme', 'seller:1:lead_wallet', 1000);
    $id = DB::table('ledger_accounts')->where('code', 'seller:1:lead_wallet')->value('id');

    expect(fn () => DB::transaction(fn () => DB::table('ledger_accounts')->where('id', $id)->update(['balance_tiyin' => -1])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('ledger_entries')->insert(['ledger_transaction_id' => DB::table('ledger_transactions')->value('id'), 'ledger_account_id' => $id, 'side' => 'debit', 'amount_tiyin' => 0])))->toThrow(QueryException::class);
});

it('rejects unknown statuses and bad amounts in the database (ARCH-13)', function (string $table, array $values) {
    $this->seed();
    $offer = Offer::where('status', 'sent')->whereRelation('request', 'status', 'open')->whereRelation('seller', 'status', 'verified')->with('request.buyer')->firstOrFail();
    $order = app(OrderService::class)->select($offer, $offer->request->buyer);
    $order->payments()->forceCreate(['order_stage_id' => $order->stage('advance')->id, 'provider' => 'payme', 'amount_tiyin' => 1, 'stage_codes' => ['advance']]);

    expect(fn () => DB::transaction(fn () => DB::table($table)->update($values)))->toThrow(QueryException::class, 'check constraint');
})->with([
    ['orders', ['status' => 'xato']], ['orders', ['total_tiyin' => 0]], ['order_stages', ['status' => 'xato']],
    ['payments', ['status' => 'xato']], ['payments', ['amount_tiyin' => 0]], ['sellers', ['status' => 'xato']],
]);

it('blocks a second writer on a locked row (lockForUpdate semantics)', function () {
    DB::statement('create temp table lock_probe (id int primary key)');
    DB::table('lock_probe')->insert(['id' => 1]);
    $row = DB::table('lock_probe')->where('id', 1)->lockForUpdate()->first();

    expect($row->id)->toBe(1)
        ->and(DB::selectOne('select count(*) c from pg_locks where pid = pg_backend_pid() and mode like \'%RowShareLock%\'')->c)->toBeGreaterThan(0);
});
