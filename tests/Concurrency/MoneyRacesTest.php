<?php

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\LedgerAccount;
use App\Domain\Ledger\LedgerTransaction;
use App\Domain\Orders\OrderService;
use App\Domain\Payments\PaymentService;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Plan;
use App\Models\ProviderTransaction;
use App\Models\Refund;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

// ARCH-09: pul poygalari alohida jarayonlarda, haqiqiy PostgreSQL qulflari bilan. SQLite’da parallel yozuv yo‘q.
const GATE = 740_009;

beforeEach(function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('PostgreSQL kerak');
    }
    $this->seed(DatabaseSeeder::class);
    $this->ledger = app(Ledger::class);
    $this->buyer = User::firstWhere('phone', '998934562108');
    $this->akmal = Seller::firstWhere('brand_name', 'Akmal Mebel');
});

/**
 * Har amal o‘z jarayonida, hammasi tayyor bo‘lgach boshlanadi. $hold berilsa, test shu qatorni qulflab turadi va amallarni
 * berilgan tartibda unga navbatga qo‘yadi: poyga tasodifga bog‘liq bo‘lmaydi.
 *
 * @param  list<array{0: string, 1: array<string, mixed>}>  $jobs
 * @return list<string> 'ok' yoki xato matni
 */
function race(array $jobs, ?Builder $hold = null): array
{
    $wait = function (string $sql, int $count, array $processes, int $seconds): bool {
        for ($end = microtime(true) + $seconds; microtime(true) < $end; usleep(20_000)) {
            if (DB::scalar("select count(*) from pg_locks where not granted and $sql") >= $count) {
                return true;
            }
            foreach ($processes as $p) {
                throw_if($p->isTerminated() && ! $p->isSuccessful(), RuntimeException::class, 'Jarayon yiqildi: '.$p->getOutput().$p->getErrorOutput());
            }
        }

        return false;
    };
    $open = fn (int $i) => DB::select('select pg_advisory_unlock(?)', [GATE + $i]);

    $processes = [];
    foreach ($jobs as $i => [$action, $args]) {
        DB::select('select pg_advisory_lock(?)', [GATE + $i]);
        $processes[$i] = new Process([PHP_BINARY, __DIR__.'/worker.php', $action, json_encode([...$args, 'gate' => GATE + $i])], base_path(), timeout: 90);
        $processes[$i]->start();
    }
    throw_unless($wait("locktype = 'advisory'", count($jobs), $processes, 60), RuntimeException::class, 'Jarayonlar 60 soniyada tayyor bo‘lmadi');

    if ($hold) {
        DB::transaction(function () use ($jobs, $hold, $open, $wait, $processes) {
            $hold->lockForUpdate()->firstOrFail();
            foreach (array_keys($jobs) as $i) {
                $open($i);
                $wait("locktype in ('transactionid', 'tuple')", $i + 1, $processes, 5);
            }
        });
    } else {
        array_map($open, array_keys($jobs));
    }

    return array_map(function (Process $p) {
        $p->wait();

        return trim($p->getOutput().$p->getErrorOutput());
    }, $processes);
}

function raceOrder(): Order
{
    $req = ServiceRequest::where('buyer_id', test()->buyer->id)->where('status', 'open')->get()->filter(fn (ServiceRequest $r) => str_starts_with($r->address, 'Chilonzor'))->sole();

    return app(OrderService::class)->select(Offer::where('request_id', $req->id)->where('seller_id', test()->akmal->id)->sole(), test()->buyer);
}

function racePayment(Order $order): Payment
{
    return app(PaymentService::class)->start($order, $order->stage('advance'), test()->buyer, 'payme');
}

afterEach(function () {
    if (DB::getDriverName() === 'pgsql') {
        $this->artisan('ledger:verify')->assertSuccessful(); // har poygadan keyin ledger butun
    }
});

it('credits escrow once when the same payment is confirmed twice at the same moment', function () {
    $order = raceOrder();
    $payment = racePayment($order);

    expect(race([['fund', ['payment' => $payment->id]], ['fund', ['payment' => $payment->id]]], Payment::whereKey($payment->id)))->toBe(['ok', 'ok'])
        ->and($this->ledger->balance(Ledger::escrow($order->id)))->toBe($payment->amount_tiyin)
        ->and($order->refresh()->status)->toBe('measuring');
});

it('never leaves money in the escrow of an order cancelled while the payment arrives', function (bool $cancelFirst) {
    $order = raceOrder();
    $payment = racePayment($order);
    $jobs = [['cancelUnpaid', ['order' => $order->id]], ['fund', ['payment' => $payment->id]]];

    expect(race($cancelFirst ? $jobs : array_reverse($jobs), Payment::whereKey($payment->id)))->toBe(['ok', 'ok']);

    $escrow = $this->ledger->balance(Ledger::escrow($order->id));
    $refunds = (int) Refund::where('order_id', $order->id)->sum('amount_tiyin');
    expect([$order->refresh()->status, $escrow, $refunds])
        ->toBe($cancelFirst ? ['cancelled', 0, $payment->amount_tiyin] : ['measuring', $payment->amount_tiyin, 0]);
})->with(['bekor qilish birinchi' => true, 'to‘lov birinchi' => false]);

it('opens only one Payme transaction for a payment', function () {
    $payment = racePayment(raceOrder());
    $create = fn (string $tx) => ['paymeCreate', ['tx' => $tx, 'payment' => $payment->id, 'amount' => $payment->amount_tiyin]];

    $results = race([$create('tx-a'), $create('tx-b')]);
    sort($results);

    expect($results)->toBe(['RuntimeException: payme -31008', 'ok'])->and(ProviderTransaction::where('payment_id', $payment->id)->count())->toBe(1);
});

it('accepts at most five offers and charges only their senders', function () {
    $sellers = Seller::with('user')->orderBy('id')->limit(ServiceRequest::MAX_OFFERS + 1)->get();
    $request = ServiceRequest::where('status', 'open')->firstOrFail()->replicate(['number'])->fill(['offers_count' => 0, 'status' => 'open', 'closes_at' => now()->addDay(), 'invited_seller_id' => null]);
    $request->save();
    expect($sellers)->toHaveCount(ServiceRequest::MAX_OFFERS + 1);
    foreach ($sellers as $s) {
        $s->forceFill(['status' => 'verified', 'verified_at' => now()])->save();
        $s->serviceAreas()->syncWithoutDetaching([$request->district_id]);
        $s->furnitureTypes()->syncWithoutDetaching([$request->furniture_type_id]);
        $this->ledger->transfer("race:topup:{$s->id}", 'lead.topup', Ledger::clearing('payme'), Ledger::leadWallet($s->id), 100_000_000);
    }

    $results = race($sellers->map(fn (Seller $s) => ['offer', ['seller' => $s->id, 'request' => $request->id]])->all());

    expect(array_count_values($results)['ok'] ?? 0)->toBe(ServiceRequest::MAX_OFFERS, implode(' | ', $results))
        ->and(Offer::where('request_id', $request->id)->count())->toBe(ServiceRequest::MAX_OFFERS)
        ->and(LedgerTransaction::where('idempotency_key', 'like', "lead:{$request->id}:%")->count())->toBe(ServiceRequest::MAX_OFFERS)
        ->and($request->refresh()->offers_count)->toBe(ServiceRequest::MAX_OFFERS)->and($request->status)->toBe('closed');
});

it('withdraws the balance once when two requests arrive together', function () {
    $this->akmal->forceFill(['payout_card_brand' => 'humo', 'payout_card_last4' => '4417', 'payout_enabled_at' => now()])->save();
    LedgerAccount::firstOrCreate(['code' => Ledger::PAYOUTS], ['normal_side' => 'credit']); // yangi hisob ochilishi poygani yashirib qo‘ymasin
    $this->ledger->transfer('race:balance', 'lead.topup', Ledger::clearing('payme'), Ledger::sellerBalance($this->akmal->id), 10_000_000);
    $balance = $this->ledger->balance(Ledger::sellerBalance($this->akmal->id));
    $paid = $this->ledger->balance(Ledger::PAYOUTS_PAID);

    $results = race(array_fill(0, 2, ['payout', ['seller' => $this->akmal->id]]), LedgerAccount::where('code', Ledger::sellerBalance($this->akmal->id)));

    expect(array_count_values($results)['ok'] ?? 0)->toBe(1, implode(' | ', $results))
        ->and(collect($results)->first(fn (string $r) => $r !== 'ok'))->toStartWith('ValidationException')
        ->and(Payout::where('seller_id', $this->akmal->id)->where('amount_tiyin', $balance)->count())->toBe(1)
        ->and($this->ledger->balance(Ledger::sellerBalance($this->akmal->id)))->toBe(0)
        ->and($this->ledger->balance(Ledger::PAYOUTS_PAID) - $paid)->toBe($balance);
});

it('closes an unknown payout either as paid or as returned, never both', function () {
    $wallet = Ledger::sellerBalance($this->akmal->id);
    $before = $this->ledger->balance($wallet);
    $this->ledger->transfer('race:balance', 'lead.topup', Ledger::clearing('payme'), $wallet, 10_000_000);
    $payout = Payout::forceCreate(['seller_id' => $this->akmal->id, 'amount_tiyin' => 10_000_000, 'card_last4' => '4417', 'source' => 'manual', 'status' => 'pending']);
    $this->ledger->transfer("payout:{$payout->id}:request", 'payout.request', $wallet, Ledger::PAYOUTS, 10_000_000, $payout);

    $results = race([['closePayout', ['payout' => $payout->id, 'paid' => true]], ['closePayout', ['payout' => $payout->id, 'paid' => false]]], Payout::whereKey($payout->id));

    expect(array_count_values($results)['ok'] ?? 0)->toBe(1, implode(' | ', $results))->and($this->ledger->balance(Ledger::PAYOUTS))->toBe(0)
        ->and($this->ledger->balance($wallet) - $before)->toBe($payout->refresh()->status === 'paid' ? 0 : 10_000_000);
});

it('charges a plan change once when the button is pressed twice', function () {
    $plan = Plan::where('code', 'standard')->firstOrFail();
    $wallet = Ledger::leadWallet($this->akmal->id);
    $this->ledger->transfer('race:topup', 'lead.topup', Ledger::clearing('payme'), $wallet, 1_000_000_000);
    $before = $this->ledger->balance($wallet);
    expect($this->akmal->plan()->id)->not->toBe($plan->id);

    expect(race(array_fill(0, 2, ['plan', ['seller' => $this->akmal->id, 'plan' => $plan->id]])))->toBe(['ok', 'ok'])
        ->and($before - $this->ledger->balance($wallet))->toBe((int) $plan->price_tiyin)
        ->and(Subscription::where('seller_id', $this->akmal->id)->where('status', 'active')->count())->toBe(1);
});
