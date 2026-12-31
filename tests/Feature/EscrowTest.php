<?php

use App\Console\Commands\OrderTimers;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\LedgerAccount;
use App\Domain\Ledger\LedgerException;
use App\Domain\Orders\DisputeService;
use App\Domain\Orders\EscrowService;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\OrderTransitionException;
use App\Domain\Payments\PaymentService;
use App\Domain\Payouts\PayoutFailed;
use App\Domain\Payouts\PayoutProvider;
use App\Domain\Payouts\UnconfiguredPayoutProvider;
use App\Domain\Refunds\RefundProvider;
use App\Domain\Refunds\RefundService;
use App\Domain\Refunds\UnconfiguredRefundProvider;
use App\Domain\Users\UserNotifier;
use App\Jobs\SendOrderNotification;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Message;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Refund;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\Sms\SmsSender;
use App\Services\Telegram\LogTelegramNotifier;
use App\Services\Telegram\TelegramNotifier;
use App\Support\Money;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->buyer = User::firstWhere('phone', '998934562108');
    $req = ServiceRequest::where('buyer_id', $this->buyer->id)->where('status', 'open')->get()->filter(fn (ServiceRequest $r) => str_starts_with($r->address, 'Chilonzor'))->sole();
    $this->akmal = Seller::firstWhere('brand_name', 'Akmal Mebel'); // Pro: 5% komissiya
    $offer = Offer::where('request_id', $req->id)->where('seller_id', $this->akmal->id)->sole();
    $this->order = app(OrderService::class)->select($offer, $this->buyer);
    $this->escrow = app(EscrowService::class);
    $this->ledger = app(Ledger::class);
    $this->payments = app(PaymentService::class);
});

function payStage(Order $order, string $code, string $provider = 'payme', ?int $months = null): Payment
{
    $payment = test()->payments->start($order, $order->stage($code), $order->buyer, $provider, $months);
    test()->escrow->fund($payment);

    return $payment;
}

/** O‘lchash tugadi, smeta tasdiqlashga yuborildi (usta). */
function toEstimate(Order $order): void
{
    payStage($order, 'advance');
    app(OrderStateMachine::class)->transition($order->refresh(), 'estimate_approval', $order->measurer);
}

function evidence(Order $order): void
{
    foreach (['photo', 'act_pdf'] as $kind) {
        $order->stage('installation')->evidence()->create(['uploaded_by' => $order->seller->user_id, 'kind' => $kind]);
    }
}

/** Σ debet-normal = Σ kredit-normal: ledger umumiy balansi. */
function ledgerBalanced(): bool
{
    $sum = fn (string $side) => (int) LedgerAccount::where('normal_side', $side)->sum('balance_tiyin');

    return $sum('debit') === $sum('credit');
}

describe('escrow flow', function () {
    it('walks the whole order and moves money per PLAN §3', function () {
        $o = $this->order;
        $escrow = Ledger::escrow($o->id);
        $seller = Ledger::sellerBalance($this->akmal->id);
        $commissionBefore = $this->ledger->balance(Ledger::COMMISSION);

        payStage($o, 'advance');
        expect($o->refresh()->status)->toBe('measuring')
            ->and($this->ledger->balance($escrow))->toBe(Money::fromSom(2_580_000))
            ->and($this->ledger->balance('clearing:payme'))->toBeGreaterThanOrEqual(Money::fromSom(2_580_000));

        app(OrderStateMachine::class)->transition($o, 'estimate_approval', $o->measurer);
        $this->escrow->approveEstimate($o, $this->buyer);
        // Avans ustaga: 2 580 000 dan 5% = 129 000 komissiya
        expect($this->ledger->balance($escrow))->toBe(0)
            ->and($this->ledger->balance($seller))->toBe(Money::fromSom(2_580_000 - 129_000))
            ->and($o->refresh()->status)->toBe('estimate_approval')
            ->and($o->stage('production')->status)->toBe('awaiting_funding');

        payStage($o, 'production', 'click');
        expect($o->refresh()->status)->toBe('production')->and($this->ledger->balance($escrow))->toBe(Money::fromSom(4_300_000));

        $this->escrow->submit($o, $this->akmal->user, 'Korpus yig‘ildi');
        expect($o->stage('production')->status)->toBe('awaiting_confirmation');
        $this->escrow->confirm($o, $o->stage('production'), $this->buyer);
        // PLAN misoli: 4 300 000 dan Pro 5% = 215 000
        expect($this->ledger->balance($seller))->toBe(Money::fromSom(2_451_000 + 4_085_000))
            ->and($o->stage('installation')->status)->toBe('awaiting_funding');

        payStage($o, 'installation');
        expect($o->refresh()->status)->toBe('installation');
        evidence($o);
        app(OrderStateMachine::class)->transition($o, 'acceptance', $this->akmal->user);
        $this->escrow->confirm($o, $o->stage('acceptance'), $this->buyer);

        $fees = Money::fromSom(129_000 + 215_000 + 86_000);
        expect($o->refresh()->status)->toBe('closed')
            ->and($this->ledger->balance($escrow))->toBe(0)
            ->and($this->ledger->balance($seller))->toBe(Money::fromSom(8_600_000) - $fees)
            ->and($this->ledger->balance(Ledger::COMMISSION) - $commissionBefore)->toBe($fees)
            ->and(ledgerBalanced())->toBeTrue()
            ->and(AuditLog::where('event', 'order.stage_released')->where('subject_id', $o->id)->count())->toBe(3);
    });

    it('funds every remaining stage at once with an installment', function () {
        $o = $this->order;
        $p = payStage($o, 'advance', 'installment', 6);

        expect($p->amount_tiyin)->toBe($o->total_tiyin)
            ->and($p->stage_codes)->toBe(['advance', 'production', 'installation'])
            ->and($this->ledger->balance(Ledger::escrow($o->id)))->toBe($o->total_tiyin);

        app(OrderStateMachine::class)->transition($o->refresh(), 'estimate_approval', $o->measurer);
        $this->escrow->approveEstimate($o, $this->buyer);
        expect($o->refresh()->status)->toBe('production'); // ishlab chiqarish puli allaqachon escrowda
    });

    it('computes installment monthly amounts like the preview', function () {
        expect($this->payments->installmentPlan(Money::fromSom(8_600_000)))->toBe([
            3 => Money::fromSom(2_960_000), 6 => Money::fromSom(1_520_000), 12 => Money::fromSom(790_000),
        ]);
    });

    it('is idempotent when the same payment is funded twice', function () {
        $p = payStage($this->order, 'advance');
        $this->escrow->fund($p);

        expect($this->ledger->balance(Ledger::escrow($this->order->id)))->toBe(Money::fromSom(2_580_000))
            ->and(AuditLog::where('event', 'order.stage_funded')->count())->toBe(1);
    });

    it('rounds commission half up and skips a zero fee line', function () {
        $o = $this->order;
        $stage = $o->stage('advance');
        $this->ledger->transfer('t-edge', 'stage.funded', 'clearing:payme', Ledger::escrow($o->id), 21);

        $stage->update(['amount_tiyin' => 11]); // 11 × 5% = 0,55 → 1
        $this->escrow->release($o, $stage);
        expect($this->ledger->balance(Ledger::sellerBalance($this->akmal->id)))->toBe(10);

        $other = $o->stage('production');
        $other->update(['amount_tiyin' => 9]); // 9 × 5% = 0,45 → 0: komissiya qatori yo‘q
        $this->escrow->release($o, $other);
        expect($this->ledger->balance(Ledger::sellerBalance($this->akmal->id)))->toBe(19)
            ->and($this->ledger->balance(Ledger::escrow($o->id)))->toBe(1);
    });

    it('never releases more than escrow holds', function () {
        expect(fn () => $this->escrow->release($this->order, $this->order->stage('advance')))->toThrow(LedgerException::class);
        expect($this->ledger->balance(Ledger::sellerBalance($this->akmal->id)))->toBe(0);
    });

    it('lets the buyer cancel before the advance is paid, once', function () {
        $o = $this->order;
        $this->post("/buyurtma/{$o->id}/bekor")->assertRedirect('/kirish');
        $this->actingAs(User::firstWhere('phone', '998932104418'))->post("/buyurtma/{$o->id}/bekor")->assertNotFound();
        expect($o->fresh()->status)->toBe('awaiting_advance');

        $this->actingAs($this->buyer)->post("/buyurtma/{$o->id}/bekor")->assertRedirect()->assertSessionHas('status');
        expect($o->fresh()->status)->toBe('cancelled')->and(ledgerBalanced())->toBeTrue();
        $this->post("/buyurtma/{$o->id}/bekor")->assertSessionHasErrors('order');
    });

    it('keeps the order when the advance arrives just before the timeout, and refunds money that lands on a cancelled order (ARCH-26)', function () {
        $stale = Order::findOrFail($this->order->id); // taymer eski nusxani ushlab turibdi
        payStage($this->order, 'advance');
        $this->escrow->cancelUnpaid($stale);
        expect($this->order->refresh()->status)->toBe('measuring');

        $late = $this->order->payments()->forceCreate(['order_stage_id' => $this->order->stage('production')->id, 'provider' => 'payme', 'amount_tiyin' => 5_000_000, 'stage_codes' => ['production'], 'status' => 'pending']);
        $d = app(DisputeService::class)->open($this->order, $this->buyer, ['quality'], 'Kelishmovchilik');
        app(DisputeService::class)->resolve($d, User::factory()->create()->assignRole('moderator'), 'full_refund', null, 'Xaridor haq');
        $this->escrow->fund($late);
        expect($this->ledger->balance(Ledger::escrow($this->order->id)))->toBe(0)
            ->and(Refund::where('payment_id', $late->id)->value('amount_tiyin'))->toBe(5_000_000);
    });

    it('refuses a one-sided cancel once the seller has been paid', function () {
        toEstimate($this->order);
        $this->escrow->approveEstimate($this->order, $this->buyer);
        $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/bekor")->assertSessionHasErrors('order');
        expect($this->order->fresh()->status)->not->toBe('cancelled');
    });

    it('never uses the fake payout provider in production', function () {
        app()->detectEnvironment(fn () => 'production');
        $provider = app(PayoutProvider::class);
        app()->detectEnvironment(fn () => 'testing');

        expect($provider)->toBeInstanceOf(UnconfiguredPayoutProvider::class)
            ->and(fn () => $provider->send(new Payout))->toThrow(PayoutFailed::class);

        // Provayder yo‘q: kunlik yechish hech narsa yozmaydi (NEW-007)
        app()->instance(PayoutProvider::class, $provider);
        $this->artisan('payouts:daily')->assertSuccessful();
        expect(Payout::count())->toBe(0);
    });

    it('answers a friendly error instead of 500 when the payment provider is not configured', function () {
        config(['payments.sandbox' => false]);
        $o = $this->order;

        $this->actingAs($this->buyer)->post("/buyurtma/{$o->id}/tolov/advance", ['provider' => 'installment', 'months' => 6])
            ->assertSessionHasErrors('payment');
        // Provayder oldindan tekshiriladi: yangi Payment ochilmaydi, eski faol to‘lov bekor qilinmaydi
        expect(Payment::where('order_id', $o->id)->count())->toBe(0);
        $this->actingAs($this->buyer)->get("/buyurtma/{$o->id}/tolov/advance")
            ->assertInertia(fn ($p) => $p->where('installment.available', false));
    });

    it('refunds the advance when the buyer rejects the estimate', function () {
        toEstimate($this->order);
        $refundsBefore = $this->ledger->balance(Ledger::REFUNDS);
        $this->escrow->rejectEstimate($this->order, $this->buyer, 'qimmat');

        expect($this->order->refresh()->status)->toBe('cancelled')
            ->and($this->ledger->balance(Ledger::escrow($this->order->id)))->toBe(0)
            ->and($this->ledger->balance(Ledger::REFUNDS) - $refundsBefore)->toBe(Money::fromSom(2_580_000));
    });

    it('queues the refund per payment and sends it to the provider only in process()', function () {
        toEstimate($this->order);
        $this->escrow->rejectEstimate($this->order, $this->buyer, 'qimmat');
        $refund = Refund::where('order_id', $this->order->id)->sole();
        $amount = Money::fromSom(2_580_000);
        $refundsBefore = $this->ledger->balance(Ledger::REFUNDS) - $amount;
        $clearingBefore = $this->ledger->balance(Ledger::clearing('payme'));

        expect($refund->status)->toBe('pending')->and($refund->amount_tiyin)->toBe($amount);

        expect(app(RefundService::class)->processPending())->toBe(1);
        expect($refund->refresh()->status)->toBe('refunded')->and($refund->external_ref)->not->toBeNull()
            ->and($this->ledger->balance(Ledger::REFUNDS))->toBe($refundsBefore)
            ->and($this->ledger->balance(Ledger::clearing('payme')))->not->toBe($clearingBefore);
        expect(app(RefundService::class)->processPending())->toBe(0);
    });

    it('keeps the refund pending when the provider fails and gives up after the attempt limit', function () {
        toEstimate($this->order);
        $this->escrow->rejectEstimate($this->order, $this->buyer);
        $service = new RefundService($this->ledger, new UnconfiguredRefundProvider, app(UserNotifier::class));

        foreach (range(1, RefundService::MAX_ATTEMPTS) as $i) {
            expect($service->processPending())->toBe(0);
        }
        $refund = Refund::where('order_id', $this->order->id)->sole();
        expect($refund->status)->toBe('failed')->and($refund->attempts)->toBe(RefundService::MAX_ATTEMPTS)
            ->and($this->ledger->balance(Ledger::REFUNDS))->toBe($refund->amount_tiyin);
    });

    it('lets only the buyer approve and only at the right moment', function () {
        expect(fn () => $this->escrow->approveEstimate($this->order, $this->buyer))
            ->toThrow(fn (OrderTransitionException $e) => expect($e->key)->toBe('order.error.transition'));
        toEstimate($this->order);
        expect(fn () => $this->escrow->approveEstimate($this->order, $this->akmal->user))
            ->toThrow(fn (OrderTransitionException $e) => expect($e->key)->toBe('order.error.role'));
        expect(fn () => $this->payments->start($this->order, $this->order->stage('production'), $this->buyer, 'payme'))
            ->toThrow(OrderTransitionException::class); // smeta tasdiqlanmaguncha to‘lab bo‘lmaydi
    });
});

describe('disputes', function () {
    it('freezes escrow, keeps evidence and resumes when the buyer withdraws', function () {
        Storage::fake('local');
        $o = $this->order;
        toEstimate($o);
        $this->escrow->approveEstimate($o, $this->buyer);
        payStage($o, 'production');
        $this->escrow->submit($o->refresh(), $this->akmal->user);

        $this->actingAs($this->buyer)->post("/buyurtma/{$o->id}/nizo", [
            'reasons' => ['quality', 'size_mismatch'],
            'description' => 'Eshik 4 mm qiyshiq, yopilmayapti.',
            'files' => [UploadedFile::fake()->image('eshik.jpg')],
        ])->assertRedirect("/buyurtma/{$o->id}")->assertSessionHas('status');

        $d = Dispute::sole();
        expect($o->refresh()->status)->toBe('disputed')
            ->and($d->number)->toBe('N-'.(1092 + $d->id))
            ->and($d->frozen_tiyin)->toBe(Money::fromSom(4_300_000))
            ->and($o->stage('production')->status)->toBe('disputed')
            ->and(LedgerAccount::firstWhere('code', Ledger::escrow($o->id))->frozen_at)->not->toBeNull();
        expect(fn () => $this->escrow->release($o, $o->stage('production')))->toThrow(LedgerException::class);

        $this->actingAs($this->akmal->user)->post("/nizo/{$d->id}/dalil", ['body' => 'Eshikni sozlaymiz'])->assertRedirect();
        $this->actingAs($this->akmal->user)->post("/nizo/{$d->id}/yopish")->assertSessionHasErrors('dispute');
        expect($d->events()->pluck('type')->all())->toBe(['opened', 'seller_reply']);

        $this->actingAs($this->buyer)->post("/nizo/{$d->id}/yopish")->assertRedirect();
        expect($o->refresh()->status)->toBe('production')
            ->and($o->stage('production')->status)->toBe('awaiting_confirmation')
            ->and($d->refresh()->resolution)->toBe('withdrawn')
            ->and(LedgerAccount::firstWhere('code', Ledger::escrow($o->id))->frozen_at)->toBeNull();
    });

    it('lets only the party that opened the dispute close it', function () {
        $o = $this->order;
        toEstimate($o);
        $d = app(DisputeService::class)->open($o->refresh(), $this->akmal->user, ['quality'], 'Xaridor smetani asossiz rad etyapti');

        $this->actingAs($this->buyer)->get("/buyurtma/{$o->id}")->assertInertia(fn ($p) => $p->where('order.dispute.mine', false));
        $this->post("/nizo/{$d->id}/yopish")->assertSessionHasErrors('dispute');
        expect($o->refresh()->status)->toBe('disputed')->and($d->refresh()->status)->not->toBe('resolved');

        Queue::fake();
        $this->actingAs($this->akmal->user)->post("/nizo/{$d->id}/yopish")->assertSessionHasNoErrors();
        expect($o->refresh()->status)->toBe('estimate_approval')->and($d->refresh()->resolved_by)->toBe($this->akmal->user_id);
        Queue::assertPushed(SendOrderNotification::class, fn ($job) => $job->userId === $this->buyer->id);
    });

    it('does not pay a stage twice after a dispute release (QA2-001)', function () {
        $o = $this->order;
        toEstimate($o);
        $this->escrow->approveEstimate($o, $this->buyer);
        payStage($o, 'production');
        $this->escrow->submit($o->refresh(), $this->akmal->user);
        $d = app(DisputeService::class)->open($o->refresh(), $this->buyer, ['quality'], 'Eshik qiyshiq, tuzatish kerak');
        $seller = Ledger::sellerBalance($this->akmal->id);

        app(DisputeService::class)->resolve($d, User::firstWhere('phone', '998901112233'), 'release', null, 'Usta haq');
        $paid = $this->ledger->balance($seller);
        expect($this->ledger->balance(Ledger::escrow($o->id)))->toBe(0)->and($o->refresh()->status)->toBe('production');

        // Xaridor tasdiqlaydi: escrow bo‘sh, lekin 500 emas — pul ikkinchi marta o‘tmaydi, buyurtma davom etadi
        $stage = $o->stage('production');
        if ($stage->status !== 'awaiting_confirmation') {
            $this->escrow->submit($o, $this->akmal->user);
        }
        // Tasdiq oynasi «pul ustaga o‘tadi» demasligi uchun (QA3-001)
        $this->actingAs($this->buyer)->get("/buyurtma/{$o->id}")->assertInertia(fn ($p) => $p->where('order.stages.3.settled', true)->where('order.stages.4.settled', false));
        $this->escrow->confirm($o->refresh(), $o->stage('production'), $this->buyer);

        expect($this->ledger->balance($seller))->toBe($paid)
            ->and($o->stage('production')->status)->toBe('confirmed')
            ->and($o->stage('installation')->status)->toBe('awaiting_funding')
            ->and(AuditLog::where('event', 'order.stage_settled')->count())->toBe(1)
            ->and(ledgerBalanced())->toBeTrue();
    });

    it('validates the dispute form and hides it from strangers', function () {
        payStage($this->order, 'advance');
        $this->actingAs($this->buyer)->post("/buyurtma/{$this->order->id}/nizo", ['reasons' => ['nope'], 'description' => 'x'])
            ->assertSessionHasErrors(['reasons.0', 'description']);
        $this->actingAs(User::firstWhere('phone', '998932104418'))->get("/buyurtma/{$this->order->id}/nizo")->assertNotFound();
        $this->actingAs($this->buyer)->get("/buyurtma/{$this->order->id}/nizo")->assertOk();
    });
});

describe('timers', function () {
    it('does not blame the seller for days the buyer spent approving and paying (FUNC-115)', function () {
        toEstimate($this->order);
        $deadline = $this->order->refresh()->deadline_at;
        $due = $this->order->stage('installation')->due_at;
        DB::table('order_stages')->where('order_id', $this->order->id)->where('code', 'estimate')->update(['due_at' => now()->addDay()]);
        $this->travel(4)->days();
        $this->artisan(OrderTimers::class);
        expect($this->order->refresh()->is_late)->toBeFalse(); // xaridor tasdig‘i kutilmoqda

        $this->escrow->approveEstimate($this->order, $this->buyer);
        payStage($this->order->refresh(), 'production');
        expect($this->order->refresh()->status)->toBe('production')
            ->and($this->order->deadline_at->toDateString())->toBe($deadline->copy()->addDays(4)->toDateString())
            ->and($this->order->stage('installation')->due_at->toDateString())->toBe($due->copy()->addDays(4)->toDateString());

        $this->travelTo($this->order->stage('production')->due_at->copy()->addDays(2));
        $this->artisan(OrderTimers::class);
        expect($this->order->refresh()->is_late)->toBeTrue(); // usta o‘zi kechiksa, belgi qoladi
    });

    it('cancels an unpaid order after 24 hours', function () {
        $this->travel(25)->hours();
        $this->artisan(OrderTimers::class)->assertSuccessful();

        expect($this->order->refresh()->status)->toBe('cancelled');
    });

    it('assigns a measurer later to an order that was left without one (FUNC-13)', function () {
        DB::table('orders')->where('id', $this->order->id)->update(['status' => 'measuring', 'measurer_id' => null]);
        User::role('measurer')->get()->each(fn (User $u) => $u->removeRole('measurer')); // hech kim yo‘q
        $this->artisan(OrderTimers::class);
        expect($this->order->refresh()->measurer_id)->toBeNull();
        $measurer = User::factory()->create(['phone' => '998900000777'])->assignRole('measurer');

        $this->artisan(OrderTimers::class)->assertSuccessful();

        expect($this->order->refresh()->measurer_id)->toBe($measurer->id);
    });

    it('reminds the buyer once to review a closed order after two days', function () {
        $tg = new LogTelegramNotifier;
        app()->instance(TelegramNotifier::class, $tg);
        $this->buyer->update(['telegram_chat_id' => '321']);
        DB::table('orders')->where('id', $this->order->id)->update(['status' => 'closed', 'closed_at' => now()->subDay()]);

        $this->artisan(OrderTimers::class);
        expect($tg->sent)->toHaveCount(0);

        DB::table('orders')->where('id', $this->order->id)->update(['closed_at' => now()->subDays(3)]);
        $this->artisan(OrderTimers::class);
        $this->artisan(OrderTimers::class);
        expect($tg->sent)->toHaveCount(1)->and($tg->sent[0]['text'])->toContain("/buyurtma/{$this->order->id}/sharh");
    });

    /** Usta ishni topshirdi; xaridor yangi shartlarga rozi. */
    function submitted(string $code): Order
    {
        test()->buyer->forceFill(['consent_version' => User::CONSENT_VERSION])->save();
        $o = test()->order;
        toEstimate($o);
        test()->escrow->approveEstimate($o->refresh(), test()->buyer);
        payStage($o->refresh(), 'production');
        test()->escrow->submit($o->refresh(), test()->akmal->user);
        if ($code === 'acceptance') {
            test()->escrow->confirm($o->refresh(), $o->stage('production'), test()->buyer);
            payStage($o->refresh(), 'installation');
            evidence($o);
            test()->escrow->submit($o->refresh(), test()->akmal->user);
        }

        return $o->refresh();
    }

    function tickAt(Order $o, string $code, int $hours): Order
    {
        test()->travelTo($o->stage($code)->submitted_at->copy()->addHours($hours));
        test()->artisan(OrderTimers::class);
        test()->artisan(OrderTimers::class);

        return $o->refresh();
    }

    it('does not remind the buyer about a cancelled order', function () {
        toEstimate($this->order);
        $this->escrow->cancel($this->order->refresh(), $this->buyer);
        Queue::fake();
        tickAt($this->order->refresh(), 'estimate', 80);
        Queue::assertNothingPushed();
    });

    it('confirms delivered work after 7 silent days, with two warnings (COMP-14)', function (string $code, string $paid, string $status) {
        $o = submitted($code);
        Queue::fake();
        $keys = fn () => Queue::pushed(SendOrderNotification::class, fn ($j) => $j->userId === $this->buyer->id)->map(fn ($j) => $j->key)->values()->all();
        $before = $this->ledger->balance(Ledger::sellerBalance($this->akmal->id));
        foreach ([71 => [], 73 => ['reminder_auto'], 143 => ['reminder_auto'], 145 => ['reminder_auto', 'auto_confirm_soon'], 168 => ['reminder_auto', 'auto_confirm_soon']] as $hours => $expected) {
            tickAt($o, $code, $hours);
            expect($keys())->toBe($expected)->and($o->stage($code)->status)->toBe('awaiting_confirmation');
        }
        $this->actingAs($this->buyer)->get("/buyurtma/{$o->id}")->assertInertia(fn ($p) => $p->whereNot('order.autoConfirm', null));
        auth()->logout(); // rejalashtirgichda foydalanuvchi yo‘q

        $amount = (int) $o->stage($paid)->amount_tiyin;
        tickAt($o, $code, 170);
        expect($keys())->toContain('auto_confirmed')->and($o->status)->toBe($status)->and($o->stage($code)->status)->toBe('confirmed')
            ->and($this->ledger->balance(Ledger::sellerBalance($this->akmal->id)) - $before)->toBe($amount - intdiv($amount * $o->commission_bps + 5000, 10_000))
            ->and(AuditLog::where('event', 'order.auto_confirmed')->sole()->actor_id)->toBeNull()
            ->and(ledgerBalanced())->toBeTrue();
    })->with([['production', 'production', 'production'], ['acceptance', 'installation', 'closed']]);

    it('does not confirm while the buyer is not silent, not warned or has not accepted the rule (COMP-14)', function (string $case) {
        $o = submitted('production');
        $status = fn () => $o->refresh()->stage('production')->status;
        if ($case === 'no consent') {
            $this->buyer->forceFill(['consent_version' => '1'])->save();
        }
        if ($case !== 'scheduler was down') {
            tickAt($o, 'production', 145);
        }
        match ($case) {
            'chat' => Message::create(['order_id' => $o->id, 'user_id' => $this->buyer->id, 'body' => 'Eshik qiyshiq']),
            'cancel talk' => $this->escrow->proposeCancel($o, $this->buyer, 'Kelishmadik'),
            'dispute' => app(DisputeService::class)->open($o, $this->buyer, ['quality'], 'Eshik qiyshiq, tuzatish kerak'),
            default => null,
        };
        tickAt($o, 'production', 200);
        expect($status())->toBe($case === 'dispute' ? 'disputed' : 'awaiting_confirmation');

        // To‘siq yo‘qolgach muddat qaytadan sanaladi, darhol tasdiqlanmaydi
        match ($case) {
            'cancel talk' => $this->escrow->declineCancel($o, $this->akmal->user),
            'dispute' => app(DisputeService::class)->withdraw($o->disputes()->sole(), $this->buyer),
            default => null,
        };
        tickAt($o, 'production', 201);
        expect($status())->toBe('awaiting_confirmation');
        foreach ([350, 380] as $h) {
            tickAt($o, 'production', $h);
        }
        expect($status())->toBe($case === 'no consent' ? 'awaiting_confirmation' : 'confirmed');
    })->with(['chat', 'cancel talk', 'dispute', 'scheduler was down', 'no consent']);

    it('reminds the buyer once after 72 hours and never confirms an estimate by itself', function () {
        $this->buyer->forceFill(['consent_version' => User::CONSENT_VERSION])->save();
        $sms = Mockery::spy(SmsSender::class);
        app()->instance(SmsSender::class, $sms);
        toEstimate($this->order);

        $this->travel(71)->hours();
        $this->artisan(OrderTimers::class);
        $sms->shouldNotHaveReceived('send');

        $this->travel(2)->hours();
        $this->artisan(OrderTimers::class);
        $this->artisan(OrderTimers::class);
        $this->travel(400)->hours();
        $this->artisan(OrderTimers::class);
        $sms->shouldHaveReceived('send')->once();
        expect($this->order->stage('estimate')->status)->toBe('awaiting_confirmation')
            ->and($this->order->stage('estimate')->reminder_sent_at)->not->toBeNull();
    });

    it('reminds the buyer of an unpaid stage at 24 and 72 hours, then tells staff, once each', function () {
        Queue::fake();
        toEstimate($this->order);
        $this->escrow->approveEstimate($this->order->refresh(), $this->buyer);
        $count = fn (string $key) => Queue::pushed(SendOrderNotification::class, fn ($j) => $j->key === $key)->count();
        $staff = User::role(['moderator', 'admin'])->count();

        foreach ([23 => [0, 0], 25 => [1, 0], 71 => [1, 0], 73 => [2, 0], 121 => [2, $staff], 300 => [2, $staff]] as $hours => $expected) {
            $this->travelTo($this->order->stage('estimate')->confirmed_at->copy()->addHours($hours));
            $this->artisan(OrderTimers::class);
            $this->artisan(OrderTimers::class);
            expect([$count('payment_reminder'), $count('payment_overdue')])->toBe($expected);
        }
        expect($staff)->toBeGreaterThan(0)
            ->and(Queue::pushed(SendOrderNotification::class, fn ($j) => $j->key === 'payment_reminder' && $j->sms && $j->userId === $this->buyer->id)->first()->params['url'])
            ->toEndWith("/buyurtma/{$this->order->id}/tolov/production");
    });

    it('starts the payment clock again after a dispute and stops once the stage is paid', function () {
        Queue::fake();
        toEstimate($this->order);
        $this->escrow->approveEstimate($this->order->refresh(), $this->buyer);
        $reminders = fn () => Queue::pushed(SendOrderNotification::class, fn ($j) => str_starts_with($j->key, 'payment_'))->count();
        Dispute::create(['order_id' => $this->order->id, 'order_stage_id' => $this->order->stage('production')->id, 'opened_by' => $this->buyer->id,
            'reasons' => ['quality'], 'description' => 'x', 'status' => 'resolved', 'deadline_at' => now(), 'resolved_at' => now()->addHours(100)]);

        $this->travel(121)->hours();
        $this->artisan(OrderTimers::class);
        expect($reminders())->toBe(0);

        payStage($this->order->refresh(), 'production');
        $this->travel(48)->hours();
        $this->artisan(OrderTimers::class);
        expect($reminders())->toBe(0);
    });

    it('marks the order late when a stage misses its due date', function () {
        payStage($this->order, 'advance');
        $this->travel(30)->days();
        $this->artisan(OrderTimers::class);

        expect($this->order->refresh()->is_late)->toBeTrue()
            ->and(AuditLog::where('event', 'order.late')->count())->toBe(1);
    });

    it('escalates an overdue dispute to moderators without deciding', function () {
        payStage($this->order, 'advance');
        $d = app(DisputeService::class)->open($this->order, $this->buyer, ['quality'], 'O‘lchovchi kelmadi');
        $this->travel(49)->hours();
        $this->artisan(OrderTimers::class);

        expect($d->refresh()->escalated_at)->not->toBeNull()
            ->and($d->status)->toBe('new')
            ->and($this->order->refresh()->status)->toBe('disputed');
    });

    it('tells moderators about a new dispute and escalates again after an extension (FUNC-114)', function () {
        payStage($this->order, 'advance');
        $mod = User::role('moderator')->firstOr(fn () => User::factory()->create()->assignRole('moderator'));
        Queue::fake();
        $d = app(DisputeService::class)->open($this->order, $this->buyer, ['quality'], 'O‘lchovchi kelmadi');
        Queue::assertPushed(SendOrderNotification::class, fn ($j) => $j->key === 'dispute_new' && $j->userId === $mod->id && str_contains($j->params['url'], '/admin/nizolar'));

        app(DisputeService::class)->extend($d, $mod);
        $this->travel(73)->hours();
        $this->artisan(OrderTimers::class);
        expect($d->refresh()->escalated_at)->not->toBeNull();
    });
});

describe('pages', function () {
    it('shows tracking with actions for the buyer only', function () {
        toEstimate($this->order);
        $url = "/buyurtma/{$this->order->id}";

        $this->actingAs($this->buyer)->get($url)->assertOk()->assertInertia(fn ($p) => $p->component('Orders/Show')
            ->where('order.role', 'buyer')
            ->where('order.actions.approveEstimate', true)
            ->where('order.escrow.escrow', Money::fromSom(2_580_000))
            ->where('order.history.0.text', __('history.measured'))
            ->has('order.stages', 7));
        $this->actingAs($this->akmal->user)->get($url)->assertInertia(fn ($p) => $p->where('order.role', 'seller')
            ->where('order.actions.approveEstimate', false));

        $this->actingAs($this->buyer)->post("$url/smeta/tasdiq")->assertRedirect($url)->assertSessionHas('status');
        $this->actingAs($this->buyer)->post("$url/smeta/tasdiq")->assertSessionHasErrors('order');
    });

    it('lists my orders', function () {
        $this->actingAs($this->buyer)->get('/buyurtmalarim')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Orders/Index')->has('orders', 1)->where('orders.0.number', $this->order->number));
    });

    it('pays through the sandbox and shows the failure state', function () {
        $o = $this->order;
        $this->actingAs($this->buyer)->get("/buyurtma/{$o->id}/tolov/advance")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Orders/Pay')->where('stage.amount', Money::fromSom(2_580_000))->where('stage.bps', 3000)->where('error', null));

        $this->post("/buyurtma/{$o->id}/tolov/advance", ['provider' => 'payme'])->assertRedirect(); // Inertia::location → sandbox
        $p = Payment::sole();
        $this->post("/tolov/sinov/{$p->id}", ['outcome' => 'fail'])->assertRedirect("/buyurtma/{$o->id}/tolov/advance");
        $this->get("/buyurtma/{$o->id}/tolov/advance")->assertInertia(fn ($pg) => $pg->where('error.code', 'P-51'));

        $this->post("/buyurtma/{$o->id}/tolov/advance", ['provider' => 'click']);
        $p2 = Payment::latest('id')->first();
        $this->get("/tolov/sinov/{$p2->id}")->assertOk();
        $this->post("/tolov/sinov/{$p2->id}", ['outcome' => 'success'])->assertRedirect("/buyurtma/{$o->id}");
        expect($o->refresh()->status)->toBe('measuring');
        $this->get("/buyurtma/{$o->id}/tolov/advance")->assertRedirect("/buyurtma/{$o->id}"); // endi to‘lanmaydi

        $this->actingAs(User::firstWhere('phone', '998932104418'))->get("/tolov/sinov/{$p2->id}")->assertNotFound();
    });

    it('serves order files only to its participants', function () {
        Storage::fake('local');
        $ev = $this->order->stage('installation')->evidence()->create(['uploaded_by' => $this->akmal->user_id, 'kind' => 'photo']);
        $media = $ev->addMedia(UploadedFile::fake()->image('a.jpg'))->toMediaCollection('file');
        $url = "/buyurtma/{$this->order->id}/fayl/{$media->id}";

        $this->actingAs($this->buyer)->get($url)->assertOk();
        $this->actingAs(User::firstWhere('phone', '998932104418'))->get($url)->assertNotFound();
        expect(AuditLog::where('event', 'order.file_viewed')->count())->toBe(0);
        $this->actingAs($mod = User::firstWhere('phone', '998901112233'))->get($url)->assertOk(); // xodim ochsa iz qoladi (SEC-18)
        expect(AuditLog::where('event', 'order.file_viewed')->sole())->actor_id->toBe($mod->id)->meta->toBe(['order_id' => $this->order->id, 'media_id' => $media->id]);
    });
});

it('marks a refund failed (never retried) when the provider fails unexpectedly, and releases stuck sending refunds', function () {
    $o = $this->order;
    $refund = Refund::forceCreate(['order_id' => $o->id, 'amount_tiyin' => 1000]);
    $boom = new class implements RefundProvider
    {
        public function refund(Refund $refund): string
        {
            throw new RuntimeException('network');
        }
    };
    $svc = new RefundService($this->ledger, $boom, app(UserNotifier::class));

    expect($svc->process($refund->id))->toBeFalse()
        ->and($refund->refresh()->status)->toBe('failed')
        ->and($refund->attempts)->toBe(0);

    $stuck = Refund::forceCreate(['order_id' => $o->id, 'amount_tiyin' => 500, 'status' => 'sending']);
    $stuck->forceFill(['updated_at' => now()->subHours(2)])->saveQuietly();
    expect($svc->releaseStuck())->toBe(1)->and($stuck->refresh()->status)->toBe('failed');
});

it('allows only one active payment per order, in the database too (ARCH-13)', function () {
    $pay = fn (string $status) => DB::transaction(fn () => $this->order->payments()->forceCreate(['order_stage_id' => $this->order->stage('advance')->id, 'provider' => 'payme', 'amount_tiyin' => 100, 'stage_codes' => ['advance'], 'status' => $status]));
    $pay('cancelled');
    $pay('created');

    expect(fn () => $pay('pending'))->toThrow(UniqueConstraintViolationException::class);
    $pay('failed');
    expect($this->order->payments()->count())->toBe(3);
});

it('keeps money models and seller status closed to mass assignment (SEC-19)', function () {
    foreach ([new Order, new Payment, new Payout, new Refund] as $m) {
        expect(fn () => $m->fill(['status' => 'paid']))->toThrow(MassAssignmentException::class);
    }
    expect(fn () => $this->akmal->fill(['status' => 'verified']))->toThrow(MassAssignmentException::class)
        ->and(fn () => $this->akmal->fill(['payout_card_last4' => '0000']))->toThrow(MassAssignmentException::class)
        ->and($this->akmal->fill(['brand_name' => 'Yangi nom'])->brand_name)->toBe('Yangi nom');
});
