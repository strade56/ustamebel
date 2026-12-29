<?php

use App\Domain\Ledger\Ledger;
use App\Domain\Offers\OfferService;
use App\Domain\Orders\EscrowService;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\OrderTransitionException;
use App\Jobs\SendOrderNotification;
use App\Models\AuditLog;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Money;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->buyer = User::firstWhere('phone', '998934562108'); // Nodira — Takliflar preview’idagi so‘rov
    $this->req = ServiceRequest::where('buyer_id', $this->buyer->id)->get()->filter(fn (ServiceRequest $r) => str_starts_with($r->address, 'Chilonzor'))->sole();
    $this->akmal = Seller::firstWhere('brand_name', 'Akmal Mebel');
    $this->offer = Offer::where('request_id', $this->req->id)->where('seller_id', $this->akmal->id)->sole();
    $this->machine = app(OrderStateMachine::class);
});

function makeOrder(): Order
{
    return app(OrderService::class)->select(test()->offer, test()->buyer);
}

/** Test uchun holatni to‘g‘ridan-to‘g‘ri qo‘yish (mashinadan tashqari). */
function forceState(Order $order, string $status, ?string $before = null): Order
{
    OrderStateMachine::$applying = true;
    try {
        $order->forceFill(['status' => $status, 'status_before_dispute' => $before])->save();
    } finally {
        OrderStateMachine::$applying = false;
    }

    return $order;
}

/** O‘tish guard’larini qondiradi. */
function satisfyGuards(Order $order, string $to): void
{
    $now = now();
    match ($to) {
        'measuring' => [$order->stage('advance')->update(['funded_at' => $now]), $order->status === 'estimate_approval' && $order->stage('estimate')->update(['status' => 'awaiting_confirmation'])],
        'cancelled' => $order->forceFill(['cancel_requested_by' => User::firstWhere('phone', '998901112200')->id])->save(), // ikkinchi taraf roziligi
        'production' => [$order->stage('production')->update(['funded_at' => $now]), $order->stage('estimate')->update(['confirmed_at' => $now])],
        'installation' => [$order->stage('production')->update(['confirmed_at' => $now]), $order->stage('installation')->update(['funded_at' => $now])],
        'acceptance' => collect(['photo', 'act_pdf'])->each(fn ($k) => $order->stage('installation')->evidence()->create(['uploaded_by' => $order->seller->user_id, 'kind' => $k])),
        default => null,
    };
}

/** Ruxsat etilgan rol egasi. */
function actorFor(Order $order, string $role): ?User
{
    return match ($role) {
        'system' => null,
        'buyer' => $order->buyer,
        'seller' => $order->seller->user,
        'measurer' => tap(User::factory()->create(['phone' => '998900000777'])->assignRole('measurer'), fn ($u) => $order->forceFill(['measurer_id' => $u->id])->save()),
        'moderator' => User::factory()->create(['phone' => '998900000555'])->assignRole('moderator'),
    };
}

function allowedPairs(): array
{
    $pairs = [];
    foreach (OrderStateMachine::TRANSITIONS as $from => $targets) {
        foreach ($targets as $to => $roles) {
            $pairs["$from → $to"] = [$from, $to, $roles];
        }
    }

    return $pairs;
}

function forbiddenPairs(): array
{
    $pairs = [];
    foreach (Order::STATUSES as $from) {
        foreach (Order::STATUSES as $to) {
            if (! isset(OrderStateMachine::TRANSITIONS[$from][$to])) {
                $pairs["$from ↛ $to"] = [$from, $to];
            }
        }
    }

    return $pairs;
}

describe('selecting an offer', function () {
    it('creates the order with seven stages and escrow split snapshot', function () {
        $order = makeOrder();
        $stages = $order->stages()->get()->keyBy('code');

        expect($order->number)->toBe('UM-'.(24816 + $order->id))
            ->and($order->status)->toBe('awaiting_advance')
            ->and($order->total_tiyin)->toBe(Money::fromSom(8_600_000))
            ->and($order->commission_bps)->toBe($this->akmal->plan()->commission_bps)
            ->and($order->split_bps)->toBe([3000, 5000, 2000])
            ->and($stages->keys()->all())->toBe(['advance', 'measurement', 'estimate', 'production', 'installation', 'acceptance', 'closed'])
            ->and($stages['advance']->amount_tiyin)->toBe(Money::fromSom(2_580_000))
            ->and($stages['production']->amount_tiyin)->toBe(Money::fromSom(4_300_000))
            ->and($stages['installation']->amount_tiyin)->toBe(Money::fromSom(1_720_000))
            ->and($stages->sum('amount_tiyin'))->toBe($order->total_tiyin)
            ->and($stages['advance']->status)->toBe('awaiting_funding')
            ->and($stages['measurement']->status)->toBe('pending')
            ->and($this->offer->fresh()->status)->toBe('selected')
            ->and(Offer::where('request_id', $this->req->id)->where('status', 'rejected')->count())->toBe(3)
            ->and($this->req->fresh()->status)->toBe('ordered')
            ->and(AuditLog::where('event', 'order.created')->where('actor_id', $this->buyer->id)->count())->toBe(1);
    });

    it('keeps the split exact for odd totals', function () {
        $this->offer->update(['price_tiyin' => 1_000_001]);
        $order = makeOrder();

        expect((int) $order->stages()->sum('amount_tiyin'))->toBe(1_000_001);
    });

    it('selects only once and closes the request for new offers', function () {
        makeOrder();
        $other = Offer::where('request_id', $this->req->id)->where('status', 'rejected')->first();

        expect(fn () => app(OrderService::class)->select($other, $this->buyer))->toThrow(ValidationException::class);
        expect($this->req->fresh()->acceptsOffers())->toBeFalse();
        expect(fn () => app(OfferService::class)->submit(Seller::firstWhere('brand_name', 'DreamHouse Mebel'), $this->req->fresh(), [
            'price_tiyin' => 1, 'duration_days' => 1,
        ]))->toThrow(ValidationException::class);
    });

    it('works through the page and guards ownership', function () {
        $stranger = User::firstWhere('phone', '998932104418');
        $this->actingAs($stranger)->post("/takliflar/{$this->offer->id}/tanlash")->assertNotFound();

        $this->actingAs($this->buyer)->post("/takliflar/{$this->offer->id}/tanlash", ['price' => $this->offer->price_tiyin + 1])->assertSessionHasErrors('offer');
        expect(Order::count())->toBe(0);

        $this->actingAs($this->buyer)->post("/takliflar/{$this->offer->id}/tanlash", ['price' => $this->offer->price_tiyin])->assertRedirect()->assertSessionHas('status');
        $order = Order::sole();
        $this->get("/sorov/{$this->req->id}/takliflar")->assertRedirect("/buyurtma/{$order->id}");
        $this->get("/buyurtma/{$order->id}")->assertOk()->assertInertia(fn ($p) => $p->component('Orders/Show')
            ->where('order.status', 'awaiting_advance')->has('order.stages', 7));
        $this->actingAs($this->akmal->user)->get("/buyurtma/{$order->id}")->assertOk();
        $this->actingAs($stranger)->get("/buyurtma/{$order->id}")->assertNotFound();
    });

    it('lists offers for comparison', function () {
        $this->actingAs($this->buyer)->get("/sorov/{$this->req->id}/takliflar")->assertOk()->assertInertia(fn ($p) => $p->component('Requests/Offers')
            ->has('offers', 4)
            ->where('request.dims', '2400 × 2600 × 600')
            ->where('offers', fn ($offers) => collect($offers)->contains(fn ($o) => $o['master']['name'] === 'Akmal Mebel' && $o['material'] === 'Egger LDSP 18 mm' && count($o['master']['photos']) === 3)));
    });
});

describe('state machine', function () {
    it('forbids writing the status directly', function () {
        $order = makeOrder();
        expect(fn () => $order->forceFill(['status' => 'closed'])->save())->toThrow(LogicException::class);
        expect($order->fresh()->status)->toBe('awaiting_advance');
    });

    it('allows every transition in the table for its roles', function (string $from, string $to, array $roles) {
        foreach ($roles as $role) {
            $order = makeOrder();
            $prev = OrderStateMachine::FLOW[array_search($to, OrderStateMachine::FLOW, true) - 1] ?? null;
            // nizodan: moderator — keyingi holatga, taraflar ("kelishdik") — o‘sha holatga qaytadi
            forceState($order, $from, $from === 'disputed' ? match (true) {
                $to === 'cancelled' => 'production',
                in_array($role, ['buyer', 'seller'], true) => $to,
                default => $prev,
            } : null);
            satisfyGuards($order, $to);

            $this->machine->transition($order, $to, actorFor($order, $role), 'test');

            expect($order->fresh()->status)->toBe($to)
                ->and(AuditLog::where('event', 'order.transition')->where('subject_id', $order->id)->latest('id')->first())
                ->from->toBe($from)->to->toBe($to)->reason->toBe('test');

            // keyingi rol uchun toza holat
            Schema::disableForeignKeyConstraints(); // FK lar restrict (ARCH-13): sinov tozalashi bog‘liq qatorlarni qo‘lda o‘chiradi
            DB::table('stage_evidence')->delete();
            DB::table('payments')->delete();
            DB::table('order_stages')->delete();
            Order::query()->delete();
            Schema::enableForeignKeyConstraints();
            Offer::where('request_id', $this->req->id)->update(['status' => 'sent']);
            ServiceRequest::whereKey($this->req->id)->update(['status' => 'open']);
        }
    })->with(allowedPairs());

    it('rejects every pair outside the table', function (string $from, string $to) {
        $order = forceState(makeOrder(), $from, $from === 'disputed' ? 'production' : null);

        expect(fn () => $this->machine->transition($order, $to, null))
            ->toThrow(fn (OrderTransitionException $e) => expect($e->key)->toBe('order.error.transition'));
        expect($order->fresh()->status)->toBe($from);
    })->with(forbiddenPairs());

    it('rejects roles that are not allowed', function (string $from, string $to, array $roles) {
        $order = makeOrder();
        forceState($order, $from, $from === 'disputed' ? 'production' : null);
        satisfyGuards($order, $to);

        foreach (array_diff(['system', 'buyer', 'seller', 'moderator'], $roles) as $role) {
            expect(fn () => $this->machine->transition($order, $to, actorFor($order, $role)))
                ->toThrow(fn (OrderTransitionException $e) => expect($e->key)->toBe('order.error.role'));
        }
        expect($order->fresh()->status)->toBe($from);
    })->with(allowedPairs());

    it('checks money, confirmation and evidence guards', function () {
        $order = makeOrder();
        $key = fn (string $to, ?User $actor) => rescue(fn () => $this->machine->transition($order, $to, $actor), fn (OrderTransitionException $e) => $e->key, false);

        expect($key('measuring', null))->toBe('order.error.not_funded');

        forceState($order, 'estimate_approval');
        expect($key('production', null))->toBe('order.error.not_funded');
        $order->stage('production')->update(['funded_at' => now()]);
        expect($key('production', null))->toBe('order.error.not_confirmed'); // smeta hali tasdiqlanmagan
        $order->stage('production')->update(['funded_at' => null]);

        forceState($order, 'production');
        $order->stage('installation')->update(['funded_at' => now()]);
        expect($key('installation', null))->toBe('order.error.not_confirmed');
        $order->stage('installation')->update(['funded_at' => null]);
        $order->stage('production')->update(['confirmed_at' => now()]);
        expect($key('installation', null))->toBe('order.error.not_funded');

        forceState($order, 'installation');
        $order->stage('installation')->evidence()->create(['uploaded_by' => $this->akmal->user_id, 'kind' => 'photo']);
        expect($key('acceptance', $this->akmal->user))->toBe('order.error.evidence');

        $mod = User::factory()->create(['phone' => '998900000555'])->assignRole('moderator');
        forceState($order, 'disputed', 'production');
        expect($this->machine->can($order, 'production', $mod))->toBeTrue() // keyingi (installation) avansi yo‘q: nizo bo‘lgan bosqichda qoladi (NEW-008)
            ->and($key('acceptance', $mod))->toBe('order.error.resume')
            ->and($key('installation', $mod))->toBe('order.error.not_funded') // FUNC-08: avans to‘lanmagan
            ->and(tap($order->stage('installation'))->update(['funded_at' => now()]) && $this->machine->can($order, 'installation', $mod))->toBeTrue()
            // xaridor faqat nizodan oldingi holatga qaytaradi
            ->and($key('installation', $this->buyer))->toBe('order.error.resume')
            ->and($this->machine->can($order, 'production', $this->buyer))->toBeTrue();
    });

    it('walks the happy path and keeps stages in sync', function () {
        $order = makeOrder();
        $stage = fn (string $code) => $order->stage($code)->status;

        satisfyGuards($order, 'measuring');
        $this->machine->transition($order, 'measuring', null, 'payme callback');
        expect($stage('advance'))->toBe('confirmed')->and($stage('measurement'))->toBe('active');

        $this->machine->transition($order, 'estimate_approval', actorFor($order, 'measurer'));
        expect($stage('measurement'))->toBe('confirmed')->and($stage('estimate'))->toBe('awaiting_confirmation');

        $this->machine->transition($order, 'disputed', $this->buyer, 'o‘lcham noto‘g‘ri');
        expect($order->status_before_dispute)->toBe('estimate_approval')->and($stage('estimate'))->toBe('disputed');

        $mod = User::factory()->create(['phone' => '998900000555'])->assignRole('moderator');
        satisfyGuards($order, 'production');
        $this->machine->transition($order, 'production', $mod, 'qisman');
        expect($order->status_before_dispute)->toBeNull()->and($stage('estimate'))->toBe('confirmed')->and($stage('production'))->toBe('active');

        satisfyGuards($order, 'installation');
        $this->machine->transition($order, 'installation', null);
        satisfyGuards($order, 'acceptance');
        $this->machine->transition($order, 'acceptance', $this->akmal->user);
        expect($stage('installation'))->toBe('confirmed')->and($stage('acceptance'))->toBe('awaiting_confirmation');

        $this->machine->transition($order, 'closed', $this->buyer);
        expect($order->fresh()->closed_at)->not->toBeNull()
            ->and($order->stages()->pluck('status')->unique()->values()->all())->toBe(['confirmed'])
            ->and(AuditLog::where('event', 'order.transition')->where('subject_id', $order->id)->count())->toBe(7);
    });
});

describe('price revision (FUNC-09)', function () {
    function atEstimate(): Order
    {
        $order = makeOrder();
        satisfyGuards($order, 'measuring');
        test()->machine->transition($order, 'measuring', null);
        test()->machine->transition($order, 'estimate_approval', actorFor($order, 'measurer'));

        return $order;
    }

    it('re-prices only the remaining stages and keeps the advance', function () {
        $order = atEstimate();
        $advance = (int) $order->stage('advance')->amount_tiyin;
        $new = $order->total_tiyin + Money::fromSom(1_000_000);
        $escrow = app(EscrowService::class);

        $this->actingAs($this->akmal->user)->post("/usta/buyurtmalar/{$order->id}/narx", ['price' => $new / 100])->assertSessionHasNoErrors();
        expect($order->fresh()->proposed_total_tiyin)->toBe($new)->and($order->fresh()->total_tiyin)->not->toBe($new);

        // faqat xaridor qabul qila oladi
        expect(fn () => $escrow->acceptRevision($order, $this->akmal->user))->toThrow(OrderTransitionException::class);

        // xaridor boshqa summani ko‘rgan bo‘lsa, qabul qilinmaydi (SEC-106)
        $this->actingAs($this->buyer)->post("/buyurtma/{$order->id}/smeta/narx-qabul", ['price' => $new - 100]);
        expect($order->fresh()->proposed_total_tiyin)->toBe($new);
        $this->actingAs($this->buyer)->post("/buyurtma/{$order->id}/smeta/narx-qabul", ['price' => $new])->assertSessionHasNoErrors();
        $order->refresh();
        expect($order->total_tiyin)->toBe($new)->and($order->proposed_total_tiyin)->toBeNull()
            ->and((int) $order->stage('advance')->amount_tiyin)->toBe($advance)
            ->and((int) $order->stages()->whereIn('code', ['advance', 'production', 'installation'])->sum('amount_tiyin'))->toBe($new);
    });

    it('lets the buyer decline and refuses a total at or below the advance', function () {
        $order = atEstimate();
        $total = $order->total_tiyin;
        $escrow = app(EscrowService::class);

        expect(fn () => $escrow->proposeRevision($order, $this->akmal->user, (int) $order->stage('advance')->amount_tiyin))->toThrow(OrderTransitionException::class);

        $escrow->proposeRevision($order, $this->akmal->user, $total + 100_000_00);
        $escrow->declineRevision($order, $this->buyer);
        expect($order->fresh()->proposed_total_tiyin)->toBeNull()->and($order->fresh()->total_tiyin)->toBe($total);
    });

    it('clears a pending proposal and tells the seller when the buyer approves the old estimate (NEW-009)', function () {
        Queue::fake();
        $order = atEstimate();
        $escrow = app(EscrowService::class);
        app(Ledger::class)->transfer('t:new009', 'stage.funded', Ledger::clearing('payme'), Ledger::escrow($order->id), (int) $order->stage('advance')->amount_tiyin, $order);
        $escrow->proposeRevision($order, $this->akmal->user, $order->total_tiyin + 100_000_00);

        $escrow->approveEstimate($order, $this->buyer);

        expect($order->fresh()->proposed_total_tiyin)->toBeNull();
        Queue::assertPushed(SendOrderNotification::class, fn ($j) => $j->key === 'revision_declined');
    });

    it('refuses a revision once the order moved past the estimate', function () {
        $order = forceState(atEstimate(), 'production');

        expect(fn () => app(EscrowService::class)->proposeRevision($order, $this->akmal->user, $order->total_tiyin + 100_000_00))->toThrow(OrderTransitionException::class);
    });
});
