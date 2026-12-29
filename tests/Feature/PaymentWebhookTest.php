<?php

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\LedgerException;
use App\Domain\Orders\EscrowService;
use App\Domain\Orders\OrderService;
use App\Domain\Payments\ClickGateway;
use App\Domain\Payments\Gateways;
use App\Domain\Payments\LeadTopupService;
use App\Domain\Payments\PaymeGateway;
use App\Domain\Payments\PaymentService;
use App\Domain\Refunds\ClickRefundProvider;
use App\Domain\Refunds\PaymeRefundProvider;
use App\Domain\Refunds\RefundFailed;
use App\Domain\Refunds\RefundNeedsManual;
use App\Domain\Refunds\RefundService;
use App\Domain\Users\UserNotifier;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProviderTransaction;
use App\Models\Refund;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\WebhookLog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    config([
        'payments.payme.merchant_id' => 'm-test', 'payments.payme.key' => 'secret-key',
        'payments.click.service_id' => '777', 'payments.click.merchant_id' => '555', 'payments.click.secret_key' => 'click-secret',
    ]);
    $buyer = User::firstWhere('phone', '998934562108');
    $req = ServiceRequest::where('buyer_id', $buyer->id)->where('status', 'open')->get()->filter(fn (ServiceRequest $r) => str_starts_with($r->address, 'Chilonzor'))->sole();
    $offer = Offer::where('request_id', $req->id)->where('seller_id', Seller::firstWhere('brand_name', 'Akmal Mebel')->id)->sole();
    $this->order = app(OrderService::class)->select($offer, $buyer);
    $this->buyer = $buyer;
});

function startPayment(string $provider): Payment
{
    return app(PaymentService::class)->start(test()->order, test()->order->stage('advance'), test()->buyer, $provider);
}

/** @param array<string, mixed> $params */
function payme(string $method, array $params, string $key = 'secret-key'): array
{
    return test()->postJson('/webhooks/payme', ['jsonrpc' => '2.0', 'id' => 7, 'method' => $method, 'params' => $params], [
        'Authorization' => 'Basic '.base64_encode("Paycom:$key"),
    ])->assertOk()->json();
}

/** @param array<string, mixed> $over */
function click(string $step, Payment $p, array $over = []): array
{
    $in = [
        'click_trans_id' => '9001', 'service_id' => '777', 'click_paydoc_id' => '42', 'merchant_trans_id' => (string) $p->id,
        'amount' => ClickGateway::decimal($p->amount_tiyin), 'action' => $step === 'prepare' ? '0' : '1',
        'error' => '0', 'error_note' => 'Success', 'sign_time' => '2026-12-17 10:00:00', ...$over,
    ];
    $sign = $in['click_trans_id'].$in['service_id'].'click-secret'.$in['merchant_trans_id']
        .($step === 'complete' ? ($in['merchant_prepare_id'] ?? '') : '').$in['amount'].$in['action'].$in['sign_time'];
    $in['sign_string'] ??= md5($sign);

    return test()->post("/webhooks/click/$step", $in)->assertOk()->json();
}

describe('Payme Merchant API', function () {
    it('rejects bad auth, bad JSON and unknown methods', function () {
        expect(payme('CheckPerformTransaction', [], 'wrong')['error']['code'])->toBe(-32504);
        expect(test()->call('POST', '/webhooks/payme', [], [], [], ['HTTP_AUTHORIZATION' => 'Basic '.base64_encode('Paycom:secret-key')], '{oops')->json('error.code'))->toBe(-32700);
        $r = payme('Foo', []);
        expect($r['error']['code'])->toBe(-32601)->and($r['error']['data'])->toBe('Foo')->and($r['error']['message'])->toHaveKeys(['ru', 'uz', 'en']);
    });

    it('checks the account and the amount in tiyin', function () {
        $p = startPayment('payme');
        expect(payme('CheckPerformTransaction', ['amount' => $p->amount_tiyin, 'account' => ['payment_id' => $p->id]])['result'])->toBe(['allow' => true])
            ->and(payme('CheckPerformTransaction', ['amount' => $p->amount_tiyin - 1, 'account' => ['payment_id' => $p->id]])['error']['code'])->toBe(-31001)
            ->and(payme('CheckPerformTransaction', ['amount' => 1, 'account' => ['payment_id' => 999]])['error'])->code->toBe(-31050)->data->toBe('payment_id');
    });

    it('creates, performs and reports a transaction idempotently', function () {
        $p = startPayment('payme');
        $create = ['id' => 'pm-1', 'time' => 1_700_000_000_000, 'amount' => $p->amount_tiyin, 'account' => ['payment_id' => $p->id]];

        $a = payme('CreateTransaction', $create)['result'];
        $b = payme('CreateTransaction', $create)['result'];
        expect($a['state'])->toBe(1)->and($b)->toBe($a);
        expect(payme('CreateTransaction', [...$create, 'id' => 'pm-2'])['error']['code'])->toBe(-31008); // bir martalik hisob

        $perform = payme('PerformTransaction', ['id' => 'pm-1'])['result'];
        expect($perform['state'])->toBe(2)
            ->and(payme('PerformTransaction', ['id' => 'pm-1'])['result'])->toBe($perform)
            ->and($p->refresh()->status)->toBe('paid')
            ->and($this->order->refresh()->status)->toBe('measuring')
            ->and(app(Ledger::class)->balance(Ledger::escrow($this->order->id)))->toBe($p->amount_tiyin);

        expect(payme('CancelTransaction', ['id' => 'pm-1', 'reason' => 5])['error']['code'])->toBe(-31007)
            ->and(payme('CheckTransaction', ['id' => 'pm-1'])['result'])->toMatchArray(['state' => 2, 'cancel_time' => 0, 'reason' => null])
            ->and(payme('CheckTransaction', ['id' => 'nope'])['error']['code'])->toBe(-31003);

        $st = payme('GetStatement', ['from' => 0, 'to' => PHP_INT_MAX])['result']['transactions'];
        expect($st)->toHaveCount(1)->and($st[0])->toMatchArray(['id' => 'pm-1', 'time' => 1_700_000_000_000, 'amount' => $p->amount_tiyin, 'state' => 2, 'account' => ['payment_id' => (string) $p->id]]);
        expect(ProviderTransaction::sole()->method)->toBe('CheckTransaction'); // oxirgi chaqiruv saqlanadi
    });

    it('lets Payme cancel a performed transaction only when a full refund is queued', function () {
        $p = startPayment('payme');
        payme('CreateTransaction', ['id' => 'pm-9', 'time' => 1, 'amount' => $p->amount_tiyin, 'account' => ['payment_id' => $p->id]]);
        payme('PerformTransaction', ['id' => 'pm-9']);
        $ledger = app(Ledger::class);
        $refundsBefore = $ledger->balance(Ledger::REFUNDS);

        expect(payme('CancelTransaction', ['id' => 'pm-9', 'reason' => 5])['error']['code'])->toBe(-31007);

        DB::transaction(fn () => app(EscrowService::class)->refundAll($this->order->refresh()));
        $refund = Refund::sole();
        expect((new RefundService($ledger, new PaymeRefundProvider, app(UserNotifier::class)))->processPending())->toBe(0) // Payme: kabinetda bajariladi, so‘rov pending
            ->and($refund->refresh()->status)->toBe('pending')->and($refund->attempts)->toBe(0)->and($refund->error)->not->toBeNull();

        $r = payme('CancelTransaction', ['id' => 'pm-9', 'reason' => 5])['result'];
        expect($r['state'])->toBe(-2)->and($r['cancel_time'])->toBeGreaterThan(0)
            ->and($refund->refresh()->status)->toBe('refunded')
            ->and($ledger->balance(Ledger::REFUNDS))->toBe($refundsBefore)
            ->and(payme('CancelTransaction', ['id' => 'pm-9', 'reason' => 5])['result']['state'])->toBe(-2)
            ->and(payme('CheckTransaction', ['id' => 'pm-9'])['result']['state'])->toBe(-2);
    });

    it('credits the lead wallet when a topup is paid through Payme', function () {
        $akmal = Seller::firstWhere('brand_name', 'Akmal Mebel');
        $p = app(LeadTopupService::class)->start($akmal, 200_000, 'payme');
        $before = app(Ledger::class)->balance(Ledger::leadWallet($akmal->id));

        expect(payme('CheckPerformTransaction', ['amount' => $p->amount_tiyin, 'account' => ['payment_id' => $p->id]])['result']['allow'])->toBeTrue();
        payme('CreateTransaction', ['id' => 'pm-t1', 'time' => 1, 'amount' => $p->amount_tiyin, 'account' => ['payment_id' => $p->id]]);
        expect(payme('PerformTransaction', ['id' => 'pm-t1'])['result']['state'])->toBe(2)
            ->and(payme('PerformTransaction', ['id' => 'pm-t1'])['result']['state'])->toBe(2)
            ->and(app(Ledger::class)->balance(Ledger::leadWallet($akmal->id)) - $before)->toBe($p->amount_tiyin)
            ->and(payme('CancelTransaction', ['id' => 'pm-t1', 'reason' => 5])['error']['code'])->toBe(-31007);
    });

    it('cancels a pending transaction and shows the failure to the buyer', function () {
        $p = startPayment('payme');
        payme('CreateTransaction', ['id' => 'pm-3', 'time' => 1, 'amount' => $p->amount_tiyin, 'account' => ['payment_id' => $p->id]]);
        $r = payme('CancelTransaction', ['id' => 'pm-3', 'reason' => 3])['result'];

        expect($r['state'])->toBe(-1)
            ->and($p->refresh())->status->toBe('failed')->error_code->toBe('P-3')
            ->and(payme('PerformTransaction', ['id' => 'pm-3'])['error']['code'])->toBe(-31008)
            ->and($this->order->refresh()->status)->toBe('awaiting_advance');
    });

    it('expires a transaction after 12 hours with reason 4', function () {
        $p = startPayment('payme');
        payme('CreateTransaction', ['id' => 'pm-4', 'time' => 1, 'amount' => $p->amount_tiyin, 'account' => ['payment_id' => $p->id]]);
        $this->travel(13)->hours();

        expect(payme('PerformTransaction', ['id' => 'pm-4'])['error']['code'])->toBe(-31008)
            ->and(ProviderTransaction::sole())->state->toBe(-1)->reason->toBe(4)
            ->and($p->refresh()->status)->toBe('failed');
    });

    it('builds the checkout link', function () {
        $p = startPayment('payme');
        $url = app(Gateways::class)->for('payme')->checkoutUrl($p, 'https://x.uz/buyurtma/1');

        expect(app(Gateways::class)->for('payme'))->toBeInstanceOf(PaymeGateway::class)
            ->and(base64_decode(substr($url, strlen('https://checkout.paycom.uz/'))))
            ->toBe("m=m-test;ac.payment_id={$p->id};a={$p->amount_tiyin};c=https://x.uz/buyurtma/1;l=uz");
    });
});

it('shows the payment as being checked after the return until the webhook decides', function () {
    $p = startPayment('payme');
    $back = "/buyurtma/{$this->order->id}/tolov-natija/{$p->id}";
    $page = "/buyurtma/{$this->order->id}?tolov={$p->id}";
    $this->actingAs($this->buyer);
    $paying = fn (string $url) => $this->get($url)->assertOk()->viewData('page')['props']['paying'];

    $this->get($back)->assertRedirect($page);
    expect($paying($page))->toBeTrue()->and($paying("/buyurtma/{$this->order->id}"))->toBeFalse()->and($paying("/buyurtma/{$this->order->id}?tolov=999999"))->toBeFalse();

    app(PaymentService::class)->fail($p, 'P-51', 'x');
    expect($paying($page))->toBeFalse();
    $this->get($back)->assertRedirect("/buyurtma/{$this->order->id}/tolov/advance");

    app(EscrowService::class)->fund($paid = startPayment('payme'));
    expect($paying("/buyurtma/{$this->order->id}?tolov={$paid->id}"))->toBeFalse();

    $this->actingAs(User::firstWhere('phone', '998901234567'))->get($back)->assertNotFound();
});

describe('Click SHOP API', function () {
    it('verifies the signature, amount and order', function () {
        $p = startPayment('click');
        expect(click('prepare', $p, ['sign_string' => 'bad'])['error'])->toBe(-1)
            ->and(click('prepare', $p, ['amount' => '1.00'])['error'])->toBe(-2)
            ->and(click('prepare', $p, ['action' => '1'])['error'])->toBe(-3)
            ->and(click('prepare', $p, ['merchant_trans_id' => '999'])['error'])->toBe(-5)
            ->and(click('prepare', $p, ['merchant_trans_id' => 'abc'])['error'])->toBe(-5)
            ->and(click('prepare', $p, ['merchant_trans_id' => '1e3'])['error'])->toBe(-5);
    });

    it('does not store an unsigned body in full (SEC-104)', function () {
        $p = startPayment('click');
        click('prepare', $p, ['sign_string' => 'bad', 'error_note' => str_repeat('x', 5000), 'junk' => str_repeat('y', 5000)]);
        $log = WebhookLog::latest('id')->first();
        expect($log->request)->not->toHaveKey('junk')->and(strlen($log->request['error_note']))->toBe(64)
            ->and($log->request['merchant_trans_id'])->toBe((string) $p->id);
    });

    it('prepares and completes a payment once', function () {
        $p = startPayment('click');
        $prep = click('prepare', $p);
        expect($prep['error'])->toBe(0)->and($prep['merchant_prepare_id'])->toBeInt();

        $done = click('complete', $p, ['merchant_prepare_id' => (string) $prep['merchant_prepare_id']]);
        expect($done)->toMatchArray(['error' => 0, 'merchant_confirm_id' => $prep['merchant_prepare_id']])
            ->and($p->refresh()->status)->toBe('paid')
            ->and($this->order->refresh()->status)->toBe('measuring');
        expect(click('complete', $p, ['merchant_prepare_id' => (string) $prep['merchant_prepare_id']])['error'])->toBe(-4);
        expect(click('complete', $p, ['merchant_prepare_id' => '999'])['error'])->toBe(-6);
    });

    it('cancels when Click reports an error on complete', function () {
        $p = startPayment('click');
        $prep = click('prepare', $p);
        $r = click('complete', $p, ['merchant_prepare_id' => (string) $prep['merchant_prepare_id'], 'error' => '-5017', 'error_note' => 'Insufficient funds']);

        expect($r['error'])->toBe(-9)
            ->and($p->refresh())->status->toBe('failed')->error_code->toBe('C-5017')
            ->and(Order::find($this->order->id)->status)->toBe('awaiting_advance');
    });

    it('converts amounts without floats', function () {
        expect(ClickGateway::decimal(258_000_000))->toBe('2580000.00')
            ->and(ClickGateway::decimal(5))->toBe('0.05')
            ->and(ClickGateway::tiyin('2580000.00'))->toBe(258_000_000)
            ->and(ClickGateway::tiyin('2580000.5'))->toBe(258_000_050)
            ->and(ClickGateway::tiyin('2580000'))->toBe(258_000_000)
            ->and(ClickGateway::tiyin('1e5'))->toBeNull();
    });
});

describe('Click refund adapter', function () {
    function clickRefund(): Refund
    {
        $p = startPayment('click');
        $prep = click('prepare', $p);
        click('complete', $p, ['merchant_prepare_id' => (string) $prep['merchant_prepare_id']]);
        DB::transaction(fn () => app(EscrowService::class)->refundAll(test()->order->refresh()));

        return Refund::sole()->load('payment');
    }

    beforeEach(fn () => config(['payments.click.merchant_user_id' => '321', 'payments.click.refund_enabled' => true]));

    it('calls DELETE with the signed Auth header and marks the refund paid', function () {
        Http::fake(['api.click.uz/*' => Http::response(['error_code' => 0, 'error_note' => 'Success', 'payment_id' => 42])]);
        $refund = clickRefund();
        $service = new RefundService(app(Ledger::class), new ClickRefundProvider, app(UserNotifier::class));

        expect($service->processPending())->toBe(1)->and($refund->refresh()->status)->toBe('refunded')->and($refund->external_ref)->toBe('click-42');
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/payment/reversal/777/42')
            && preg_match('/^321:[0-9a-f]{40}:\d{10}$/', $r->header('Auth')[0]) === 1);
    });

    it('does not retry an uncertain result and refuses partial or disabled reversals', function () {
        Http::fake(['api.click.uz/*' => Http::response('oops', 502)]);
        $refund = clickRefund();
        $service = new RefundService(app(Ledger::class), new ClickRefundProvider, app(UserNotifier::class));

        expect($service->processPending())->toBe(0)->and($refund->refresh()->status)->toBe('failed')->and($refund->attempts)->toBe(1);
        Http::assertSentCount(1);

        config(['payments.click.refund_enabled' => false]);
        $refund->forceFill(['status' => 'pending'])->save();
        expect(fn () => (new ClickRefundProvider)->refund($refund))->toThrow(RefundFailed::class)
            ->and(fn () => (new ClickRefundProvider)->refund($refund))->not->toThrow(RefundNeedsManual::class);
    });

    it('declines a definite Click rejection after counting the attempt', function () {
        Http::fake(['api.click.uz/*' => Http::response(['error_code' => -8, 'error_note' => 'denied'])]);
        $refund = clickRefund();
        $service = new RefundService(app(Ledger::class), new ClickRefundProvider, app(UserNotifier::class));

        expect($service->processPending())->toBe(0)->and($refund->refresh()->status)->toBe('pending')->and($refund->attempts)->toBe(1)->and($refund->error)->toContain('-8');
    });
});

describe('Webhook ishonchliligi va ledger himoyasi', function () {
    it('answers -32400 (HTTP 200) and logs when processing throws unexpectedly', function () {
        $p = startPayment('payme');
        $this->mock(EscrowService::class, fn ($m) => $m->shouldReceive('fund')->andThrow(new RuntimeException('boom')));
        $acct = ['account' => [config('payments.payme.account_field') => (string) $p->id], 'amount' => $p->amount_tiyin];
        $tx = payme('CreateTransaction', ['id' => 'tx-boom', 'time' => now()->getTimestampMs(), ...$acct])['result']['transaction'] ?? null;
        expect($tx)->not->toBeNull();

        $r = payme('PerformTransaction', ['id' => 'tx-boom']);

        expect($r['error']['code'])->toBe(-32400)
            ->and(WebhookLog::where('provider', 'payme')->where('status', 'exception')->count())->toBe(1)
            ->and(WebhookLog::where('provider', 'payme')->where('status', 'ok')->count())->toBeGreaterThanOrEqual(1);
    });

    it('rejects an idempotency key reused with different content', function () {
        $ledger = app(Ledger::class);
        $ledger->transfer('k-same', 'lead.topup', 'clearing:payme', 'seller:1:lead_wallet', 1000);
        expect($ledger->transfer('k-same', 'lead.topup', 'clearing:payme', 'seller:1:lead_wallet', 1000)->idempotency_key)->toBe('k-same');
        expect(fn () => $ledger->transfer('k-same', 'lead.topup', 'clearing:payme', 'seller:1:lead_wallet', 2000))
            ->toThrow(LedgerException::class);
    });

    it('forbids updating or deleting ledger and audit rows at the database level', function () {
        app(Ledger::class)->transfer('k-imm', 'lead.topup', 'clearing:payme', 'seller:1:lead_wallet', 1000);
        expect(fn () => DB::table('ledger_entries')->update(['amount_tiyin' => 1]))->toThrow(QueryException::class);
        expect(fn () => DB::table('ledger_transactions')->delete())->toThrow(QueryException::class);
        expect(fn () => DB::table('audit_log')->update(['event' => 'x']))->toThrow(QueryException::class);
    });

    it('prunes only outdated webhook logs and never allows editing them', function () {
        $log = fn (string $status, int $days) => DB::table('webhook_logs')->insertGetId(['provider' => 'click', 'status' => $status, 'created_at' => now()->subDays($days)]);
        [, $error, , $ok] = [$log('error', 31), $log('error', 20), $log('ok', 366), $log('ok', 200)];

        $this->artisan('model:prune', ['--model' => [WebhookLog::class]])->assertSuccessful();

        expect(WebhookLog::orderBy('id')->pluck('id')->all())->toBe([$error, $ok]);
        // savepoint: PostgreSQL’da xatodan keyin test tranzaksiyasi davom etsin
        expect(fn () => DB::transaction(fn () => DB::table('webhook_logs')->where('id', $error)->delete()))->toThrow(QueryException::class, 'append-only');
        expect(fn () => DB::transaction(fn () => DB::table('webhook_logs')->where('id', $ok)->delete()))->toThrow(QueryException::class, 'append-only');
        expect(fn () => DB::transaction(fn () => DB::table('webhook_logs')->update(['status' => 'ok'])))->toThrow(QueryException::class, 'append-only');
    });

    it('ledger:verify passes on a clean ledger and fails when a balance drifts', function () {
        $this->artisan('ledger:verify')->assertSuccessful();
        DB::table('ledger_accounts')->where('code', DB::table('ledger_accounts')->value('code'))->update(['balance_tiyin' => DB::raw('balance_tiyin + 5')]);
        $this->artisan('ledger:verify')->assertFailed();
    });
});

describe('payments:reconcile', function () {
    it('funds a payment the provider already performed but that stayed open, and is idempotent', function () {
        $p = startPayment('payme');
        $p->transactions()->create(['provider' => 'payme', 'external_id' => 'tx-rec', 'method' => 'PerformTransaction', 'state' => 2]);
        $before = app(Ledger::class)->balance(Ledger::escrow($this->order->id));

        $this->artisan('payments:reconcile')->assertSuccessful();
        expect($p->refresh()->status)->toBe('paid')
            ->and(app(Ledger::class)->balance(Ledger::escrow($this->order->id)) - $before)->toBe($p->amount_tiyin);

        $this->artisan('payments:reconcile')->assertSuccessful();
        expect(app(Ledger::class)->balance(Ledger::escrow($this->order->id)) - $before)->toBe($p->amount_tiyin);
    });

    it('flags a paid payment that never reached the ledger', function () {
        $p = startPayment('payme');
        $this->artisan('payments:reconcile')->assertSuccessful();
        $p->forceFill(['status' => 'paid'])->save();
        $this->artisan('payments:reconcile')->assertFailed();
    });

    it('flags money left in the escrow of a finished order (ARCH-26)', function () {
        $this->artisan('payments:reconcile')->assertSuccessful();
        $id = Order::where('status', 'closed')->value('id') ?? $this->order->id;
        DB::table('orders')->where('id', $id)->update(['status' => 'closed']);
        app(Ledger::class)->transfer('t:stuck', 'test', Ledger::clearing('payme'), Ledger::escrow($id), 100);
        $this->artisan('payments:reconcile')->assertFailed();
    });

    it('flags money received on a cancelled payment, and cancels stale untouched ones', function () {
        $paid = startPayment('payme');
        $paid->transactions()->create(['provider' => 'payme', 'external_id' => 'tx-bad', 'method' => 'PerformTransaction', 'state' => 2]);
        $paid->forceFill(['status' => 'cancelled'])->save();
        $this->artisan('payments:reconcile')->assertFailed();

        $paid->transactions()->delete();
        $stale = startPayment('click');
        $stale->forceFill(['created_at' => now()->subHours(49)])->saveQuietly();
        $this->artisan('payments:reconcile')->assertSuccessful();
        expect($stale->refresh()->status)->toBe('cancelled');
    });
});

it('rejects webhooks from IPs outside the configured allowlist (SEC-17)', function () {
    config(['payments.payme.allowed_ips' => '203.0.113.0/24', 'payments.click.allowed_ips' => '203.0.113.7']);

    $this->postJson('/webhooks/payme', [])->assertForbidden();
    $this->post('/webhooks/click/prepare', [])->assertForbidden();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->postJson('/webhooks/payme', [])->assertOk(); // ruxsat etilgan IP: Payme xatosi (200 + JSON-RPC)
});

it('refuses to delete an order that has payments (ARCH-13: restrictOnDelete)', function () {
    $payment = startPayment('payme');

    expect(fn () => DB::transaction(fn () => DB::table('orders')->where('id', $payment->order_id)->delete()))->toThrow(QueryException::class)
        ->and(Payment::whereKey($payment->id)->exists())->toBeTrue();
});
