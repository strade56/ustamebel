<?php

use App\Domain\Ledger\Ledger;
use App\Domain\Orders\DisputeService;
use App\Domain\Orders\EscrowService;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderTransitionException;
use App\Domain\Payments\PaymentService;
use App\Http\Presenters\AdminFinance;
use App\Http\Presenters\SellerOrders;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Refund;
use App\Models\Seller;
use App\Models\SellerCertificate;
use App\Models\SellerReport;
use App\Models\ServiceRequest;
use App\Models\Setting;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use App\Services\Telegram\LogTelegramNotifier;
use App\Services\Telegram\TelegramNotifier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);
    $this->mod = User::firstWhere('phone', '998901112233');
    $this->buyer = User::firstWhere('phone', '998934562108');
    $this->seller = Seller::firstWhere('brand_name', 'Akmal Mebel');
});

/** Avans to‘langan va nizo ochilgan buyurtma. */
function adDispute($t): Dispute
{
    $req = ServiceRequest::where('buyer_id', $t->buyer->id)->where('status', 'open')->get()->filter(fn (ServiceRequest $r) => str_starts_with($r->address, 'Chilonzor'))->sole();
    $order = app(OrderService::class)->select(Offer::where('request_id', $req->id)->where('seller_id', $t->seller->id)->sole(), $t->buyer);
    $p = app(PaymentService::class)->start($order, $order->stage('advance'), $t->buyer, 'payme');
    app(EscrowService::class)->fund($p);

    return app(DisputeService::class)->open($order->refresh(), $t->buyer, ['quality'], 'Eshik qiyshiq, tuzatish kerak');
}

it('keeps admin pages for moderators only', function () {
    $this->get('/admin/tekshirish')->assertRedirect('/kirish');
    $this->actingAs($this->buyer)->get('/admin/nizolar')->assertForbidden();
    $this->actingAs($this->mod)->get('/admin/tekshirish')->assertOk()->assertInertia(fn ($p) => $p->component('Admin/Verification')->where('counts.pending', 3));
    $this->actingAs(User::firstWhere('phone', '998901112200'))->get('/admin/moliya')->assertOk();
    foreach (['', '/eksport.xlsx'] as $path) { // platforma daromadi faqat adminda (SEC-01)
        $this->actingAs($this->mod)->get("/admin/moliya$path")->assertForbidden();
    }
});

it('approves, asks for info and rejects sellers with an audit trail', function () {
    [$a, $b, $c] = Seller::where('status', 'pending')->orderBy('id')->get()->all();
    $this->app->instance(SmsSender::class, $sms = new LogSmsSender);
    // STIR ko‘rinadi, takrori belgilanadi; reyestrdan tekshirilmaguncha tasdiqlanmaydi (COMP-15)
    $a->update(['legal_type' => 'yatt', 'stir' => '312345678']);
    $b->update(['stir' => '312345678']);
    $this->actingAs($this->mod)->get("/admin/tekshirish?ariza={$a->id}")->assertInertia(fn ($p) => $p
        ->where('selected.checks.0', ['key' => 'stir', 'ok' => true, 'value' => 'YATT · 312345678'])
        ->where('selected.checks.1', ['key' => 'stir_twin', 'ok' => false, 'value' => $b->brand_name]));
    $this->actingAs($this->mod)->post("/admin/tekshirish/{$a->id}/tasdiq", ['note' => 'Hammasi joyida'])->assertSessionHasErrors('identity');
    expect($a->fresh()->status)->toBe('pending');
    $this->actingAs($this->mod)->post("/admin/tekshirish/{$a->id}/tasdiq", ['note' => 'Hammasi joyida', 'identity' => true])->assertRedirect()->assertSessionHasNoErrors();
    expect(AuditLog::where('event', 'seller.verified')->sole()->meta['identity_checked'])->toBeTrue();
    expect($sms->sent[0]['message'])->toContain(route('seller.profile'));
    expect($a->fresh()->status)->toBe('verified')->and($a->fresh()->verified_at)->not->toBeNull()
        ->and($a->documents()->where('status', '!=', 'approved')->count())->toBe(0);

    $this->actingAs($this->mod)->post("/admin/tekshirish/{$b->id}/qoshimcha", [])->assertSessionHasErrors('note');
    $this->actingAs($this->mod)->post("/admin/tekshirish/{$b->id}/qoshimcha", ['note' => 'Pasport yo‘q'])->assertRedirect();
    $this->actingAs($this->mod)->post("/admin/tekshirish/{$c->id}/rad", ['note' => 'Soxta hujjat'])->assertRedirect();
    expect($b->fresh()->status)->toBe('needs_info')->and($c->fresh()->status)->toBe('rejected')->and($c->fresh()->review_note)->toBe('Soxta hujjat');

    // Qayta qaror — yopilgan ariza
    $this->actingAs($this->mod)->post("/admin/tekshirish/{$c->id}/tasdiq", ['identity' => true])->assertSessionHasErrors('seller');
    expect(AuditLog::whereIn('event', ['seller.verified', 'seller.needs_info', 'seller.rejected'])->count())->toBe(3);
});

it('resolves a dispute with a full refund', function () {
    $d = adDispute($this);
    $escrow = app(Ledger::class)->balance(Ledger::escrow($d->order_id));
    expect($escrow)->toBeGreaterThan(0);

    $this->actingAs($this->mod)->post("/admin/nizolar/{$d->id}/qaror", ['decision' => 'full_refund', 'justification' => 'Xaridor haq, to‘liq qaytariladi'])->assertRedirect('/admin/nizolar');
    enforceRuling($d);
    $d->refresh();
    expect($d->status)->toBe('resolved')->and($d->refund_tiyin)->toBe($escrow)->and($d->release_tiyin)->toBe(0)
        ->and($d->order->fresh()->status)->toBe('cancelled')
        ->and(app(Ledger::class)->balance(Ledger::escrow($d->order_id)))->toBe(0)
        ->and(app(Ledger::class)->balance(Ledger::REFUNDS))->toBe($escrow);
});

it('splits escrow on a partial decision and pays the seller net of commission', function () {
    $d = adDispute($this);
    $escrow = app(Ledger::class)->balance(Ledger::escrow($d->order_id));
    $refundSom = intdiv($escrow, 100) / 2;
    $refund = (int) ($refundSom * 100);

    $this->actingAs($this->mod)->post("/admin/nizolar/{$d->id}/qaror", ['decision' => 'partial', 'buyer_som' => (int) $refundSom, 'justification' => 'Farq xaridorga qaytariladi'])->assertRedirect();
    enforceRuling($d);
    $d->refresh();
    $fee = intdiv(($escrow - $refund) * $d->order->commission_bps + 5000, 10_000);
    expect($d->refund_tiyin)->toBe($refund)->and($d->release_tiyin)->toBe($escrow - $refund)
        ->and($d->order->fresh()->status)->toBe('measuring') // dalolatnoma yo‘q: o‘lchash davom etadi (FUNC-104)
        ->and(app(Ledger::class)->balance(Ledger::sellerBalance($this->seller->id)))->toBe($escrow - $refund - $fee)
        ->and(app(Ledger::class)->balance(Ledger::COMMISSION))->toBe($fee);

    // Keyingi nizoda ustaga avval o‘tgan pul ko‘rinadi: "to‘liq qaytarish" uni qamramaydi (FUNC-106)
    $this->travel(3)->days();
    app(DisputeService::class)->open($d->order->fresh(), $this->buyer, ['quality'], 'Usta ishni davom ettirmadi');
    $this->actingAs($this->mod)->get('/admin/nizolar')->assertInertia(fn ($p) => $p->where('selected.paidOut', $escrow - $refund));
});

it('rejects invalid splits and double resolution; extends the deadline', function () {
    $d = adDispute($this);
    $escrow = app(Ledger::class)->balance(Ledger::escrow($d->order_id));
    $this->actingAs($this->mod)->post("/admin/nizolar/{$d->id}/qaror", ['decision' => 'partial', 'buyer_som' => intdiv($escrow, 100), 'justification' => 'Noto‘g‘ri bo‘linish'])->assertSessionHasErrors('decision');
    expect($d->fresh()->status)->not->toBe('resolved');

    $before = $d->deadline_at;
    $this->actingAs($this->mod)->post("/admin/nizolar/{$d->id}/uzaytirish")->assertRedirect();
    expect($before->diffInHours($d->fresh()->deadline_at))->toBe(24.0)->and($d->fresh()->extended_at)->not->toBeNull()->and($d->fresh()->escalated_at)->toBeNull();

    $this->actingAs($this->mod)->post("/admin/nizolar/{$d->id}/qaror", ['decision' => 'release', 'justification' => 'Usta haq, to‘lov chiqariladi'])->assertRedirect();
    $this->actingAs($this->mod)->post("/admin/nizolar/{$d->id}/qaror", ['decision' => 'release', 'justification' => 'Yana bir marta urinish'])->assertSessionHasErrors('decision');
    $this->actingAs($this->buyer)->post("/admin/nizolar/{$d->id}/qaror", ['decision' => 'release', 'justification' => 'Xaridor emas moderator'])->assertForbidden();
});

it('needs a second staff member for a money decision above the limit (SEC-24)', function () {
    Setting::put('dispute_second_approval_tiyin', 100_00);
    $admin = User::firstWhere('phone', '998901112200');
    $d = adDispute($this);
    $escrow = app(Ledger::class)->balance(Ledger::escrow($d->order_id));
    $send = fn (User $u, string $decision, ?int $som = null) => $this->actingAs($u)->post("/admin/nizolar/{$d->id}/qaror", ['decision' => $decision, 'buyer_som' => $som, 'justification' => 'Dalillar ko‘rib chiqildi'])->assertSessionHasNoErrors();

    $send($this->mod, 'release');
    $send($this->mod, 'release'); // o‘zini o‘zi tasdiqlay olmaydi
    expect($d->fresh()->status)->not->toBe('resolved')->and(app(Ledger::class)->balance(Ledger::escrow($d->order_id)))->toBe($escrow)
        ->and($admin->notices()->where('kind', 'notify.dispute_second')->exists())->toBeTrue();
    $this->actingAs($admin)->get('/admin/nizolar')->assertInertia(fn ($p) => $p->where('rows.0.second', true)->where('selected.proposal.mine', false)->where('selected.proposal.decision', 'release'));

    $send($admin, 'partial', 1000); // boshqa qaror tasdiq emas, yangi taklif
    $send($this->mod, 'partial', 1001); // summa boshqa: bu ham yangi taklif
    expect($d->fresh()->status)->not->toBe('resolved');
    $send($admin, 'partial', 1001);
    enforceRuling($d);
    expect($d->fresh())->status->toBe('resolved')->refund_tiyin->toBe(100_100)->resolved_by->toBe($admin->id)
        ->and(AuditLog::firstWhere('event', 'dispute.resolved')->meta['proposed_by'])->toBe($this->mod->id);
});

it('holds an announced ruling for 48 hours, then the scheduler carries it out (FUNC-33)', function () {
    $d = adDispute($this);
    $ledger = app(Ledger::class);
    $escrow = $ledger->balance(Ledger::escrow($d->order_id));
    $this->actingAs($this->mod)->post("/admin/nizolar/{$d->id}/qaror", ['decision' => 'release', 'justification' => 'Usta haq, to‘lov chiqariladi'])->assertSessionHasNoErrors();

    expect($d->refresh()->status)->not->toBe('resolved')->and($d->order->fresh()->status)->toBe('disputed')
        ->and($ledger->balance(Ledger::escrow($d->order_id)))->toBe($escrow)
        ->and($this->buyer->notices()->where('kind', 'notify.dispute_ruled')->exists())->toBeTrue();
    // Kutish vaqtida: xodimda ish yo‘q, muddat uzaytirilmaydi, nizoni ochgan taraf yopib qochib keta olmaydi
    $this->get("/admin/nizolar?nizo={$d->id}")->assertInertia(fn ($p) => $p->where('admin.counts.disputes', Dispute::where('status', '!=', 'resolved')->count() - 1)
        ->where('selected.ruling.mine', true)->whereNot('selected.ruling.until', null));
    $this->post("/admin/nizolar/{$d->id}/uzaytirish")->assertSessionHasErrors('decision');
    $this->actingAs($this->buyer)->post("/nizo/{$d->id}/yopish")->assertSessionHasErrors('dispute');
    $this->get("/buyurtma/{$d->order_id}")->assertInertia(fn ($p) => $p->where('order.dispute.ruling.decision', 'release')->whereNot('order.dispute.appealUntil', null));

    $this->travel(47)->hours();
    $this->artisan('orders:tick');
    expect($d->refresh()->status)->not->toBe('resolved')->and($d->escalated_at)->toBeNull();
    $this->travel(2)->hours();
    $this->post("/nizo/{$d->id}/shikoyat", ['body' => 'Endi kech, muddat o‘tdi'])->assertSessionHasErrors('dispute');
    auth()->logout();
    $this->artisan('orders:tick');
    $this->artisan('orders:tick');
    expect($d->refresh())->status->toBe('resolved')->release_tiyin->toBe($escrow)->resolved_by->toBe($this->mod->id)
        ->and($ledger->balance(Ledger::escrow($d->order_id)))->toBe(0)
        ->and(AuditLog::where('event', 'dispute.resolved')->sole()->actor_id)->toBeNull();
});

it('sends an appealed ruling to another staff member, whose decision is final (FUNC-33)', function () {
    $d = adDispute($this);
    $ledger = app(Ledger::class);
    $escrow = $ledger->balance(Ledger::escrow($d->order_id));
    $admin = User::firstWhere('phone', '998901112200');
    $rule = fn (User $u, string $decision) => $this->actingAs($u)->post("/admin/nizolar/{$d->id}/qaror", ['decision' => $decision, 'justification' => 'Dalillar ko‘rib chiqildi']);
    $appeal = fn (User $u, string $body = 'Usta kelmadi, dalillar ko‘rilmagan') => $this->actingAs($u)->post("/nizo/{$d->id}/shikoyat", ['body' => $body]);

    $appeal($this->buyer)->assertSessionHasErrors('dispute'); // hali qaror yo‘q
    $rule($this->mod, 'release')->assertSessionHasNoErrors();
    $appeal(User::firstWhere('phone', '998932104418'))->assertNotFound(); // begona
    $appeal($this->buyer, 'qisqa')->assertSessionHasErrors('body');
    $appeal($this->buyer)->assertSessionHasNoErrors();
    $appeal($this->seller->user)->assertSessionHasErrors('dispute'); // bir nizoda bir marta
    expect($this->seller->user->notices()->where('kind', 'notify.dispute_appealed')->exists())->toBeTrue()
        ->and($admin->notices()->where('kind', 'notify.dispute_review')->exists())->toBeTrue()
        ->and($this->mod->notices()->where('kind', 'notify.dispute_review')->exists())->toBeFalse();

    // E’lon qilingan qaror endi o‘zi bajarilmaydi va birinchi moderator qayta qaror chiqara olmaydi
    $this->travel(47)->hours();
    $this->artisan('orders:tick');
    $rule($this->mod, 'release')->assertSessionHasErrors('decision');
    $this->actingAs($this->buyer)->post("/nizo/{$d->id}/yopish")->assertSessionHasErrors('dispute');
    expect($d->refresh()->status)->not->toBe('resolved')->and($ledger->balance(Ledger::escrow($d->order_id)))->toBe($escrow);
    $this->actingAs($admin)->get("/admin/nizolar?nizo={$d->id}")->assertInertia(fn ($p) => $p->where('selected.appeal.seller', false)->where('selected.ruling.mine', false)->where('selected.ruling.until', null));

    $rule($admin, 'full_refund')->assertSessionHasNoErrors();
    expect($d->refresh())->status->toBe('resolved')->refund_tiyin->toBe($escrow)->resolved_by->toBe($admin->id)
        ->and($d->order->fresh()->status)->toBe('cancelled')
        ->and($ledger->balance(Ledger::escrow($d->order_id)))->toBe(0);
});

it('needs a new staff member plus a second approval for a large appealed sum (FUNC-33, SEC-24)', function () {
    Setting::put('dispute_second_approval_tiyin', 100_00);
    [$admin, $third] = [User::firstWhere('phone', '998901112200'), User::factory()->create()->assignRole('moderator')];
    $d = adDispute($this);
    $service = app(DisputeService::class);
    $rule = fn (User $u, string $decision) => $service->resolve($d, $u, $decision, null, 'Dalillar ko‘rib chiqildi');

    expect($rule($this->mod, 'release'))->toBe('proposed')->and($rule($admin, 'release'))->toBe('announced');
    $service->appeal($d, $this->buyer, 'Qarorga rozi emasman');
    foreach ([$this->mod, $admin] as $first) {
        expect(fn () => $rule($first, 'full_refund'))->toThrow(OrderTransitionException::class);
    }
    expect($rule($third, 'full_refund'))->toBe('proposed') // yakka o‘zi katta pulni harakatlantira olmaydi
        ->and($d->fresh()->status)->not->toBe('resolved')
        ->and($rule($this->mod, 'full_refund'))->toBe('resolved')
        ->and(AuditLog::firstWhere('event', 'dispute.resolved')->meta['proposed_by'])->toBe($third->id);
});

it('gives the seller back the days a dispute stopped the work (FUNC-33)', function () {
    $d = adDispute($this);
    $order = $d->order;
    $order->forceFill(['status_before_dispute' => 'production'])->save();
    $order->stage('production')->update(['due_at' => now()->addDay()]);
    $due = $order->stage('production')->fresh()->due_at;
    app(DisputeService::class)->resolve($d, $this->mod, 'rejected', null, 'Dalil topilmadi');
    $this->travel(49)->hours();
    $this->artisan('orders:tick');
    expect($order->fresh()->status)->toBe('production')
        ->and($order->stage('production')->fresh()->due_at->equalTo($due->addDays(2)))->toBeTrue();
});

it('searches and pages the admin queues (UX-18)', function () {
    foreach (range(1, 31) as $i) {
        SellerReport::create(['seller_id' => $this->seller->id, 'reporter_id' => $this->buyer->id, 'reason' => SellerReport::REASONS[0], 'note' => "n$i"]);
        SupportTicket::create(['phone' => '99890555'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'topic' => 'other', 'body' => "b$i", 'status' => $i === 31 ? 'answered' : 'open']);
    }
    $this->actingAs($this->mod);
    $this->get('/admin/shikoyatlar')->assertInertia(fn ($p) => $p->has('rows', 30)->where('prev', null)->where('next', fn ($u) => str_contains($u, 'page=2')));
    $this->get('/admin/shikoyatlar?page=2')->assertInertia(fn ($p) => $p->has('rows', 1)->where('next', null));
    $this->get('/admin/shikoyatlar?q=Akmal')->assertInertia(fn ($p) => $p->has('rows', 30)->where('next', fn ($u) => str_contains($u, 'q=Akmal')));
    $this->get('/admin/shikoyatlar?q=topilmaydi')->assertInertia(fn ($p) => $p->has('rows', 0));
    // Ochiqlari eng eskisidan, javob berilgani oxirida
    $this->get('/admin/murojaatlar')->assertInertia(fn ($p) => $p->has('rows', 30)->where('rows.0.body', 'b1')->where('rows.29.body', 'b30'));
    $this->get('/admin/murojaatlar?page=2')->assertInertia(fn ($p) => $p->where('rows.0.body', 'b31'));
    $this->get('/admin/murojaatlar?q=5550007')->assertInertia(fn ($p) => $p->has('rows', 1)->where('rows.0.body', 'b7'));
});

it('closes an unfounded dispute without moving money (FUNC-105)', function () {
    $d = adDispute($this);
    $prev = $d->order->status_before_dispute;
    $escrow = app(Ledger::class)->balance(Ledger::escrow($d->order_id));

    $this->actingAs($this->mod)->post("/admin/nizolar/{$d->id}/qaror", ['decision' => 'rejected', 'justification' => 'Dalil topilmadi, ish davom etadi'])->assertSessionHasNoErrors();
    enforceRuling($d);
    expect($d->fresh())->status->toBe('resolved')->resolution->toBe('rejected')->refund_tiyin->toBe(0)->release_tiyin->toBe(0)
        ->and($d->order->fresh()->status)->toBe($prev)
        ->and(app(Ledger::class)->balance(Ledger::escrow($d->order_id)))->toBe($escrow);
    $this->actingAs($d->order->buyer)->get("/buyurtma/{$d->order_id}")->assertOk();
});

it('resolves a dispute without moving into an unfunded stage (FUNC-08, NEW-008)', function () {
    $d = adDispute($this);
    $d->order->forceFill(['status_before_dispute' => 'estimate_approval'])->save(); // keyingi bosqich: production, avansi to‘lanmagan

    // Moderator to‘lanmagan bosqichga o‘tkaza olmaydi, lekin qaror chiqadi: buyurtma nizo bo‘lgan bosqichda qoladi
    app(DisputeService::class)->resolve($d, $this->mod, 'release', null, 'Usta haq');
    enforceRuling($d);
    expect($d->fresh()->status)->toBe('resolved')->and($d->order->fresh()->status)->toBe('estimate_approval')
        ->and($d->order->fresh()->stage('production')->funded_at)->toBeNull();
});

it('reports platform revenue from the ledger and exports xlsx', function () {
    $d = adDispute($this);
    $this->actingAs($this->mod)->post("/admin/nizolar/{$d->id}/qaror", ['decision' => 'release', 'justification' => 'Usta haq, to‘lov chiqariladi']);
    enforceRuling($d);
    $fee = app(Ledger::class)->balance(Ledger::COMMISSION);
    expect($fee)->toBeGreaterThan(0);

    $this->actingAs(User::firstWhere('phone', '998901112200'))->get('/admin/moliya?davr=year')->assertInertia(fn ($p) => $p->component('Admin/Finance')->where('revenue.commission', $fee)->where('total', $fee + $p->toArray()['props']['revenue']['subscriptions'] + $p->toArray()['props']['revenue']['leads']));
    $year = app(AdminFinance::class)->build('year');
    expect($year['months'][5]['amount'])->toBe($year['total']); // oylik grafik ledger yig‘indisi (ARCH-14)
    $res = $this->get('/admin/moliya/eksport.xlsx?davr=year')->assertOk();
    expect(AuditLog::where('event', 'finance.exported')->sole()->meta)->toBe(['period' => 'year']);
    expect($res->headers->get('Content-Disposition'))->toContain('.xlsx');
});

it('counts the request funnel and KPIs for the chosen period and the one before it (FUNC-20, COMP-17)', function () {
    $this->travelTo('2027-06-01 00:00:00');
    $page = app(AdminFinance::class);
    $from = now();
    $sellers = Seller::take(2)->pluck('id');
    $base = ServiceRequest::firstOrFail()->only(['buyer_id', 'furniture_type_id', 'district_id', 'address', 'preferred_date', 'preferred_slot', 'closes_at']);
    // [taklif necha soatda, holat, avans to‘langan, summa]
    foreach ([[null], [2, null], [4, 'cancelled', false, 1], [3, 'production', true, 5], [1, 'closed', true, 100_00], [5, 'closed', true, 300_01]] as $row) {
        [$hours, $status, $paid, $sum] = $row + [null, null, false, 0];
        $req = ServiceRequest::create([...$base, 'created_at' => $from]);
        if ($hours === null) {
            continue;
        }
        $offers = $sellers->map(fn ($id, $i) => Offer::create(['request_id' => $req->id, 'seller_id' => $id, 'price_tiyin' => 1, 'duration_days' => 1, 'warranty_months' => 1, 'created_at' => $from->copy()->addHours($hours + $i)]));
        if ($status) {
            $order = Order::forceCreate(['request_id' => $req->id, 'offer_id' => $offers[0]->id, 'buyer_id' => $req->buyer_id, 'seller_id' => $sellers[0], 'total_tiyin' => $sum, 'commission_bps' => 1000,
                'split_bps' => [3000, 5000, 2000], 'status' => $status, 'created_at' => $from->copy()->addDay(), 'closed_at' => $status === 'closed' ? $from->copy()->addDays(20) : null]);
            $order->stages()->create(['code' => 'advance', 'position' => 1, 'funded_at' => $paid ? now() : null]);
        }
    }
    Dispute::create(['order_id' => $order->id, 'opened_by' => $order->buyer_id, 'reasons' => ['quality'], 'description' => 'x', 'status' => 'new', 'deadline_at' => now()]);

    $to = $from->copy()->addMonth();
    expect($page->funnel($from, $to))->toBe(['requests' => 6, 'offered' => 5, 'selected' => 4, 'paid' => 3, 'closed' => 2])
        ->and($page->kpi($from, $to))->toBe(['closed' => 2, 'turnover' => 400_01, 'avgOrder' => 200_00, 'firstOfferHours' => 3.0, 'cancelledPct' => 25.0, 'disputedPct' => 25.0])
        ->and($page->kpi($to, $to->copy()->addMonth()))->toBe(['closed' => 0, 'turnover' => 0, 'avgOrder' => null, 'firstOfferHours' => null, 'cancelledPct' => null, 'disputedPct' => null]);

    $this->travelTo('2027-06-25');
    $this->actingAs(User::firstWhere('phone', '998901112200'))->get('/admin/moliya?davr=month')->assertInertia(fn ($p) => $p->where('funnel.closed', 2)->where('kpi.now.turnover', 400_01)->has('kpi.prev'));
});

it('exports exact sums with tiyin to xlsx, without rounding', function () {
    $this->partialMock(AdminFinance::class, fn ($m) => $m->shouldReceive('export')->andReturn([
        'period' => 'year', 'revenue' => ['commission' => 38_888_886, 'subscriptions' => 0, 'leads' => 33],
        'escrow' => ['balance' => 233_333_310, 'active' => 1, 'buckets' => ['production' => ['amount' => 233_333_310, 'orders' => 1]]],
        'funnel' => ['requests' => 7], 'kpi' => ['now' => ['turnover' => 1_234_567], 'prev' => ['turnover' => null]],
    ]));
    $file = tempnam(sys_get_temp_dir(), 'fin');
    file_put_contents($file, $this->actingAs(User::firstWhere('phone', '998901112200'))->get('/admin/moliya/eksport.xlsx?davr=year')->assertOk()->streamedContent());
    $reader = new Reader;
    $reader->open($file);
    $values = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $values[] = $row->toArray()[1] ?? null;
        }
    }
    $reader->close();
    unlink($file);
    expect($values)->toContain(388888.86, 0.33, 388889.19, 2333333.1, 7, 12345.67);
});

it('exports the ledger journal with balances for a date range, admins only', function () {
    $admin = User::firstWhere('phone', '998901112200');
    $ledger = app(Ledger::class);
    $this->travelTo('2027-03-10 12:00');
    $ledger->transfer('j-1', 'lead.topup', 'clearing:test', 'seller:999:lead_wallet', 10_050);
    $this->travelTo('2027-04-30 23:59:30');
    $ledger->transfer('j-2', 'lead.topup', 'clearing:test', 'seller:999:lead_wallet', 20_000);
    $this->travelTo('2027-05-01 00:00:00');
    $ledger->transfer('j-3', 'lead.topup', 'clearing:test', 'seller:999:lead_wallet', 777);

    $url = '/admin/moliya/jurnal.xlsx?dan=2027-04-01&gacha=2027-04-30';
    $this->actingAs($this->mod)->get($url)->assertForbidden();
    $this->actingAs($admin)->get('/admin/moliya/jurnal.xlsx?dan=2027-04-30&gacha=2027-04-01')->assertSessionHasErrors('gacha');
    $file = tempnam(sys_get_temp_dir(), 'jur');
    file_put_contents($file, $this->actingAs($admin)->get($url)->assertOk()->streamedContent());
    $reader = new Reader;
    $reader->open($file);
    $sheets = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $sheets[$sheet->getName()][] = $row->toArray();
        }
    }
    $reader->close();
    unlink($file);

    expect($sheets['Jurnal'])->toHaveCount(3)->and(array_column($sheets['Jurnal'], 4))->toBe(['Hisob', 'clearing:test', 'seller:999:lead_wallet']);
    $wallet = collect($sheets['Qoldiqlar'])->firstWhere(0, 'seller:999:lead_wallet');
    $clearing = collect($sheets['Qoldiqlar'])->firstWhere(0, 'clearing:test');
    expect(array_slice($wallet, 2))->toEqual([100.5, 0, 200, 300.5])->and(array_slice($clearing, 2))->toEqual([100.5, 200, 0, 300.5]);
});

it('validates settings and keeps the escrow split at 100%; moderator cannot change them', function () {
    $admin = User::firstWhere('phone', '998901112200');
    $plan = Plan::first();
    $old = $plan->commission_bps;
    $payload = ['second_approval' => 7_000_000, 'split' => [30, 50, 20], 'plans' => [['id' => $plan->id, 'commission' => 6.5]], 'leads' => [['max_budget' => 7000000, 'price' => 21000], ['max_budget' => null, 'price' => 46000]]];
    $this->actingAs($this->mod)->get('/admin/sozlamalar')->assertForbidden();
    $this->actingAs($this->mod)->post('/admin/sozlamalar', $payload)->assertForbidden();
    $this->actingAs($admin)->post('/admin/sozlamalar', [...$payload, 'split' => [30, 50, 30]])->assertSessionHasErrors('split');
    // Nol ulush yoki nol lid narxi ledgerda xato beradi — saqlashda to‘xtatiladi
    $this->actingAs($admin)->post('/admin/sozlamalar', [...$payload, 'split' => [100, 0, 0], 'leads' => [['max_budget' => null, 'price' => 0]]])->assertSessionHasErrors(['split.1', 'split.2', 'leads.0.price']);
    $this->actingAs($admin)->post('/admin/sozlamalar', [...$payload, 'holidays' => ['31.02.2027']])->assertSessionHasErrors('holidays.0');
    $this->actingAs($admin)->post('/admin/sozlamalar', [...$payload, 'holidays' => ['10.03.2027']])->assertSessionHasNoErrors();
    expect(Setting::get('holidays'))->toBe(['2027-03-10']);
    $this->actingAs($admin)->get('/admin/sozlamalar')->assertInertia(fn ($p) => $p->where('holidays', ['10.03.2027']));
    $plans = AuditLog::where('event', 'settings.plans_updated')->sole();
    expect($plans->actor_id)->toBe($admin->id)->and($plans->meta['from'][$plan->id])->toBe($old)->and($plans->meta['to'][$plan->id])->toBe(650);
    $log = AuditLog::where('event', 'setting.updated')->where('meta->key', 'lead_price_matrix')->latest('id')->first();
    expect($log->meta['to'][0]['price'])->toBe(21000)->and($log->meta)->toHaveKey('from')
        ->and($plan->fresh()->commission_bps)->toBe(650)->and(Setting::get('escrow_split_bps'))->toBe([3000, 5000, 2000])
        ->and(Setting::get('lead_price_matrix')[0]['price'])->toBe(21000)->and(Setting::get('dispute_second_approval_tiyin'))->toBe(700_000_000);
});

it('lists refunds for moderators and lets them retry a failed one', function () {
    $d = adDispute($this);
    $this->actingAs($this->mod)->post("/admin/nizolar/{$d->id}/qaror", ['decision' => 'full_refund', 'justification' => 'Xaridor haq, to‘liq qaytariladi']);
    enforceRuling($d);
    $refund = Refund::where('order_id', $d->order_id)->sole();
    $refund->forceFill(['status' => 'failed', 'attempts' => 5, 'error' => 'x'])->save();
    foreach ([$d->order->number => 1, '4562108' => 1, 'topilmaydi' => 0] as $q => $n) {
        $this->actingAs($this->mod)->get('/admin/qaytarishlar?q='.$q)->assertInertia(fn ($p) => $p->has('rows', $n));
    }

    $this->actingAs($this->buyer)->get('/admin/qaytarishlar')->assertForbidden();
    $this->actingAs($this->mod)->get('/admin/qaytarishlar')->assertInertia(fn ($p) => $p->component('Admin/Refunds')->has('rows', 1)->where('rows.0.retry', true)->where('admin.counts.refunds', 1));
    $this->actingAs($this->mod)->post("/admin/qaytarishlar/{$refund->id}/qayta")->assertRedirect();
    expect($refund->refresh()->status)->toBe('pending')->and($refund->attempts)->toBe(0);

    // NEW-010: natijasi noma‘lum qaytarish tasdiqsiz qayta yuborilmaydi
    $refund->forceFill(['status' => 'failed', 'error' => 'Natija noma‘lum: provayder kabinetida tekshiring'])->save();
    $this->actingAs($this->mod)->get('/admin/qaytarishlar')->assertInertia(fn ($p) => $p->where('rows.0.unknown', true));
    $this->actingAs($this->mod)->post("/admin/qaytarishlar/{$refund->id}/qayta")->assertSessionHasErrors('confirm');
    expect($refund->refresh()->status)->toBe('failed');
    $this->actingAs($this->mod)->post("/admin/qaytarishlar/{$refund->id}/qayta", ['confirm' => true])->assertRedirect();
    expect($refund->refresh()->status)->toBe('pending');
});

it('settles a failed refund manually with a note and keeps the ledger balanced', function () {
    $d = adDispute($this);
    $this->actingAs($this->mod)->post("/admin/nizolar/{$d->id}/qaror", ['decision' => 'full_refund', 'justification' => 'Xaridor haq, to‘liq qaytariladi']);
    enforceRuling($d);
    $refund = Refund::where('order_id', $d->order_id)->sole();
    $ledger = app(Ledger::class);
    $before = $ledger->balance(Ledger::REFUNDS);

    $admin = User::firstWhere('phone', '998901112200');
    $this->actingAs($admin)->post("/admin/qaytarishlar/{$refund->id}/qolda", ['note' => 'Bank o‘tkazmasi'])->assertRedirect(); // pending — tegilmaydi
    expect($refund->refresh()->status)->toBe('pending');

    $refund->forceFill(['status' => 'failed'])->save();
    $this->actingAs($this->mod)->post("/admin/qaytarishlar/{$refund->id}/qolda", ['note' => 'Bank o‘tkazmasi 18.12'])->assertForbidden(); // moderator yakka o‘zi yopa olmaydi
    $this->actingAs($admin)->post("/admin/qaytarishlar/{$refund->id}/qolda", ['note' => 'x'])->assertSessionHasErrors('note');
    $this->actingAs($admin)->post("/admin/qaytarishlar/{$refund->id}/qolda", ['note' => 'Bank o‘tkazmasi 18.12'])->assertRedirect();
    expect($refund->refresh()->status)->toBe('refunded')->and($ledger->balance(Ledger::REFUNDS))->toBe($before - $refund->amount_tiyin)
        ->and(AuditLog::where('event', 'refund.manual')->count())->toBe(1);
    $this->actingAs($admin)->post("/admin/qaytarishlar/{$refund->id}/qolda", ['note' => 'Bank o‘tkazmasi 18.12']); // takroran ta’sir qilmaydi
    expect($ledger->balance(Ledger::REFUNDS))->toBe($before - $refund->amount_tiyin);
});

it('lets a logged-in user report a master once, and moderators review it', function () {
    $buyer = User::firstWhere('phone', '998934562108');
    $seller = Seller::firstWhere('brand_name', 'Akmal Mebel');

    $this->post("/ustalar/{$seller->id}/shikoyat", ['reason' => 'fraud'])->assertRedirect('/kirish');
    $this->actingAs($buyer)->post("/ustalar/{$seller->id}/shikoyat", ['reason' => 'nope'])->assertSessionHasErrors('reason');
    $this->actingAs($buyer)->post("/ustalar/{$seller->id}/shikoyat", ['reason' => 'fraud', 'note' => 'Avansni olib g‘oyib bo‘ldi'])->assertSessionHas('status');
    $this->actingAs($buyer)->post("/ustalar/{$seller->id}/shikoyat", ['reason' => 'quality'])->assertSessionHasErrors('reason');
    $this->actingAs(User::find($seller->user_id))->post("/ustalar/{$seller->id}/shikoyat", ['reason' => 'other'])->assertSessionHasErrors('reason');
    expect(SellerReport::count())->toBe(1);

    $this->actingAs($buyer)->get('/admin/shikoyatlar')->assertForbidden();
    $mod = User::firstWhere('phone', '998901112233');
    $this->actingAs($mod)->get('/admin/shikoyatlar')->assertInertia(fn ($p) => $p->component('Admin/Reports')->has('rows', 1)->where('rows.0.open', true)->where('admin.counts.reports', 1));
    $report = SellerReport::sole();
    $buyer->update(['telegram_chat_id' => 4242]);
    $tg = new LogTelegramNotifier;
    app()->instance(TelegramNotifier::class, $tg);
    $this->actingAs($mod)->post("/admin/shikoyatlar/{$report->id}/korildi")->assertRedirect();
    expect($tg->sent)->toHaveCount(1)->and($tg->sent[0]['chat'])->toBe('4242')->and($tg->sent[0]['text'])->toContain('Akmal Mebel');
    $this->post("/admin/shikoyatlar/{$report->id}/korildi"); // takroran bosilsa ikkinchi xabar ketmaydi
    expect($tg->sent)->toHaveCount(1);
    expect($report->fresh()->status)->toBe('reviewed')->and(AuditLog::where('event', 'report.reviewed')->count())->toBe(1);

    // usta tarixni ko‘radi, lekin shikoyat qiluvchi va izohi ochilmaydi
    $mine = $this->actingAs(User::find($seller->user_id))->get('/usta/profil')->viewData('page')['props']['reports'];
    expect($mine)->toHaveCount(1)->and($mine[0])->toHaveKeys(['reason', 'date', 'status'])->and($mine[0]['status'])->toBe('reviewed')
        ->and(json_encode($mine))->not->toContain('Avansni')->not->toContain('reporter');
});

it('publishes a seller certificate only after moderator approval', function () {
    $seller = Seller::firstWhere('brand_name', 'Akmal Mebel');
    $owner = User::find($seller->user_id);
    $this->actingAs($owner)->post('/usta/sertifikatlar', ['title' => 'Egger hamkori', 'issuer' => 'Egger', 'year' => 2024, 'file' => UploadedFile::fake()->image('c.jpg')])->assertSessionHasNoErrors();
    $this->actingAs($owner)->post('/usta/sertifikatlar', ['title' => 'Yomon', 'file' => UploadedFile::fake()->create('x.exe', 10)])->assertSessionHasErrors('file');
    $cert = SellerCertificate::sole();
    auth()->logout();

    $public = fn () => collect($this->get("/ustalar/{$seller->id}")->viewData('page')['props']['certificates']);
    expect($public())->toHaveCount(0);
    $this->get("/ustalar/{$seller->id}/sertifikat/{$cert->id}")->assertNotFound();
    $this->actingAs(User::firstWhere('phone', '998934562108'))->get('/admin/sertifikatlar')->assertForbidden();

    $this->actingAs($this->mod)->get('/admin/sertifikatlar')->assertInertia(fn ($p) => $p->has('rows', 1)->where('admin.counts.certificates', 1));
    $this->get("/admin/sertifikatlar/{$cert->id}/fayl")->assertOk();
    expect(AuditLog::where('event', 'certificate.file_viewed')->where('subject_id', $cert->id)->exists())->toBeTrue(); // SEC-18
    $this->post("/admin/sertifikatlar/{$cert->id}", ['decision' => 'reject'])->assertSessionHasErrors('reason'); // sababsiz rad etib bo‘lmaydi
    $this->post("/admin/sertifikatlar/{$cert->id}", ['decision' => 'reject', 'reason' => 'Rasm xira'])->assertRedirect();
    $reasonFor = fn () => collect($this->actingAs($owner)->get('/usta/profil')->viewData('page')['props']['certificates'])->first()['reason'];
    expect($reasonFor())->toBe('Rasm xira');
    $this->actingAs($this->mod)->post("/admin/sertifikatlar/{$cert->id}", ['decision' => 'approve'])->assertRedirect();
    expect($cert->fresh()->reject_reason)->toBeNull();
    expect(collect($this->actingAs($owner)->get('/usta/profil')->viewData('page')['props']['notices'])->pluck('text')->join(' '))->toContain('Rasm xira')->toContain('tasdiqlandi');
    auth()->logout();

    expect($public())->toHaveCount(1)->and($public()[0]['title'])->toBe('Egger hamkori');
    $this->get("/ustalar/{$seller->id}/sertifikat/{$cert->id}")->assertOk();
    $other = Seller::where('id', '!=', $seller->id)->where('status', 'verified')->first();
    $this->get("/ustalar/{$other->id}/sertifikat/{$cert->id}")->assertNotFound();

    $this->actingAs($owner)->delete("/usta/sertifikatlar/{$cert->id}")->assertRedirect();
    expect(SellerCertificate::count())->toBe(0)->and(AuditLog::where('event', 'seller.certificate_deleted')->sole()->subject_id)->toBe($cert->id);
});

it('filters the masters list to those with an approved certificate', function () {
    $akmal = Seller::firstWhere('brand_name', 'Akmal Mebel');
    $akmal->certificates()->create(['title' => 'Egger', 'status' => 'approved']);
    $akmal->certificates()->create(['title' => 'Kutilmoqda', 'status' => 'pending']);
    Seller::firstWhere('brand_name', 'DreamHouse Mebel')->certificates()->create(['title' => 'Rad', 'status' => 'rejected']);

    $ids = fn (string $q) => collect($this->get('/ustalar'.$q)->viewData('page')['props']['masters'])->pluck('id');
    expect($ids('')->count())->toBeGreaterThan(1)->and($ids('?sertifikat=1')->all())->toBe([$akmal->id]);
});

it('blocks a moderator who is a party to the dispute and a quick re-open after it closed', function () {
    $d = adDispute($this);
    $order = $d->order;
    $service = app(DisputeService::class);

    // Moderator xaridorning o‘zi bo‘lsa — qaror ham, muddatni uzaytirish ham taqiqlanadi
    $buyerMod = $order->buyer;
    expect(fn () => $service->resolve($d, $buyerMod, 'release', null, 'O‘zimga qaror'))->toThrow(OrderTransitionException::class)
        ->and(fn () => $service->extend($d, $buyerMod))->toThrow(OrderTransitionException::class)
        ->and($d->fresh()->status)->not->toBe('resolved');

    // Nizo kelishib yopilgach, 24 soat ichida qayta ochib bo‘lmaydi
    $service->withdraw($d, $order->buyer);
    expect(fn () => $service->open($order->refresh(), $order->buyer, ['quality'], 'Yana nizo ochaman'))->toThrow(OrderTransitionException::class);
    $this->travel(25)->hours();
    expect($service->open($order->refresh(), $order->buyer, ['quality'], 'Endi ochaman, muddat o‘tdi')->exists)->toBeTrue()->and($order->fresh()->status)->toBe('disputed');
});

it('shows the dispute result to the parties and the dispute payout in seller finance (QA2-004, QA2-010)', function () {
    $d = adDispute($this);
    $this->actingAs($this->mod)->post("/admin/nizolar/{$d->id}/qaror", ['decision' => 'release', 'justification' => 'Usta haq, to‘lov chiqariladi'])->assertRedirect();
    enforceRuling($d);
    $order = $d->order->fresh();

    $history = $this->actingAs($this->buyer)->get("/buyurtma/{$order->id}")->viewData('page')['props']['order']['history'];
    $row = collect($history)->first(fn ($h) => str_contains($h['text'], 'Usta haq, to‘lov chiqariladi'));
    expect($row)->not->toBeNull()->and($row['amount'])->toBe((int) $d->fresh()->release_tiyin);

    $fin = $this->actingAs(User::find($this->seller->user_id))->get('/usta/moliya')->viewData('page')['props'];
    $t = collect($fin['transfers'])->firstWhere('stage', 'dispute');
    expect($t['amount'])->toBe((int) $d->fresh()->release_tiyin)->and($t['status'])->toBe('paid')
        ->and($fin['paid']['amount'])->toBeGreaterThanOrEqual($t['amount'] - $t['fee']);
});

it('tells the seller the buyer declined the new price (QA2-006)', function () {
    $order = adDispute($this)->order;
    $flag = fn () => app(SellerOrders::class)->build($this->seller, $order->id)['selected']['revisionDeclined'];
    expect($flag())->toBeFalse();
    AuditLog::record('order.revision_proposed', $order, ['meta' => ['from' => 1, 'to' => 2]]);
    AuditLog::record('order.revision_declined', $order, []);
    expect($flag())->toBeTrue();
});
