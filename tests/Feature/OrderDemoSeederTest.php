<?php

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\LedgerAccount;
use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\OrderDemoSeeder;
use Illuminate\Support\Facades\Storage;

it('seeds the tracking and kanban previews through the real services', function () {
    Storage::fake('local');
    $this->seed([DatabaseSeeder::class, OrderDemoSeeder::class]);
    $orders = Order::orderBy('id')->limit(3)->get();
    $ledger = app(Ledger::class);

    // Raqam = 24816 + id; PostgreSQL ketma-ketligi rollback’da qaytmaydi, shuning uchun id’dan hisoblaymiz
    expect($orders->pluck('status', 'number')->all())->toBe(['UM-'.(24816 + $orders[0]->id) => 'production', 'UM-'.(24816 + $orders[1]->id) => 'disputed', 'UM-'.(24816 + $orders[2]->id) => 'closed'])
        ->and($orders[0]->stage('production')->status)->toBe('awaiting_confirmation')
        ->and($ledger->balance(Ledger::escrow($orders[0]->id)))->toBe(Money::fromSom(4_300_000))
        ->and($ledger->balance(Ledger::escrow($orders[2]->id)))->toBe(0)
        ->and($orders[1]->disputes()->sole()->number)->toBe($dn = 'N-'.(1092 + $orders[1]->disputes()->sole()->id))
        ->and(LedgerAccount::firstWhere('code', Ledger::escrow($orders[1]->id))->frozen_at)->not->toBeNull();

    expect(Order::orderBy('id')->get()->slice(3)->pluck('status')->values()->all())->toBe(['measuring', 'measuring', 'estimate_approval', 'production', 'installation', 'acceptance']);

    $sum = fn (string $side) => (int) LedgerAccount::where('normal_side', $side)->sum('balance_tiyin');
    expect($sum('debit'))->toBe($sum('credit'));

    $this->actingAs(User::find($orders[0]->buyer_id))->get("/buyurtma/{$orders[0]->id}")->assertOk()
        ->assertInertia(fn ($p) => $p->where('order.actions.confirm', 'production')->has('order.stages.3.photos', 6));
    $this->actingAs(User::find($orders[1]->buyer_id))->get("/buyurtma/{$orders[1]->id}")->assertOk()
        ->assertInertia(fn ($p) => $p->where('order.dispute.number', $dn)->has('order.dispute.events', 2));
    $this->actingAs(User::find($orders[2]->buyer_id))->get("/buyurtma/{$orders[2]->id}")->assertOk()
        ->assertInertia(fn ($p) => $p->where('order.escrow.released', Money::fromSom(14_200_000))->where('order.durationDays', 14));
});
