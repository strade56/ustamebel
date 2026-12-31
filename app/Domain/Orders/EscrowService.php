<?php

namespace App\Domain\Orders;

use App\Domain\Ledger\Ledger;
use App\Domain\Payments\LeadTopupService;
use App\Domain\Refunds\RefundService;
use App\Models\AuditLog;
use App\Models\Message;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Buyurtma puli (PLAN §3): to‘lov escrowga tushadi, bosqich xaridor tasdig‘i bilan ustaga chiqariladi.
 * Holatlar faqat OrderStateMachine orqali; bu yerda — ledger postinglari va bosqich belgilari.
 */
class EscrowService
{
    /** Xaridor shuncha kun jim qolsa, topshirilgan ish avtomatik tasdiqlanadi; oxirgi ogohlantirish kamida shuncha soat oldin (COMP-14). */
    public const AUTO_CONFIRM_DAYS = 7;

    public const AUTO_CONFIRM_NOTICE_HOURS = 24;

    public function __construct(private Ledger $ledger, private OrderStateMachine $machine, private OrderNotifier $notifier, private MeasurerAssigner $measurers, private RefundService $refunds, private LeadTopupService $topups, private OrderService $orders) {}

    /** To‘lov tushdi (provayder callback’i yoki sandbox). Idempotent. */
    public function fund(Payment $payment): void
    {
        if ($payment->isTopup()) {
            $this->topups->fund($payment);

            return;
        }
        DB::transaction(function () use ($payment) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status === 'paid') {
                return;
            }
            $order = $payment->order()->firstOrFail();

            $this->ledger->transfer(
                "payment:{$payment->id}:funded", 'stage.funded',
                Ledger::clearing($payment->provider), Ledger::escrow($order->id),
                $payment->amount_tiyin, $payment, ['order_id' => $order->id, 'stages' => $payment->stage_codes],
            );
            $payment->forceFill(['status' => 'paid', 'paid_at' => now(), 'error_code' => null, 'error_note' => null])->save();
            $order->stages()->whereIn('code', $payment->stage_codes)->whereNull('funded_at')->update(['funded_at' => now()]);

            AuditLog::record('order.stage_funded', $order, ['meta' => [
                'stages' => $payment->stage_codes, 'amount' => $payment->amount_tiyin, 'provider' => $payment->provider, 'payment_id' => $payment->id,
            ]]);
            $this->notifier->send($order->seller->user, $order, 'funded', ['amount' => Money::format($payment->amount_tiyin, $order->seller->user->locale)]);

            // Pul qabul qilindi (commit). Buyurtma o‘tishi xato bersa ham pul saqlanadi; orders:tick qayta urinadi (ARCH-04)
            DB::afterCommit(function () use ($order, $payment) {
                try {
                    $this->refundIfCancelled($order, $payment);
                    $this->progress($order->refresh());
                } catch (Throwable $e) {
                    report($e);
                }
            });
        });
    }

    /** Xaridor smetani tasdiqladi: avans ustaga o‘tadi, ishlab chiqarish to‘lovi kutiladi. */
    public function approveEstimate(Order $order, User $buyer): void
    {
        DB::transaction(function () use ($order, $buyer) {
            $order = $this->lock($order);
            $estimate = $order->stage('estimate');
            $this->ensure($order, $buyer, 'estimate_approval', $estimate->status === 'awaiting_confirmation', 'estimate.approve');

            $estimate->update(['status' => 'confirmed', 'confirmed_at' => now()]);
            if ($order->proposed_total_tiyin !== null) { // eski narxda tasdiqlandi: taklif o‘chadi, usta bilsin (NEW-009)
                $order->forceFill(['proposed_total_tiyin' => null])->save();
                $this->notifier->send($order->seller->user, $order, 'revision_declined');
            }
            $this->release($order, $order->stage('advance'));
            $production = $order->stage('production');
            if (! $production->funded_at) {
                $production->update(['status' => 'awaiting_funding']);
            }
            AuditLog::record('order.estimate_approved', $order, ['actor_id' => $buyer->id]);
            $this->notifier->send($order->seller->user, $order, 'estimate_approved');

            $this->progress($order);
        });
    }

    /** O‘lchovdan keyin usta smetani yuboradi; shungacha xaridor tasdiqlay olmaydi. Narx kelishilganidan farq qilsa — narx taklifi bo‘lib ketadi (FUNC-118). */
    public function sendEstimate(Order $order, User $seller, int $totalTiyin, ?string $note = null): void
    {
        DB::transaction(function () use ($order, $seller, $totalTiyin, $note) {
            $order = $this->lock($order);
            $estimate = $order->stage('estimate');
            if ($order->status !== 'estimate_approval' || $estimate->status !== 'active' || ! in_array('seller', $this->machine->roles($order, $seller), true)) {
                throw new OrderTransitionException('order.error.transition', $order->status, 'estimate.send');
            }
            $estimate->update(['status' => 'awaiting_confirmation', 'submitted_at' => now(), 'reminder_sent_at' => null]);
            $order->forceFill(['estimate_note' => $note])->save();
            AuditLog::record('order.estimate_sent', $order, ['actor_id' => $seller->id, 'meta' => ['total' => $totalTiyin]]);
            $totalTiyin === $order->total_tiyin
                ? $this->notifier->sendAwaiting($order->buyer, $order, 'measured')
                : $this->proposeRevision($order, $seller, $totalTiyin);
        });
    }

    /**
     * Usta smeta bosqichida yangi jami narx taklif qiladi (FUNC-09). To‘langan avans o‘zgarmaydi;
     * xaridor qabul qilsa, faqat qolgan bosqichlar (ishlab chiqarish/o‘rnatish) qayta hisoblanadi.
     */
    public function proposeRevision(Order $order, User $seller, int $totalTiyin): void
    {
        DB::transaction(function () use ($order, $seller, $totalTiyin) {
            $order = $this->lock($order);
            if (! in_array('seller', $this->machine->roles($order, $seller), true) || ! $this->canRevise($order)) {
                throw new OrderTransitionException('order.error.transition', $order->status, 'estimate.revise');
            }
            if ($totalTiyin === $order->total_tiyin || $totalTiyin <= (int) $order->stage('advance')->amount_tiyin) {
                throw new OrderTransitionException('order.error.revision_total', $order->status, 'estimate.revise');
            }
            $order->forceFill(['proposed_total_tiyin' => $totalTiyin])->save();
            AuditLog::record('order.revision_proposed', $order, ['actor_id' => $seller->id, 'meta' => ['from' => $order->total_tiyin, 'to' => $totalTiyin]]);
            $this->notifier->sendAwaiting($order->buyer, $order, 'revision_proposed', ['amount' => Money::format($totalTiyin, $order->buyer->locale)]);
        });
    }

    /** Xaridor yangi narxni qabul qildi: qolgan summa avvalgi nisbatda ishlab chiqarish va o‘rnatishga bo‘linadi. */
    public function acceptRevision(Order $order, User $buyer, ?int $expected = null): void
    {
        DB::transaction(function () use ($order, $buyer, $expected) {
            $order = $this->lock($order);
            $this->ensure($order, $buyer, 'estimate_approval', $order->proposed_total_tiyin !== null && $this->canRevise($order), 'estimate.revision_accept');

            $new = (int) $order->proposed_total_tiyin;
            if ($expected !== null && $expected !== $new) { // xaridor ko‘rgan narx shu orada o‘zgargan (SEC-106)
                throw new OrderTransitionException('order.error.price_changed', $order->status, 'estimate.revision_accept');
            }
            $rest = $new - (int) $order->stage('advance')->amount_tiyin;
            /** @var array{int, int, int} $split */
            $split = $order->split_bps;
            $production = intdiv($rest * $split[1], $split[1] + $split[2]);
            $order->stage('production')->update(['amount_tiyin' => $production]);
            $order->stage('installation')->update(['amount_tiyin' => $rest - $production]);
            $old = $order->total_tiyin;
            $order->forceFill(['total_tiyin' => $new, 'proposed_total_tiyin' => null])->save();
            AuditLog::record('order.revised', $order, ['actor_id' => $buyer->id, 'meta' => ['from' => $old, 'to' => $new]]);
            $this->notifier->send($order->seller->user, $order, 'revision_accepted');
        });
    }

    public function declineRevision(Order $order, User $buyer): void
    {
        DB::transaction(function () use ($order, $buyer) {
            $order = $this->lock($order);
            $this->ensure($order, $buyer, 'estimate_approval', $order->proposed_total_tiyin !== null, 'estimate.revision_decline');
            $order->forceFill(['proposed_total_tiyin' => null])->save();
            AuditLog::record('order.revision_declined', $order, ['actor_id' => $buyer->id]);
            $this->notifier->send($order->seller->user, $order, 'revision_declined');
        });
    }

    /** Smeta xaridor tasdig‘ida va qolgan bosqichlarga hali pul tushmagan bo‘lsagina narx o‘zgaradi. */
    public function canRevise(Order $order): bool
    {
        return $order->status === 'estimate_approval' && $order->stage('estimate')->status === 'awaiting_confirmation'
            && ! $order->stage('production')->funded_at && ! $order->stage('installation')->funded_at;
    }

    /** Xaridor smetani rad etdi: buyurtma bekor, escrowdagi pul to‘liq qaytariladi (ochiq savol 6). */
    public function rejectEstimate(Order $order, User $buyer, ?string $reason = null): void
    {
        DB::transaction(function () use ($order, $buyer, $reason) {
            $order = $this->lock($order);
            $this->ensure($order, $buyer, 'estimate_approval', $order->stage('estimate')->status === 'awaiting_confirmation', 'estimate.reject');
            $this->machine->transition($order, 'cancelled', $buyer, $reason ?: 'estimate_rejected');
            $this->refundAll($order);
            $this->orders->reopenRequest($order, sellerLeft: false);
            $this->notifier->send($order->seller->user, $order, 'estimate_rejected');
        });
    }

    /**
     * Usta bosqichni topshirdi (foto/dalolatnoma oldindan yuklangan):
     * ishlab chiqarish — xaridor tasdig‘i kutiladi; o‘rnatish — buyurtma qabulga o‘tadi.
     */
    public function submit(Order $order, User $seller, ?string $note = null): void
    {
        DB::transaction(function () use ($order, $seller, $note) {
            $order = $this->lock($order);
            $code = $order->status;
            if (! in_array($code, ['production', 'installation'], true) || $order->stage($code)->status !== 'active' || ! in_array('seller', $this->machine->roles($order, $seller), true)) {
                throw new OrderTransitionException('order.error.transition', $order->status, "$code.submit");
            }
            $stage = $order->stage($code);
            if ($code === 'production') {
                $stage->update(['status' => 'awaiting_confirmation', 'submitted_at' => now()]);
            } else {
                $this->machine->transition($order, 'acceptance', $seller, 'submitted');
            }
            AuditLog::record('order.stage_submitted', $order, ['actor_id' => $seller->id, 'meta' => [
                'stage' => $code, 'note' => $note, 'photos' => $stage->evidence()->where('kind', 'photo')->count(),
            ]]);
            $this->notifier->sendAwaiting($order->buyer, $order, 'submitted');
        });
    }

    /** Xaridor bosqichni tasdiqladi: ishlab chiqarish yoki qabul (buyurtma yopiladi). Bosqich puli ustaga. */
    public function confirm(Order $order, OrderStage $stage, User $buyer): void
    {
        DB::transaction(function () use ($order, $stage, $buyer) {
            $order = $this->lock($order);
            if ($stage->code !== 'acceptance') {
                $stage = $order->stage($stage->code);
                $this->ensure($order, $buyer, 'production', $stage->code === 'production' && $stage->status === 'awaiting_confirmation', 'stage.confirm');
            }
            $this->complete($order, $stage->code, $buyer);
        });
    }

    /** Xaridor 7 kun jim qoldi va ogohlantirildi: tizim tasdiqlaydi. Shu orada javob, nizo yoki bekor taklifi kelgan bo‘lsa — hech narsa qilmaydi. */
    public function autoConfirm(Order $order, OrderStage $stage): void
    {
        DB::transaction(function () use ($order, $stage) {
            $order = $this->lock($order);
            $stage = $order->stage($stage->code);
            $at = $this->autoConfirmAt($order, $stage);
            if (! $at || ! $this->warned($order, $stage) || $at->isFuture()) {
                return;
            }
            $this->complete($order, $stage->code, null);
            AuditLog::record('order.auto_confirmed', $order, ['meta' => ['stage' => $stage->code]]);
            $this->notifier->send($order->buyer, $order, 'auto_confirmed', ['stage' => __("order.stage.{$stage->code}", [], $order->buyer->locale)], sms: true);
        });
    }

    /** Avtomatik tasdiq vaqti; qo‘llanmasa null (smeta, bekor muhokamasi, xaridor yangi shartga rozilik bermagan). */
    public function autoConfirmAt(Order $order, OrderStage $stage): ?Carbon
    {
        $active = $stage->status === 'awaiting_confirmation'
            && in_array([$order->status, $stage->code], [['production', 'production'], ['acceptance', 'acceptance']], true);
        if (! $active || $order->cancel_requested_by || (int) $order->buyer->consent_version < User::AUTO_CONFIRM_CONSENT) {
            return null;
        }
        $due = $this->silentSince($order, $stage)->addDays(self::AUTO_CONFIRM_DAYS);
        $noticed = $this->warned($order, $stage) ? $stage->reminder_sent_at : now(); // ogohlantirish kechiksa, muddat ham suriladi

        return $due->max($noticed->copy()->addHours(self::AUTO_CONFIRM_NOTICE_HOURS));
    }

    /** Oxirgi ogohlantirish shu kutish davri uchun yuborilganmi. */
    public function warned(Order $order, OrderStage $stage): bool
    {
        return $stage->reminder_sent_at !== null
            && $stage->reminder_sent_at->gte($this->silentSince($order, $stage)->addDays(self::AUTO_CONFIRM_DAYS)->subHours(self::AUTO_CONFIRM_NOTICE_HOURS));
    }

    /** Xaridor qachondan beri jim: ish topshirilgani, uning chatdagi oxirgi xabari, nizo yoki bekor muhokamasi tugagani — eng kechi. */
    public function silentSince(Order $order, OrderStage $stage): Carbon
    {
        return collect([
            $stage->submitted_at,
            Message::where('order_id', $order->id)->where('user_id', $order->buyer_id)->max('created_at'),
            $order->disputes()->max('resolved_at'),
            AuditLog::where('subject_type', $order->getMorphClass())->where('subject_id', $order->id)->where('event', 'order.cancel_declined')->max('created_at'),
        ])->filter()->map(fn ($t) => Carbon::parse($t))->max();
    }

    /** Bosqich qabul qilindi (xaridor yoki tizim, null): puli ustaga, buyurtma keyingi qadamga. Buyurtma qulflangan bo‘lishi shart. */
    private function complete(Order $order, string $code, ?User $actor): void
    {
        if ($code === 'acceptance') {
            $this->machine->transition($order, 'closed', $actor, $actor ? 'accepted' : 'auto_accepted');
            $this->release($order, $order->stage('installation'));

            return;
        }
        $stage = $order->stage($code);
        $stage->update(['status' => 'confirmed', 'confirmed_at' => now()]);
        $this->release($order, $stage);
        $installation = $order->stage('installation');
        if (! $installation->funded_at) {
            $installation->update(['status' => 'awaiting_funding']);
        }

        $this->progress($order);
    }

    /** Pul ustaga o‘tmasdan bir taraf voz kechdi: bekor, escrow to‘liq xaridorga, so‘rov va takliflar qaytadi (FUNC-11, FUNC-112). */
    public function cancel(Order $order, User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($order, $actor, $reason) {
            $order = $this->lock($order);
            if (! $this->machine->freeCancel($order, $actor)) {
                throw new OrderTransitionException('order.error.cancel_agreement', $order->status, 'order.cancel');
            }
            $byBuyer = $actor->id === $order->buyer_id;
            $paid = $order->stage('advance')->funded_at !== null;
            $this->close($order, $actor, $byBuyer ? 'buyer_cancelled' : 'seller_cancelled', $reason);
            $this->orders->reopenRequest($order, sellerLeft: ! $byBuyer);
            if ($byBuyer) {
                $this->notifier->send($order->seller->user, $order, $paid ? 'buyer_cancelled_paid' : 'buyer_cancelled');
            } else {
                $this->notifier->send($order->buyer, $order, 'seller_cancelled', ['url' => route('requests.offers', $order->request_id)], sms: true);
            }
        });
    }

    /** Pul ustaga o‘ta boshlagach: bir taraf bekor qilishni taklif qiladi, ikkinchisi tasdiqlaydi. Escrow qoldig‘i xaridorga qaytadi. */
    public function proposeCancel(Order $order, User $actor, string $reason): void
    {
        DB::transaction(function () use ($order, $actor, $reason) {
            $order = $this->lock($order);
            $this->ensureParty($order, $actor);
            if ($order->cancel_requested_by || ! $this->needsAgreement($order, $actor)) {
                throw new OrderTransitionException('order.error.transition', $order->status, 'cancel.propose');
            }
            $refund = $this->ledger->balance(Ledger::escrow($order->id));
            $order->forceFill(['cancel_requested_by' => $actor->id, 'cancel_reason' => $reason, 'cancel_refund_tiyin' => $refund])->save();
            AuditLog::record('order.cancel_proposed', $order, ['actor_id' => $actor->id, 'reason' => $reason, 'meta' => ['refund' => $refund]]);
            $other = $this->otherParty($order, $actor);
            $this->notifier->send($other, $order, 'cancel_proposed', ['amount' => Money::format($refund, $other->locale), 'url' => $this->pageFor($order, $other)], sms: true);
        });
    }

    /** Ikkinchi taraf rad etdi yoki taklif qilgan taraf qaytarib oldi. */
    public function declineCancel(Order $order, User $actor): void
    {
        DB::transaction(function () use ($order, $actor) {
            $order = $this->lock($order);
            $this->ensureParty($order, $actor);
            if (! $order->cancel_requested_by) {
                throw new OrderTransitionException('order.error.transition', $order->status, 'cancel.decline');
            }
            $order->forceFill(['cancel_requested_by' => null, 'cancel_reason' => null, 'cancel_refund_tiyin' => null])->save();
            AuditLog::record('order.cancel_declined', $order, ['actor_id' => $actor->id]);
            $other = $this->otherParty($order, $actor);
            $this->notifier->send($other, $order, 'cancel_declined', ['url' => $this->pageFor($order, $other)]);
        });
    }

    public function acceptCancel(Order $order, User $actor): void
    {
        DB::transaction(function () use ($order, $actor) {
            $order = $this->lock($order);
            $this->ensureParty($order, $actor);
            if (! $order->cancel_requested_by || $order->cancel_requested_by === $actor->id) {
                throw new OrderTransitionException('order.error.transition', $order->status, 'cancel.accept');
            }
            // Taklifdan keyin bosqich tasdiqlangan yoki to‘langan: taraflar boshqa summaga rozi bo‘lgan edi
            if ((int) $order->cancel_refund_tiyin !== $this->ledger->balance(Ledger::escrow($order->id))) {
                throw new OrderTransitionException('order.error.cancel_changed', $order->status, 'cancel.accept');
            }
            $this->close($order, $actor, 'cancel_agreed', $order->cancel_reason);
            foreach ([$order->buyer, $order->seller->user] as $user) {
                $this->notifier->send($user, $order, 'cancel_agreed');
            }
        });
    }

    /** Bekor qilish uchun ikkinchi taraf roziligi kerak bo‘lgan holatmi. */
    public function needsAgreement(Order $order, User $actor): bool
    {
        return in_array($order->status, ['measuring', 'estimate_approval', 'production', 'installation', 'acceptance'], true) && ! $this->machine->freeCancel($order, $actor);
    }

    /** Ochiq to‘lovlar yopiladi (kech kelgan webhook’ni refundIfCancelled qaytaradi), buyurtma bekor, escrow xaridorga. */
    private function close(Order $order, User $actor, string $code, ?string $note): void
    {
        $order->payments()->whereIn('status', ['created', 'pending'])->update(['status' => 'cancelled']);
        $this->machine->transition($order, 'cancelled', $actor, $code, $note ? ['note' => $note] : []);
        $this->refundAll($order);
    }

    private function ensureParty(Order $order, User $actor): void
    {
        if (! in_array($actor->id, [$order->buyer_id, $order->seller->user_id], true)) {
            throw new OrderTransitionException('order.error.role', $order->status, 'cancel');
        }
    }

    private function otherParty(Order $order, User $actor): User
    {
        return $actor->id === $order->buyer_id ? $order->seller->user : $order->buyer;
    }

    private function pageFor(Order $order, User $user): string
    {
        return $user->id === $order->buyer_id ? route('orders.show', $order) : route('seller.orders', ['buyurtma' => $order->id]);
    }

    /** Avans 24 soatda to‘lanmadi — tizim bekor qiladi. */
    public function cancelUnpaid(Order $order): void
    {
        // Avval ochiq to‘lovlar yopiladi (parallel webhook tugashini kutadi), keyin avans qayta tekshiriladi:
        // pul shu orada tushgan bo‘lsa buyurtma bekor qilinmaydi (ARCH-26)
        $cancelled = DB::transaction(function () use ($order) {
            $locked = $this->lock($order);
            $locked->payments()->whereIn('status', ['created', 'pending'])->update(['status' => 'cancelled']);
            if ($locked->stage('advance')->funded_at) {
                return false;
            }
            $this->machine->transition($order, 'cancelled', null, 'advance_timeout');
            $this->orders->reopenRequest($order, sellerLeft: false);

            return true;
        });
        if (! $cancelled) {
            return;
        }
        $this->notifier->send($order->buyer, $order, 'cancelled_unpaid');
        $this->notifier->send($order->seller->user, $order, 'cancelled_unpaid');
    }

    /** To‘lov bekor qilish bilan bir vaqtda tushgan bo‘lsa, pul bekor buyurtma escrowida qolmasin: darhol qaytarishga (ARCH-26). */
    private function refundIfCancelled(Order $order, Payment $payment): void
    {
        DB::transaction(function () use ($order, $payment) {
            $locked = $this->lock($order);
            if ($locked->status === 'cancelled') {
                $this->refundAll($locked, "order:{$locked->id}:refund:payment:{$payment->id}");
            }
        });
    }

    /** Escrowda pul yetarli bo‘lsa, tizim o‘tishlarini bajaradi (avans → o‘lchash, ishlab chiqarish, o‘rnatish). */
    public function progress(Order $order): void
    {
        foreach (['measuring', 'production', 'installation'] as $to) {
            if ($this->machine->can($order, $to, null)) {
                $this->machine->transition($order, $to, null, 'funded');
            }
        }
        if ($order->refresh()->status === 'measuring') {
            $this->measurers->assign($order);
        }
    }

    /** Nizo qarori (release/partial) butun muzlatilgan escrow'ni taqsimlagan: shu paytgacha to‘langan bosqich puli qayta chiqarilmaydi (QA2-001). */
    public function settledByDispute(Order $order, OrderStage $stage): bool
    {
        return $stage->funded_at && $order->disputes()->where('status', 'resolved')->whereIn('resolution', ['release', 'partial'])->where('resolved_at', '>=', $stage->funded_at)->exists();
    }

    /** Bosqich summasi ustaga: komissiya yarimdan yuqoriga yaxlitlanadi (PLAN §3). */
    public function release(Order $order, OrderStage $stage): void
    {
        if ($this->settledByDispute($order, $stage)) {
            AuditLog::record('order.stage_settled', $order, ['meta' => ['stage' => $stage->code]]);

            return;
        }
        $amount = (int) $stage->amount_tiyin;
        $fee = $this->payoutSeller($order, $amount, "stage:{$stage->id}:released", 'stage.released', $stage, ['order_id' => $order->id]);
        AuditLog::record('order.stage_released', $order, ['meta' => ['stage' => $stage->code, 'amount' => $amount, 'fee' => $fee]]);
    }

    /**
     * Escrowdan ustaga `amount` (komissiyasi bilan) — bosqich va nizo qarori uchun umumiy. Komissiyani qaytaradi.
     *
     * @param  array<string, mixed>  $meta
     */
    public function payoutSeller(Order $order, int $amount, string $key, string $type, Model $subject, array $meta = []): int
    {
        $fee = intdiv($amount * $order->commission_bps + 5000, 10_000);
        $lines = [
            ['account' => Ledger::escrow($order->id), 'side' => Ledger::DEBIT, 'amount' => $amount],
            ['account' => Ledger::sellerBalance($order->seller_id), 'side' => Ledger::CREDIT, 'amount' => $amount - $fee],
        ];
        if ($fee > 0) {
            $lines[] = ['account' => Ledger::COMMISSION, 'side' => Ledger::CREDIT, 'amount' => $fee];
        }
        $this->ledger->post($key, $type, $lines, $subject, $meta);
        $seller = $order->seller->user;
        $this->notifier->send($seller, $order, 'released', ['amount' => Money::format($amount - $fee, $seller->locale)]);

        return $fee;
    }

    /** Escrowdagi butun qoldiq xaridorga qaytariladi (provayderga yuborish — RefundService, refunds:process). */
    public function refundAll(Order $order, ?string $key = null): void
    {
        $left = $this->ledger->balance(Ledger::escrow($order->id));
        if ($left > 0) {
            $this->ledger->transfer($key ?? "order:{$order->id}:refund", 'order.refund', Ledger::escrow($order->id), Ledger::REFUNDS, $left, $order);
            $this->refunds->queue($order, $left);
            AuditLog::record('order.refunded', $order, ['meta' => ['amount' => $left]]);
        }
    }

    private function lock(Order $order): Order
    {
        return Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    private function ensure(Order $order, User $buyer, string $status, bool $stageOk, string $action): void
    {
        if ($order->buyer_id !== $buyer->id) {
            throw new OrderTransitionException('order.error.role', $order->status, $action);
        }
        if ($order->status !== $status || ! $stageOk) {
            throw new OrderTransitionException('order.error.transition', $order->status, $action);
        }
    }
}
