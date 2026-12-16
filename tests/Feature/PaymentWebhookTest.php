<?php

use App\Domain\Ledger\Ledger;
use App\Domain\Orders\OrderService;
use App\Domain\Payments\ClickGateway;
use App\Domain\Payments\Gateways;
use App\Domain\Payments\PaymeGateway;
use App\Domain\Payments\PaymentService;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProviderTransaction;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    config([
        'payments.payme.merchant_id' => 'm-test', 'payments.payme.key' => 'secret-key',
        'payments.click.service_id' => '777', 'payments.click.merchant_id' => '555', 'payments.click.secret_key' => 'click-secret',
    ]);
    $buyer = User::firstWhere('phone', '998934562108');
    $req = ServiceRequest::where('buyer_id', $buyer->id)->where('address', 'like', 'Chilonzor%')->where('status', 'open')->sole();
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

describe('Click SHOP API', function () {
    it('verifies the signature, amount and order', function () {
        $p = startPayment('click');
        expect(click('prepare', $p, ['sign_string' => 'bad'])['error'])->toBe(-1)
            ->and(click('prepare', $p, ['amount' => '1.00'])['error'])->toBe(-2)
            ->and(click('prepare', $p, ['action' => '1'])['error'])->toBe(-3)
            ->and(click('prepare', $p, ['merchant_trans_id' => '999'])['error'])->toBe(-5);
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
