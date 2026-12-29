<?php

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\LedgerAccount;
use App\Domain\Orders\EscrowService;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Payments\PaymentService;
use App\Domain\Payouts\PayoutFailed;
use App\Domain\Payouts\PayoutProvider;
use App\Domain\Payouts\PayoutService;
use App\Models\AuditLog;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Payout;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Money;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);
    $this->buyer = User::firstWhere('phone', '998934562108');
    $this->akmal = Seller::firstWhere('brand_name', 'Akmal Mebel');
    $req = ServiceRequest::where('buyer_id', $this->buyer->id)->where('status', 'open')->get()->filter(fn (ServiceRequest $r) => str_starts_with($r->address, 'Chilonzor'))->sole();
    $this->order = app(OrderService::class)->select(Offer::where('request_id', $req->id)->where('seller_id', $this->akmal->id)->sole(), $this->buyer);
    $this->escrow = app(EscrowService::class);
    $this->ledger = app(Ledger::class);
});

/** Buyurtmani berilgan holatgacha olib boradi (haqiqiy servislar orqali). */
function swAdvance(Order $order, string $to): Order
{
    $pay = function (string $code) use ($order) {
        $order->refresh();
        $p = app(PaymentService::class)->start($order, $order->stage($code), $order->buyer, 'payme');
        app(EscrowService::class)->fund($p);
    };
    $seller = $order->seller->user;
    $pay('advance');
    if ($to === 'measuring') {
        return $order->refresh();
    }
    app(OrderStateMachine::class)->transition($order->refresh(), 'estimate_approval', $order->measurer);
    app(EscrowService::class)->approveEstimate($order->refresh(), $order->buyer);
    $pay('production');
    if ($to === 'production') {
        return $order->refresh();
    }
    $stage = $order->stage('production');
    $stage->evidence()->create(['uploaded_by' => $seller->id, 'kind' => 'photo']);
    app(EscrowService::class)->submit($order->refresh(), $seller);
    app(EscrowService::class)->confirm($order->refresh(), $stage->refresh(), $order->buyer);
    $pay('installation');

    return $order->refresh();
}

function swForm(int $photos = 3, bool $act = true): array
{
    return [
        'photos' => array_map(fn ($i) => UploadedFile::fake()->image("p$i.jpg", 200, 200), range(1, $photos)),
        'act' => $act ? UploadedFile::fake()->create('act.pdf', 120, 'application/pdf') : null,
        'note' => 'Korpus yig‘ildi',
    ];
}

it('lists the seller orders on the kanban and keeps other sellers out', function () {
    swAdvance($this->order, 'production');

    $this->actingAs(User::find($this->akmal->user_id))->get('/usta/buyurtmalar')->assertOk()
        ->assertInertia(fn ($p) => $p->component('Seller/Orders')->where('total', 1)->where('escrowTotal', Money::fromSom(4_300_000))
            ->where('columns.2.key', 'production')->has('columns.2.items', 1)->where('selected.number', $this->order->number)
            ->where('selected.canSubmit', true)->where('selected.payout', Money::fromSom(4_085_000)));

    $other = Seller::firstWhere('brand_name', 'Sardor Wood');
    $this->actingAs(User::find($other->user_id))->get('/usta/buyurtmalar')->assertInertia(fn ($p) => $p->where('total', 0)->where('selected', null));
    $this->actingAs(User::find($other->user_id))->post("/usta/buyurtmalar/{$this->order->id}/yopish", swForm())->assertNotFound();
});

it('closes the production stage with photos and an act, then waits for the buyer', function () {
    $o = swAdvance($this->order, 'production');
    $seller = User::find($this->akmal->user_id);

    $this->actingAs($seller)->post("/usta/buyurtmalar/{$o->id}/yopish", swForm())->assertRedirect()->assertSessionHasNoErrors();

    $stage = $o->stage('production');
    expect($stage->status)->toBe('awaiting_confirmation')->and($stage->evidence()->where('kind', 'photo')->count())->toBe(3)
        ->and($stage->evidence()->where('kind', 'act_pdf')->count())->toBe(1)
        ->and(AuditLog::where('event', 'order.stage_submitted')->where('subject_id', $o->id)->value('meta'))->toMatchArray(['stage' => 'production', 'photos' => 3, 'note' => 'Korpus yig‘ildi']);
    // pul hali ustaga o‘tmagan — xaridor tasdig‘idan keyin
    expect($this->ledger->balance(Ledger::escrow($o->id)))->toBe(Money::fromSom(4_300_000));
});

it('rejects a stage closing without enough photos or the act', function (int $photos, bool $act, string $field) {
    $o = swAdvance($this->order, 'production');

    $this->actingAs(User::find($this->akmal->user_id))->post("/usta/buyurtmalar/{$o->id}/yopish", swForm($photos, $act))->assertSessionHasErrors($field);
    expect($o->stage('production')->status)->toBe('active')->and($o->stage('production')->evidence()->count())->toBe(0);
})->with([[2, true, 'photos'], [3, false, 'act']]);

it('moves the order to acceptance when the installation is closed', function () {
    $o = swAdvance($this->order, 'installation');

    $this->actingAs(User::find($this->akmal->user_id))->post("/usta/buyurtmalar/{$o->id}/yopish", swForm())->assertSessionHasNoErrors();

    expect($o->refresh()->status)->toBe('acceptance')->and($o->stage('acceptance')->status)->toBe('awaiting_confirmation');
});

it('refuses closing a stage that is not active', function () {
    $o = swAdvance($this->order, 'measuring');

    $this->actingAs(User::find($this->akmal->user_id))->post("/usta/buyurtmalar/{$o->id}/yopish", swForm())->assertSessionHasErrors('order');
    expect($o->stage('measurement')->evidence()->count())->toBe(0);
});

it('records the ICan stub export in production', function () {
    $o = swAdvance($this->order, 'production');

    $this->actingAs(User::find($this->akmal->user_id))->post("/usta/buyurtmalar/{$o->id}/ican")->assertRedirect();

    expect(AuditLog::where('event', 'order.ican_exported')->where('subject_id', $o->id)->count())->toBe(1);
});

it('hides the ICan stub in production', function () {
    $o = swAdvance($this->order, 'production');
    $page = fn () => $this->actingAs(User::find($this->akmal->user_id))->get("/usta/buyurtmalar?buyurtma={$o->id}");
    $page()->assertInertia(fn ($p) => $p->where('selected.canIcan', true));
    app()->detectEnvironment(fn () => 'production');

    $page()->assertInertia(fn ($p) => $p->where('selected.canIcan', false));
    $this->withoutMiddleware(PreventRequestForgery::class)->post("/usta/buyurtmalar/{$o->id}/ican")->assertNotFound();
});

it('refuses the ICan export before production', function () {
    $o = swAdvance($this->order, 'measuring');

    $this->actingAs(User::find($this->akmal->user_id))->post("/usta/buyurtmalar/{$o->id}/ican")->assertNotFound();
});

it('shows the finance overview with released, pending and lead data', function () {
    $o = swAdvance($this->order, 'installation');
    // avans (2 451 000) + ishlab chiqarish (4 085 000) ustaga o‘tgan; o‘rnatish escrowda
    $this->actingAs(User::find($this->akmal->user_id))->get('/usta/moliya')->assertOk()
        ->assertInertia(fn ($p) => $p->component('Seller/Finance')
            ->where('paid.amount', Money::fromSom(2_451_000 + 4_085_000))->where('escrow.amount', Money::fromSom(1_720_000))
            ->where('escrow.orders', 1)->has('transfers', 2)->where('transfers.0.status', 'paid')->where('transfers.0.number', $o->number)->where('transfers.0.stage', 'production')
            ->where('transfers.0.amount', Money::fromSom(4_300_000))->where('transfers.0.fee', Money::fromSom(215_000))->has('plans', 3)->where('plans.2.current', true)
            ->where('balance', $this->ledger->balance(Ledger::sellerBalance($this->akmal->id))));
});

it('withdraws the balance to the card and keeps the ledger balanced', function () {
    swAdvance($this->order, 'production');
    $this->akmal->forceFill(['payout_card_brand' => 'humo', 'payout_card_last4' => '4417'])->save();
    $before = $this->ledger->balance(Ledger::sellerBalance($this->akmal->id));

    $this->actingAs(User::find($this->akmal->user_id))->post('/usta/moliya/yechish')->assertRedirect()->assertSessionHas('status');

    $payout = Payout::sole();
    expect($payout->status)->toBe('paid')->and($payout->amount_tiyin)->toBe($before)->and($payout->external_ref)->not->toBeNull()
        ->and($this->ledger->balance(Ledger::sellerBalance($this->akmal->id)))->toBe(0)
        ->and($this->ledger->balance(Ledger::PAYOUTS))->toBe(0)->and($this->ledger->balance(Ledger::PAYOUTS_PAID))->toBe($before);
    $sum = fn (string $side) => (int) LedgerAccount::where('normal_side', $side)->sum('balance_tiyin');
    expect($sum('debit'))->toBe($sum('credit'));
});

it('refuses a withdrawal without a card or below the minimum', function () {
    swAdvance($this->order, 'production');
    $seller = User::find($this->akmal->user_id);

    $this->actingAs($seller)->post('/usta/moliya/yechish')->assertSessionHasErrors('amount');

    $this->akmal->forceFill(['payout_card_last4' => '4417'])->save();
    expect(fn () => app(PayoutService::class)->request($this->akmal->refresh(), Money::fromSom(10_000)))->toThrow(ValidationException::class)
        ->and(Payout::count())->toBe(0);
});

it('returns the money to the balance when the payout provider fails', function () {
    swAdvance($this->order, 'production');
    $this->akmal->forceFill(['payout_card_brand' => 'humo', 'payout_card_last4' => '4417'])->save();
    $before = $this->ledger->balance(Ledger::sellerBalance($this->akmal->id));
    app()->bind(PayoutProvider::class, fn () => new class implements PayoutProvider
    {
        public function send(Payout $payout): string
        {
            throw new PayoutFailed('karta bloklangan');
        }
    });

    $payout = app(PayoutService::class)->request($this->akmal->refresh());

    expect($payout->status)->toBe('failed')->and($payout->error)->toBe('karta bloklangan')
        ->and($this->ledger->balance(Ledger::sellerBalance($this->akmal->id)))->toBe($before)->and($this->ledger->balance(Ledger::PAYOUTS))->toBe(0);
});

it('keeps an unknown payout pending until an admin settles or reverts it', function () {
    swAdvance($this->order, 'production');
    $this->akmal->forceFill(['payout_card_brand' => 'humo', 'payout_card_last4' => '4417'])->save();
    $balance = fn () => $this->ledger->balance(Ledger::sellerBalance($this->akmal->id));
    $before = $balance();
    app()->bind(PayoutProvider::class, fn () => new class implements PayoutProvider
    {
        public function send(Payout $payout): string
        {
            throw new RuntimeException('timeout');
        }
    });
    $seller = User::find($this->akmal->user_id);
    $admin = User::firstWhere('phone', '998901112200');
    $mod = User::firstWhere('phone', '998901112233');
    $this->actingAs($seller)->post('/usta/moliya/yechish')->assertSessionHas('status');
    $payout = Payout::sole();
    $url = "/admin/yechishlar/{$payout->id}";
    expect($payout->status)->toBe('pending')->and($balance())->toBe(0)->and($this->ledger->balance(Ledger::PAYOUTS))->toBe($before);

    $back = ['result' => 'failed', 'note' => 'Kabinetda yo‘q'];
    $this->actingAs($admin)->post($url, $back)->assertStatus(409); // so‘rov hali ketayotgan bo‘lishi mumkin
    $this->travel(11)->minutes();
    $this->artisan('payments:reconcile')->assertFailed();
    $this->actingAs($seller)->get('/admin/yechishlar')->assertForbidden();
    $this->actingAs($mod)->get('/admin/yechishlar')->assertInertia(fn ($p) => $p->component('Admin/Payouts')->where('rows.0.decide', false)->where('admin.counts.payouts', 1));
    $this->actingAs($mod)->post($url, $back)->assertForbidden();
    $this->actingAs($admin)->post($url, ['result' => 'failed', 'note' => 'x'])->assertSessionHasErrors('note');
    $this->actingAs($admin)->post($url, $back)->assertSessionHas('status');
    expect($payout->refresh()->status)->toBe('failed')->and($balance())->toBe($before)->and($this->ledger->balance(Ledger::PAYOUTS))->toBe(0);
    $this->actingAs($admin)->post($url, ['result' => 'paid', 'note' => 'Takroran bosildi'])->assertSessionHas('error');
    expect($payout->refresh()->status)->toBe('failed')->and($balance())->toBe($before);

    $second = app(PayoutService::class)->request($this->akmal->refresh());
    $this->travel(11)->minutes();
    $this->actingAs($admin)->post("/admin/yechishlar/{$second->id}", ['result' => 'paid', 'note' => 'Bank tasdiqladi'])->assertSessionHas('status');
    expect($second->refresh()->status)->toBe('paid')->and($balance())->toBe(0)->and($this->ledger->balance(Ledger::PAYOUTS_PAID))->toBe($before)
        ->and($this->akmal->notices()->whereIn('kind', ['payout_paid', 'payout_failed'])->count())->toBe(2);
});

it('pays out automatically at 18:00 only to sellers with a card and enough balance', function () {
    swAdvance($this->order, 'production');
    $this->akmal->forceFill(['payout_card_brand' => 'humo', 'payout_card_last4' => '4417'])->save();
    $dream = Seller::firstWhere('brand_name', 'DreamHouse Mebel');
    $dream->forceFill(['payout_card_last4' => '1111'])->save(); // balansi 0

    $this->artisan('payouts:daily')->assertSuccessful();

    expect(Payout::count())->toBe(1)->and(Payout::sole()->source)->toBe('auto')->and($this->ledger->balance(Ledger::sellerBalance($this->akmal->id)))->toBe(0);
});

it('goes on with the daily payouts when one seller breaks', function () {
    [$broken, $fine] = Seller::where('status', 'verified')->orderBy('id')->take(2)->get()->all();
    foreach ([$broken, $fine] as $s) {
        $s->forceFill(['payout_card_last4' => '4417'])->save();
        $this->ledger->transfer("test:{$s->id}", 'test', 'clearing:payme', Ledger::sellerBalance($s->id), Money::fromSom(100_000));
    }
    $this->ledger->freeze(Ledger::sellerBalance($broken->id));

    $this->artisan('payouts:daily')->assertSuccessful();

    expect(Payout::sole()->seller_id)->toBe($fine->id)->and($this->ledger->balance(Ledger::sellerBalance($fine->id)))->toBe(0)
        ->and($this->ledger->balance(Ledger::sellerBalance($broken->id)))->toBe(Money::fromSom(100_000));
});

it('changes the plan and charges the lead wallet', function () {
    $seller = User::find($this->akmal->user_id);
    $this->ledger->transfer('test:topup', 'lead.topup', 'clearing:payme', Ledger::leadWallet($this->akmal->id), Money::fromSom(1_000_000));
    $before = $this->ledger->balance(Ledger::leadWallet($this->akmal->id));

    $this->actingAs($seller)->put('/usta/moliya/tarif', ['plan' => 'standard'])->assertSessionHasNoErrors();

    expect($this->akmal->refresh()->plan()->code)->toBe('standard')
        ->and($this->ledger->balance(Ledger::leadWallet($this->akmal->id)))->toBe($before - Money::fromSom(290_000));
});

it('does not change the plan when the lead wallet is too small', function () {
    $seller = User::find($this->akmal->user_id);
    $this->ledger->transfer('test:drain', 'lead.charge', Ledger::leadWallet($this->akmal->id), 'platform:leads', $this->ledger->balance(Ledger::leadWallet($this->akmal->id)));

    $this->actingAs($seller)->put('/usta/moliya/tarif', ['plan' => 'standard'])->assertSessionHasErrors('plan');

    expect($this->akmal->refresh()->plan()->code)->toBe('pro')->and(DB::table('subscriptions')->where('seller_id', $this->akmal->id)->where('status', 'active')->count())->toBe(1);
});

it('keeps buyers out of the seller cabinet', function () {
    $this->actingAs($this->buyer)->get('/usta/buyurtmalar')->assertForbidden();
    $this->actingAs($this->buyer)->get('/usta/moliya')->assertForbidden();
});
