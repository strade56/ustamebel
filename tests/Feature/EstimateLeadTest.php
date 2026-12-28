<?php

use App\Console\Commands\SystemCheck;
use App\Domain\Ledger\Ledger;
use App\Domain\Offers\LeadRefundService;
use App\Domain\Offers\OfferService;
use App\Domain\Orders\EscrowService;
use App\Domain\Orders\MeasurementService;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\OrderTransitionException;
use App\Domain\Payments\PaymentService;
use App\Domain\Users\ModerationService;
use App\Http\Presenters\AdminFinance;
use App\Models\Offer;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsSender;
use App\Services\Telegram\LogTelegramNotifier;
use App\Services\Telegram\TelegramNotifier;
use App\Support\StaffAlertHandler;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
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
    $this->app->instance(SmsSender::class, $this->sms = new LogSmsSender);
    $this->app->instance(TelegramNotifier::class, $this->tg = new LogTelegramNotifier);
});

function elMeasured()
{
    $o = app(OrderService::class)->select(test()->offer, test()->buyer);
    app(EscrowService::class)->fund(app(PaymentService::class)->start($o, $o->stage('advance'), test()->buyer, 'payme'));
    $o->refresh();
    app(MeasurementService::class)->submit($o, $o->measurer, [
        'width_mm' => 2400, 'height_mm' => 2600, 'depth_mm' => 600, 'wall_skew_mm' => 0, 'socket_height_mm' => 300, 'plinth_mm' => 80,
        'signer_name' => 'QA_Imzo', 'signed_at' => now(),
    ], ['general' => UploadedFile::fake()->image('a.jpg', 20, 20)], UploadedFile::fake()->image('s.png', 20, 20));

    return $o->refresh();
}

it('waits for the seller to send the estimate before the buyer can approve (FUNC-118)', function () {
    $o = elMeasured();
    $page = "/buyurtma/{$o->id}";
    $this->actingAs($this->buyer)->get($page)->assertInertia(fn ($p) => $p->where('order.actions.approveEstimate', false));
    $this->post("$page/smeta/tasdiq");
    $this->get("$page/smeta.pdf")->assertNotFound();
    expect($o->stage('estimate')->confirmed_at)->toBeNull()
        ->and(app(OrderStateMachine::class)->freeCancel($o, $this->buyer))->toBeTrue()
        ->and(UserNotice::where('user_id', $this->buyer->id)->where('kind', 'like', '%measured')->exists())->toBeFalse();
    expect(fn () => app(EscrowService::class)->sendEstimate($o, $this->buyer, $o->total_tiyin))->toThrow(OrderTransitionException::class);

    // Usta 24 soat yubormasa bir marta eslatma
    $this->travel(25)->hours();
    $this->artisan('orders:tick');
    $this->artisan('orders:tick');
    expect(UserNotice::where('user_id', $this->seller->user_id)->where('kind', 'like', '%estimate_due')->count())->toBe(1);

    $url = "/usta/buyurtmalar/{$o->id}/smeta";
    $this->actingAs($this->seller->user)->get("/usta/buyurtmalar?buyurtma={$o->id}")->assertInertia(fn ($p) => $p->where('selected.estimateDraft', true)->where('selected.canRevise', false));
    $this->post($url, ['price' => intdiv($o->total_tiyin, 100), 'note' => 'LDSP 18 mm <b>'])->assertSessionHas('status');
    $this->post($url, ['price' => 5_000_000])->assertSessionHasErrors('order');

    $this->actingAs($this->buyer)->get($page)->assertInertia(fn ($p) => $p->where('order.actions.approveEstimate', true)->where('order.actions.revision', null)->where('order.estimateNote', 'LDSP 18 mm <b>'));
    $this->get("$page/smeta.pdf")->assertOk();
    $this->post("$page/smeta/tasdiq");
    expect($o->stage('estimate')->confirmed_at)->not->toBeNull();
});

it('turns a changed estimate price into an offer the buyer must accept', function () {
    $o = elMeasured();
    $old = $o->total_tiyin;
    $this->actingAs($this->seller->user)->post("/usta/buyurtmalar/{$o->id}/smeta", ['price' => intdiv($old, 100) + 500_000])->assertSessionHas('status');
    expect($o->refresh()->total_tiyin)->toBe($old)->and($o->proposed_total_tiyin)->toBe($old + 50_000_000);
    expect(view('pdf.estimate', ['order' => $o, 'dims' => null, 'total' => '', 'stages' => []])->render())->toContain('yangi narx');
    app(EscrowService::class)->acceptRevision($o, $this->buyer);
    expect($o->refresh()->total_tiyin)->toBe($old + 50_000_000);
});

it('does not send the estimate when the price is below the advance', function () {
    $o = elMeasured();
    $this->actingAs($this->seller->user)->post("/usta/buyurtmalar/{$o->id}/smeta", ['price' => 100_000])->assertSessionHasErrors('order');
    expect($o->stage('estimate')->status)->toBe('active');
});

it('keeps an unsent estimate unsent through a dispute', function () {
    $o = elMeasured();
    $m = app(OrderStateMachine::class);
    $m->transition($o, 'disputed', $this->buyer);
    $m->transition($o, 'estimate_approval', $this->buyer);
    expect($o->stage('estimate')->status)->toBe('active');
});

function elLead(): Offer
{
    $req = test()->offer->request->replicate(['number', 'offers_count', 'offers_seen_at', 'expiry_reminded_at']);
    $req->fill(['status' => 'open', 'offers_count' => 0, 'closes_at' => now()->addDay()])->save();

    return app(OfferService::class)->submit(test()->seller, $req->fresh(), ['price_tiyin' => 900_000_000, 'duration_days' => 20]);
}

it('returns the lead fee once when the buyer never opened the offer (COMP-12)', function () {
    ServiceRequest::query()->update(['offers_seen_at' => now()]); // seed lidlari hisobga kirmasin
    $ledger = app(Ledger::class);
    $wallet = Ledger::leadWallet($this->seller->id);
    $before = $ledger->balance($wallet);
    $revenue = app(AdminFinance::class)->revenue(now()->subDays(5), now()->addDay())['leads'];
    $unseen = elLead();
    $seen = elLead();
    $withdrawn = elLead();
    $withdrawn->update(['status' => 'withdrawn']);
    $price = $unseen->lead->price_tiyin;
    $this->travel(1)->minutes();
    $this->actingAs($this->buyer)->get("/sorov/{$seen->request_id}/takliflar")->assertOk();

    $this->travel(70)->hours();
    $this->artisan('requests:close');
    expect($unseen->lead->refresh()->refunded_at)->toBeNull();

    $this->travel(3)->hours();
    $this->artisan('requests:close');
    $this->artisan('requests:close');
    expect($unseen->lead->refresh()->refunded_at)->not->toBeNull()
        ->and($seen->lead->refresh()->refunded_at)->toBeNull()
        ->and($withdrawn->lead->refresh()->refunded_at)->toBeNull()
        ->and($ledger->balance($wallet))->toBe($before - 2 * $price)
        ->and(app(AdminFinance::class)->revenue(now()->subDays(5), now()->addDay())['leads'])->toBe($revenue + 2 * $price)
        ->and($this->seller->notices()->where('kind', 'lead_refunded_unseen')->count())->toBe(1);
    $this->artisan('ledger:verify')->assertSuccessful();
});

it('returns lead fees when the buyer behind the request is blocked', function () {
    $fake = User::factory()->create(['phone' => '998900000077']);
    $offer = elLead();
    ServiceRequest::whereKey($offer->request_id)->update(['buyer_id' => $fake->id, 'offers_seen_at' => now()->addMinute()]);
    app(ModerationService::class)->block($fake, $this->mod, 'soxta so‘rov');
    expect($offer->lead->refresh()->refunded_at)->not->toBeNull();
    app(LeadRefundService::class)->refundBlocked($fake);
    expect($this->seller->notices()->where('kind', 'lead_refunded_blocked')->count())->toBe(1);
});

it('takes a deletion request and lets only an admin carry it out (SEC-23)', function () {
    $user = User::factory()->create(['phone' => '998900000078', 'name' => 'QA_Ochirish']);
    $this->actingAs($user)->post('/hisob/ochirish')->assertSessionHas('status');
    $this->post('/hisob/ochirish');
    $this->get('/hisob')->assertInertia(fn ($p) => $p->where('account.deletionRequested', true));
    $ticket = SupportTicket::sole();
    $this->post("/admin/murojaatlar/{$ticket->id}/anonim")->assertForbidden();
    $other = SupportTicket::create(['topic' => 'other', 'body' => 'Oddiy savol', 'user_id' => $user->id, 'phone' => $user->phone]);

    $this->mod->syncRoles('moderator');
    $this->actingAs($this->mod->fresh())->post("/admin/murojaatlar/{$ticket->id}/anonim")->assertForbidden();
    $this->mod->syncRoles('admin');
    $this->actingAs($this->mod->fresh())->post("/admin/murojaatlar/{$other->id}/anonim")->assertNotFound();
    $this->post("/admin/murojaatlar/{$ticket->id}/anonim")->assertSessionHas('status');
    expect($user->refresh()->phone)->not->toBe('998900000078')->and($user->name)->not->toBe('QA_Ochirish')->and(SupportTicket::count())->toBe(0);
});

it('refuses deletion while the seller still has money on the balance', function () {
    app(Ledger::class)->transfer('qa-balance', 'qa', Ledger::clearing('payme'), Ledger::sellerBalance($this->seller->id), 1_000_000);
    $this->artisan('user:anonymize', ['phone' => $this->seller->user->phone])->assertFailed();
    expect($this->seller->user->refresh()->name)->not->toBe('O‘chirilgan foydalanuvchi');
});

it('sends critical log entries to the staff chat once and never the context (ARCH-21)', function () {
    config(['logging.channels.staff' => ['driver' => 'monolog', 'level' => 'critical', 'handler' => StaffAlertHandler::class, 'handler_with' => ['chatId' => '-100']]]);
    $log = Log::channel('staff');
    $log->error('oddiy xato');
    $log->critical('pul mos emas', ['ip' => '10.1.1.1']);
    $log->critical('pul mos emas');
    expect($this->tg->sent)->toHaveCount(1)->and(json_encode($this->tg->sent, JSON_UNESCAPED_UNICODE))->toContain('pul mos emas')->not->toContain('10.1.1.1');

    $this->app->instance(TelegramNotifier::class, new class implements TelegramNotifier
    {
        public function send(string $chatId, string $text): void
        {
            throw new RuntimeException('tarmoq yo‘q');
        }
    });
    $log->critical('boshqa xato'); // yuborilmasa ham asosiy amal davom etadi
});

it('reports a stale or missing backup (ARCH-24)', function () {
    config(['services.backup.marker' => $marker = tempnam(sys_get_temp_dir(), 'bk')]);
    $this->artisan('system:check')->assertSuccessful();
    touch($marker, now()->subHours(SystemCheck::BACKUP_HOURS + 1)->timestamp);
    clearstatcache();
    $this->artisan('system:check')->assertFailed();
    unlink($marker);
    $this->artisan('system:check')->assertFailed();
});

it('reports a stuck queue and a dead scheduler', function () {
    Log::spy();
    Queue::shouldReceive('creationTimeOfOldestPendingJob')->andReturn(now()->subMinutes(3)->timestamp, now()->subHour()->timestamp);
    $this->artisan('system:check')->assertSuccessful();
    $this->artisan('system:check')->assertFailed();
    Log::shouldHaveReceived('critical')->once();

    $this->get('/up')->assertOk();
    Cache::forever(SystemCheck::HEARTBEAT, now()->subHour()->timestamp);
    $this->get('/up')->assertStatus(500);
});
