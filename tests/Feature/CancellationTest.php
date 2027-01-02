<?php

use App\Domain\Ledger\Ledger;
use App\Domain\Orders\DisputeService;
use App\Domain\Orders\EscrowService;
use App\Domain\Orders\MeasurementService;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\OrderTransitionException;
use App\Domain\Payments\PaymentService;
use App\Jobs\SendOrderNotification;
use App\Models\AuditLog;
use App\Models\MeasurementReport;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Refund;
use App\Models\Seller;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);
    $this->buyer = User::firstWhere('phone', '998934562108');
    $this->mod = User::firstWhere('phone', '998901112233');
    $this->seller = Seller::firstWhere('brand_name', 'Akmal Mebel');
    $this->offer = Offer::where('seller_id', $this->seller->id)->where('status', 'sent')
        ->whereHas('request', fn ($q) => $q->where('buyer_id', $this->buyer->id)->where('status', 'open'))->firstOrFail();
    $this->order = app(OrderService::class)->select($this->offer, $this->buyer);
    $this->request = $this->order->request;
    $this->escrow = app(EscrowService::class);
    $this->url = "/buyurtma/{$this->order->id}/bekor";
});

function cnPay(string $stage): void
{
    $o = test()->order->refresh();
    test()->escrow->fund(app(PaymentService::class)->start($o, $o->stage($stage), $o->buyer, 'payme'));
    test()->order->refresh();
}

function cnMeasure(int $width, ?string $at = null): array
{
    $o = test()->order->refresh();

    return app(MeasurementService::class)->submit($o, $o->measurer, [
        'width_mm' => $width, 'height_mm' => 2600, 'depth_mm' => 600, 'wall_skew_mm' => 0, 'socket_height_mm' => 300, 'plinth_mm' => 80,
        'signer_name' => 'QA_Imzo', 'signed_at' => $at ? now()->parse($at) : now(),
    ], ['general' => UploadedFile::fake()->image('a.jpg', 20, 20)], UploadedFile::fake()->image('s.png', 20, 20));
}

/** Ishlab chiqarish bosqichi: avans ustaga o‘tgan, ishlab chiqarish puli escrowda. */
function cnProduction(): void
{
    cnPay('advance');
    cnMeasure(2400);
    test()->escrow->sendEstimate(test()->order->refresh(), test()->seller->user, test()->order->total_tiyin);
    test()->escrow->approveEstimate(test()->order->refresh(), test()->buyer);
    cnPay('production');
    expect(test()->order->status)->toBe('production');
}

function cnEscrow(): int
{
    return app(Ledger::class)->balance(Ledger::escrow(test()->order->id));
}

it('lets the seller leave while measuring: full refund, other offers come back, a new order can be made (FUNC-11, FUNC-112)', function () {
    cnPay('advance');
    $advance = cnEscrow();
    $this->request->update(['preferred_date' => today()->subDays(3)]);

    $this->actingAs($this->seller->user)->post($this->url, ['reason' => 'Kasal bo‘lib qoldim'])->assertSessionHasNoErrors();

    expect($this->order->refresh()->status)->toBe('cancelled')->and(cnEscrow())->toBe(0)
        ->and((int) Refund::where('order_id', $this->order->id)->sum('amount_tiyin'))->toBe($advance)
        ->and($this->request->refresh()->status)->toBe('closed')
        ->and($this->offer->refresh()->status)->toBe('withdrawn')
        ->and($this->request->offers()->where('status', 'sent')->count())->toBe(3);

    $this->actingAs($this->buyer)->get("/buyurtma/{$this->order->id}")->assertInertia(fn ($p) => $p->where('order.offersUrl', "/sorov/{$this->request->id}/takliflar"));
    $this->get("/sorov/{$this->request->id}/takliflar")->assertOk()->assertInertia(fn ($p) => $p->has('offers', 3));

    $other = $this->request->offers()->where('status', 'sent')->first();
    $this->post("/takliflar/{$other->id}/tanlash", ['price' => $other->price_tiyin])->assertSessionHasNoErrors();
    $new = Order::where('request_id', $this->request->id)->where('status', 'awaiting_advance')->sole();
    expect($new->stage('measurement')->due_at->isFuture())->toBeTrue();
    $this->get("/sorov/{$this->request->id}/takliflar")->assertRedirect("/buyurtma/{$new->id}");
});

it('restores the same offer after a buyer cancel or an unpaid timeout', function () {
    $this->escrow->cancelUnpaid($this->order);
    expect($this->offer->refresh()->status)->toBe('sent')->and($this->request->refresh()->status)->toBe('closed');

    $this->order = app(OrderService::class)->select($this->offer, $this->buyer);
    $this->escrow->cancel($this->order, $this->buyer);
    expect($this->offer->refresh()->status)->toBe('sent');
});

it('needs both sides once the seller has been paid: escrow goes back, released money stays (FUNC-11)', function () {
    cnProduction();
    $escrow = cnEscrow();
    $balance = app(Ledger::class)->balance(Ledger::sellerBalance($this->seller->id));
    $seller = $this->seller->user;

    $this->actingAs($seller)->post($this->url, ['reason' => 'Material yo‘q'])->assertSessionHasErrors('order');
    $this->post("{$this->url}/taklif", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post("{$this->url}/taklif", ['reason' => 'Material yo‘q'])->assertSessionHasNoErrors();
    $this->post("{$this->url}/qabul")->assertSessionHasErrors('order'); // o‘z taklifini o‘zi tasdiqlay olmaydi
    expect($this->order->refresh()->status)->toBe('production');

    $this->actingAs(User::factory()->create()->assignRole('buyer'))->post("{$this->url}/qabul")->assertNotFound();
    $this->actingAs($this->mod)->post("{$this->url}/qabul")->assertSessionHasErrors('order');

    $this->actingAs($this->buyer)->get("/buyurtma/{$this->order->id}")->assertInertia(fn ($p) => $p
        ->where('order.cancel.request.mine', false)->where('order.cancel.request.reason', 'Material yo‘q')->where('order.cancel.refund', $escrow));
    $this->post("{$this->url}/qabul")->assertSessionHasNoErrors();

    expect($this->order->refresh()->status)->toBe('cancelled')->and($this->order->cancel_requested_by)->toBeNull()->and(cnEscrow())->toBe(0)
        ->and((int) Refund::where('order_id', $this->order->id)->sum('amount_tiyin'))->toBe($escrow)
        ->and(app(Ledger::class)->balance(Ledger::sellerBalance($this->seller->id)))->toBe($balance)
        ->and($this->request->refresh()->status)->toBe('ordered'); // o‘lchov va avans sarflangan: takliflar qaytmaydi
    $this->get("/sorov/{$this->request->id}/takliflar")->assertRedirect("/buyurtma/{$this->order->id}");
    $this->artisan('ledger:verify')->assertSuccessful();
});

it('drops a cancel proposal when declined, when the money changed, or when a dispute opens', function () {
    cnProduction();
    $seller = $this->seller->user;
    $this->escrow->proposeCancel($this->order, $this->buyer, 'Fikrimdan qaytdim');
    expect(fn () => $this->escrow->proposeCancel($this->order, $seller, 'Men ham'))->toThrow(OrderTransitionException::class);
    $this->escrow->declineCancel($this->order, $seller);
    expect($this->order->refresh()->cancel_requested_by)->toBeNull();

    $this->escrow->proposeCancel($this->order, $this->buyer, 'Fikrimdan qaytdim');
    $this->escrow->submit($this->order, $seller);
    $this->escrow->confirm($this->order, $this->order->stage('production'), $this->buyer); // pul ustaga o‘tdi
    expect(fn () => $this->escrow->acceptCancel($this->order, $seller))
        ->toThrow(fn (OrderTransitionException $e) => expect($e->key)->toBe('order.error.cancel_changed'));

    app(DisputeService::class)->open($this->order->refresh(), $this->buyer, ['quality'], 'Kelishmovchilik chiqdi');
    expect($this->order->refresh()->cancel_requested_by)->toBeNull();
    expect(fn () => $this->escrow->proposeCancel($this->order, $this->buyer, 'Fikrimdan qaytdim'))->toThrow(OrderTransitionException::class);
});

it('does not let a seller paid by a dispute decision walk away alone', function () {
    cnPay('advance');
    $d = app(DisputeService::class)->open($this->order, $this->buyer, ['quality'], 'Kelishmovchilik chiqdi');
    app(DisputeService::class)->resolve($d, $this->mod, 'release', null, 'Usta haq, davom eting');
    enforceRuling($d);
    expect($this->order->refresh()->status)->toBe('measuring')
        ->and(fn () => $this->escrow->cancel($this->order, $this->seller->user))->toThrow(OrderTransitionException::class)
        ->and(app(OrderStateMachine::class)->freeCancel($this->order, $this->buyer))->toBeTrue();
});

it('lets staff replace the measurer only while measuring (FUNC-13)', function () {
    $second = User::factory()->create(['name' => 'QA_Olchovchi'])->assignRole('measurer');
    $url = "/admin/buyurtmalar/{$this->order->id}/olchovchi";
    $this->actingAs($this->mod)->post($url, ['measurer_id' => $second->id])->assertSessionHasErrors('order');
    cnPay('advance');
    $first = $this->order->measurer;

    $this->actingAs($this->buyer)->post($url, ['measurer_id' => $second->id])->assertForbidden();
    $this->actingAs($this->mod)->post($url, ['measurer_id' => $this->buyer->id])->assertSessionHasErrors('order');
    $this->get("/admin/buyurtmalar/{$this->order->id}")->assertInertia(fn ($p) => $p->where('measurerId', $first->id)->has('measurers', User::role('measurer')->count()));
    $this->post($url, ['measurer_id' => $second->id])->assertSessionHasNoErrors();

    expect($this->order->refresh()->measurer_id)->toBe($second->id);
    $this->actingAs($first)->get("/olchovchi/buyurtma/{$this->order->id}/dalolatnoma")->assertNotFound();
    $this->actingAs($second)->get("/olchovchi/buyurtma/{$this->order->id}/dalolatnoma")->assertOk();
});

it('sends an order back for a new measurement and archives the old report (FUNC-13)', function () {
    cnPay('advance');
    [$old] = cnMeasure(2400, '-10 minutes');
    $day = today()->addDays(2);
    $url = "/admin/buyurtmalar/{$this->order->id}/qayta-olchash";
    $data = ['date' => $day->format('Y-m-d'), 'reason' => 'O‘lcham xato olingan'];

    $this->actingAs($this->seller->user)->post($url, $data)->assertForbidden();
    $this->actingAs($this->mod)->post($url, [...$data, 'date' => today()->subDay()->format('Y-m-d')])->assertSessionHasErrors('date');
    $this->post($url, $data)->assertSessionHasNoErrors();

    $o = $this->order->refresh();
    expect($o->status)->toBe('measuring')->and($o->stage('measurement')->status)->toBe('active')->and($o->stage('estimate')->status)->toBe('pending')
        ->and($o->request->preferred_date->isSameDay($day))->toBeTrue()->and($o->stage('measurement')->due_at->isSameDay($day))->toBeTrue()
        ->and(MeasurementReport::where('order_id', $o->id)->exists())->toBeFalse();

    // Eski dalolatnomaning kech kelgan nusxasi yangisi o‘rniga o‘tib ketmaydi
    [$again, $created] = cnMeasure(2400, (string) $old->signed_at);
    expect($created)->toBeFalse()->and($again->id)->toBe($old->id)->and($this->order->refresh()->status)->toBe('measuring');

    [$new, $created] = cnMeasure(2500);
    expect($created)->toBeTrue()->and($this->order->refresh()->status)->toBe('estimate_approval')
        ->and(MeasurementReport::sole()->width_mm)->toBe(2500)
        ->and(MeasurementReport::withoutGlobalScope('current')->count())->toBe(2);

    // Smeta tasdiqlangach avans ustada: qayta o‘lchab bo‘lmaydi
    $this->escrow->sendEstimate(test()->order->refresh(), test()->seller->user, test()->order->total_tiyin);
    $this->escrow->approveEstimate($this->order, $this->buyer);
    $this->post($url, $data)->assertSessionHasErrors('order');
});

it('tells staff once when an order waits an hour without a measurer (FUNC-13)', function () {
    User::role('measurer')->get()->each->removeRole('measurer');
    cnPay('advance');
    Queue::fake();
    $this->artisan('orders:tick');
    Queue::assertNotPushed(SendOrderNotification::class, fn ($j) => $j->key === 'measurer_missing');

    $this->travel(61)->minutes();
    $this->artisan('orders:tick');
    $this->artisan('orders:tick');
    Queue::assertPushed(SendOrderNotification::class, fn ($j) => $j->key === 'measurer_missing' && $j->userId === $this->mod->id);
    expect(AuditLog::where('event', 'order.measurer_missing')->count())->toBe(1);
});

it('opens the seller board with several orders and shows the cancel panel', function () {
    cnProduction();
    // Bir nechta qator bo‘lsa lazy loading xatosi chiqadi; bitta buyurtmada bilinmaydi
    $req = $this->request->replicate(['number'])->fill(['status' => 'open']);
    $req->save();
    $offer = $this->offer->replicate()->fill(['request_id' => $req->id, 'status' => 'sent']);
    $offer->save();
    $second = app(OrderService::class)->select($offer, $this->buyer);
    $this->escrow->fund(app(PaymentService::class)->start($second, $second->stage('advance'), $this->buyer, 'payme'));

    $this->actingAs($this->seller->user)->get("/usta/buyurtmalar?buyurtma={$this->order->id}")->assertOk()
        ->assertInertia(fn ($p) => $p->where('total', 2)->where('selected.cancel.free', false)->where('selected.cancel.request', null)->where('selected.dispute', true));
});
