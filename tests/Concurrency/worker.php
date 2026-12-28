<?php

// MoneyRacesTest uchun alohida jarayon: `php worker.php <amal> <argumentlar json>`. Muhit (DB_*, APP_ENV=testing) test jarayonidan meros.
use App\Domain\Offers\OfferService;
use App\Domain\Offers\SubscriptionService;
use App\Domain\Orders\EscrowService;
use App\Domain\Payouts\PayoutService;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Plan;
use App\Models\Seller;
use App\Models\ServiceRequest;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();
if (! $app->environment('testing')) {
    exit('faqat test muhitida');
}

[, $action, $json] = $argv;
$a = json_decode($json, true);
// Modellar qulfdan oldin o‘qiladi: haqiqiy parallel so‘rovlarda ham ikkalasi eski holatni ko‘rgan bo‘ladi
$run = match ($action) {
    'fund' => (function () use ($a) {
        $payment = Payment::findOrFail($a['payment']);

        return fn () => app(EscrowService::class)->fund($payment);
    })(),
    'cancelUnpaid' => (function () use ($a) {
        $order = Order::findOrFail($a['order']);

        return fn () => app(EscrowService::class)->cancelUnpaid($order);
    })(),
    'paymeCreate' => function () use ($a, $app) {
        config(['payments.payme.merchant_id' => 'm-test', 'payments.payme.key' => 'secret-key']);
        $body = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'CreateTransaction', 'params' => ['id' => $a['tx'], 'time' => now()->getTimestampMs(),
            'amount' => $a['amount'], 'account' => [config('payments.payme.account_field') => (string) $a['payment']]]];
        $response = $app->make(HttpKernel::class)->handle(Request::create('/webhooks/payme', 'POST', server: [
            'HTTP_AUTHORIZATION' => 'Basic '.base64_encode('Paycom:secret-key'), 'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($body)));
        $data = json_decode((string) $response->getContent(), true);
        if (! isset($data['result'])) {
            throw new RuntimeException('payme '.($data['error']['code'] ?? $response->getStatusCode()));
        }
    },
    'offer' => (function () use ($a) {
        [$seller, $request] = [Seller::findOrFail($a['seller']), ServiceRequest::findOrFail($a['request'])];

        return fn () => app(OfferService::class)->submit($seller, $request, ['price_tiyin' => 900_000_000, 'duration_days' => 20]);
    })(),
    'payout' => (function () use ($a) {
        $seller = Seller::findOrFail($a['seller']);

        return fn () => app(PayoutService::class)->request($seller);
    })(),
    'closePayout' => (function () use ($a) {
        $payout = Payout::findOrFail($a['payout']);

        return fn () => ($a['paid'] ? app(PayoutService::class)->settle($payout, 'test') : app(PayoutService::class)->revert($payout, 'test'))
            || throw new RuntimeException('allaqachon yopilgan');
    })(),
    'plan' => (function () use ($a) {
        [$seller, $plan] = [Seller::findOrFail($a['seller']), Plan::findOrFail($a['plan'])];

        return fn () => app(SubscriptionService::class)->change($seller, $plan);
    })(),
};

// Start chizig‘i: test jarayoni qulfni bo‘shatganda hamma birga boshlaydi
DB::select('select pg_advisory_lock_shared(?)', [$a['gate']]);
try {
    $run();
    echo 'ok';
} catch (Throwable $e) {
    echo class_basename($e).': '.$e->getMessage();
}
