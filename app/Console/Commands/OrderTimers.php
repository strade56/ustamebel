<?php

namespace App\Console\Commands;

use App\Domain\Orders\DisputeService;
use App\Domain\Orders\EscrowService;
use App\Domain\Orders\MeasurerAssigner;
use App\Domain\Orders\OrderNotifier;
use App\Domain\Orders\WarrantyService;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\User;
use App\Models\WarrantyClaim;
use Illuminate\Console\Command;
use Throwable;

/**
 * Buyurtma taymerlari (PLAN §2):
 * avans 24 soatda to‘lanmasa — bekor; tasdiq 72 soat kutsa — xaridorga eslatma; topshirilgan ishda 6-kuni oxirgi ogohlantirish, 7-kuni avtomatik tasdiq (smeta — hech qachon);
 * usta smetani 24 soat yubormasa — ustaga eslatma;
 * bosqich to‘lovi 24/72 soat kutsa — xaridorga eslatma, 120 soatda — xodimlarga xabar;
 * bosqich muddati o‘tsa — is_late; nizo muddati o‘tsa — moderatorlarga eskalatsiya (avtomatik qaror YO‘Q); e’lon qilingan qaror shikoyatsiz 48 soatdan keyin bajariladi.
 */
class OrderTimers extends Command
{
    public const REMIND_AFTER_HOURS = 72;

    /** O‘lchovdan keyin usta smetani yubormagan soat (FUNC-118). */
    public const ESTIMATE_AFTER_HOURS = 24;

    /** Ishlab chiqarish/o‘rnatish to‘lovi kutilgan soat: ikki eslatma, keyin xodimlarga (FUNC-12). */
    public const PAYMENT_STEPS = [24, 72, 120];

    protected $signature = 'orders:tick';

    protected $description = 'Buyurtma taymerlari: to‘lanmagan avans, 72 soat eslatma, kechikish, nizo eskalatsiyasi';

    public function handle(EscrowService $escrow, OrderNotifier $notifier): void
    {
        $now = now();

        // To‘lov tushgan, lekin buyurtma o‘tishi (fund() dan keyin) bajarilmay qolgan holatlarni qayta urinish (ARCH-04)
        Order::where(function ($q) {
            foreach (['awaiting_advance' => 'advance', 'estimate_approval' => 'production', 'production' => 'installation'] as $status => $code) {
                $q->orWhere(fn ($o) => $o->where('status', $status)->whereHas('stages', fn ($s) => $s->where('code', $code)->whereNotNull('funded_at')));
            }
        })
            ->lazyById()->each(function (Order $o) use ($escrow) {
                try {
                    $escrow->progress($o);
                } catch (Throwable $e) {
                    report($e);
                }
            });

        // O‘lchovchi bo‘lmagani uchun tayinlanmay qolgan buyurtmalar: yangi o‘lchovchi paydo bo‘lishi bilan tayinlanadi (FUNC-13)
        Order::where('status', 'measuring')->whereNull('measurer_id')
            ->lazyById()->each(fn (Order $o) => $this->safely(fn () => app(MeasurerAssigner::class)->assign($o)));

        // 1 soatdan beri o‘lchovchisiz: xodimlarga bir marta xabar (FUNC-13)
        Order::where('status', 'measuring')->whereNull('measurer_id')
            ->whereHas('stages', fn ($q) => $q->where('code', 'advance')->where('confirmed_at', '<=', $now->copy()->subHour()))
            ->lazyById()->each(fn (Order $o) => $this->safely(function () use ($o, $notifier) {
                if (AuditLog::where('event', 'order.measurer_missing')->where('subject_type', $o->getMorphClass())->where('subject_id', $o->id)->exists()) {
                    return;
                }
                foreach (User::role(['moderator', 'admin'])->get() as $m) {
                    $notifier->send($m, $o, 'measurer_missing', ['url' => route('admin.orders.show', $o)]);
                }
                AuditLog::record('order.measurer_missing', $o);
            }));

        Order::with('buyer', 'seller.user')->where('status', 'awaiting_advance')
            ->whereHas('stages', fn ($q) => $q->where('code', 'advance')->whereNull('funded_at')->where('due_at', '<=', $now))
            ->lazyById()->each(fn (Order $o) => $this->safely(fn () => $escrow->cancelUnpaid($o)));

        OrderStage::with('order.buyer')->where('status', 'awaiting_confirmation')->whereRelation('order', 'status', '!=', 'cancelled')
            ->where('submitted_at', '<=', $now->copy()->subHours(self::REMIND_AFTER_HOURS))
            ->lazyById()->each(fn (OrderStage $s) => $this->safely(fn () => $this->awaitBuyer($s, $escrow, $notifier)));

        OrderStage::with('order.seller.user')->where('code', 'estimate')->where('status', 'active')->whereNull('reminder_sent_at')
            ->whereHas('order', fn ($q) => $q->where('status', 'estimate_approval')->whereHas('stages', fn ($m) => $m->where('code', 'measurement')
                ->where('confirmed_at', '<=', $now->copy()->subHours(self::ESTIMATE_AFTER_HOURS))))
            ->lazyById()->each(fn (OrderStage $s) => $this->safely(function () use ($s, $notifier) {
                $s->update(['reminder_sent_at' => now()]);
                $notifier->sendAwaiting($s->order->seller->user, $s->order, 'estimate_due', ['url' => route('seller.orders', ['buyurtma' => $s->order_id])]);
            }));

        OrderStage::with('order.buyer', 'order.stages', 'order.disputes')->whereIn('code', ['production', 'installation'])->where('status', 'awaiting_funding')
            ->whereHas('order', fn ($q) => $q->whereIn('status', ['estimate_approval', 'production']))
            ->lazyById()->each(fn (OrderStage $s) => $this->safely(fn () => $this->remindPayment($s, $notifier)));

        // Faqat usta yoki o‘lchovchi bajarayotgan bosqich; xaridor tasdig‘i yoki to‘lovi kutilsa, usta kechikkan emas (FUNC-115)
        Order::with('buyer', 'seller.user')->where('is_late', false)->whereNotIn('status', ['closed', 'cancelled'])
            ->whereHas('stages', fn ($q) => $q->where('status', 'active')->where('due_at', '<=', $now))
            ->lazyById()->each(fn (Order $o) => $this->safely(function () use ($o, $notifier) {
                $o->forceFill(['is_late' => true])->save();
                $notifier->send($o->buyer, $o, 'late');
                $notifier->send($o->seller->user, $o, 'late');
                AuditLog::record('order.late', $o);
            }));

        // Yopilganiga 2 kun bo‘lgan, sharhsiz buyurtma: xaridorga bir marta eslatma
        Order::with('buyer')->where('status', 'closed')->whereNull('review_reminded_at')->whereDoesntHave('review')
            ->whereBetween('closed_at', [$now->copy()->subDays(14), $now->copy()->subDays(2)])
            ->lazyById()->each(fn (Order $o) => $this->safely(function () use ($o, $notifier) {
                if (Order::whereKey($o->id)->whereNull('review_reminded_at')->update(['review_reminded_at' => now()])) {
                    $notifier->send($o->buyer, $o, 'review_reminder', ['url' => route('reviews.create', $o)]);
                }
            }));

        // Usta kafolat murojaatiga muddatida javob bermadi: moderatorga (FUNC-14)
        WarrantyClaim::where('status', 'open')->whereNull('escalated_at')->where('due_at', '<=', $now)
            ->lazyById()->each(fn (WarrantyClaim $c) => $this->safely(fn () => app(WarrantyService::class)->escalate($c)));

        // Shikoyat muddati o‘tgan nizo qarori bajariladi (FUNC-33)
        Dispute::where('status', '!=', 'resolved')->where('appeal_until', '<=', $now)
            ->lazyById()->each(fn (Dispute $d) => $this->safely(fn () => app(DisputeService::class)->enforce($d)));

        $moderators = User::role(['moderator', 'admin'])->get();
        Dispute::with('order')->needsStaff()->whereNull('escalated_at')->where('deadline_at', '<=', $now)
            ->lazyById()->each(fn (Dispute $d) => $this->safely(function () use ($d, $notifier, $moderators) {
                $d->update(['escalated_at' => now()]);
                foreach ($moderators as $m) {
                    $notifier->send($m, $d->order, 'escalated', ['dispute' => (string) $d->number, 'url' => route('admin.disputes', ['nizo' => $d->id])]);
                }
                AuditLog::record('dispute.escalated', $d);
            }));
    }

    /** Xaridor javobini kutish: eslatma, oxirgi ogohlantirish, avtomatik tasdiq (COMP-14). */
    private function awaitBuyer(OrderStage $stage, EscrowService $escrow, OrderNotifier $notifier): void
    {
        $order = $stage->order;
        $at = $escrow->autoConfirmAt($order, $stage);
        if ($at && $escrow->warned($order, $stage)) {
            if ($at->isPast()) {
                $escrow->autoConfirm($order, $stage);
            }

            return;
        }
        $since = $at ? $escrow->silentSince($order, $stage) : $stage->submitted_at;
        $final = $at && $since->copy()->addDays(EscrowService::AUTO_CONFIRM_DAYS)->subHours(EscrowService::AUTO_CONFIRM_NOTICE_HOURS)->isPast();
        $reminded = $stage->reminder_sent_at?->gte($since);
        if (! $final && ($reminded || $since->copy()->addHours(self::REMIND_AFTER_HOURS)->isFuture())) {
            return;
        }
        $stage->update(['reminder_sent_at' => now()]);
        $notifier->send($order->buyer, $order, $final ? 'auto_confirm_soon' : ($at ? 'reminder_auto' : 'reminder'), [
            'stage' => __("order.stage.{$stage->code}", [], $order->buyer->locale),
            ...($at ? ['date' => $at->format('d.m.Y H:i')] : []),
        ], sms: true);
        AuditLog::record('order.reminder', $order, ['meta' => ['stage' => $stage->code, 'final' => $final]]);
    }

    /** Muddati kelgan eng yuqori qadam bir marta; to‘lov kutish oldingi bosqich tasdig‘idan (yoki nizo yopilganidan) sanaladi. */
    private function remindPayment(OrderStage $stage, OrderNotifier $notifier): void
    {
        $order = $stage->order;
        $since = collect([
            $order->stages->firstWhere('code', $stage->code === 'production' ? 'estimate' : 'production')?->confirmed_at,
            $order->disputes->max('resolved_at'),
        ])->filter()->max();
        $step = collect(self::PAYMENT_STEPS)->filter(fn (int $h) => $since?->copy()->addHours($h)->isPast())->last();
        if (! $step) {
            return;
        }
        $sent = AuditLog::where('event', 'order.payment_reminder')->where('subject_type', $order->getMorphClass())->where('subject_id', $order->id)
            ->where('created_at', '>=', $since)->get()->max(fn (AuditLog $l) => $l->meta['hours'] ?? 0);
        if ($sent >= $step) {
            return;
        }

        AuditLog::record('order.payment_reminder', $order, ['meta' => ['stage' => $stage->code, 'hours' => $step]]);
        if ($step < max(self::PAYMENT_STEPS)) {
            $notifier->send($order->buyer, $order, 'payment_reminder', [
                'stage' => __("order.stage.{$stage->code}", [], $order->buyer->locale),
                'url' => route('payments.show', [$order, $stage->code]),
            ], sms: true);

            return;
        }
        foreach (User::role(['moderator', 'admin'])->get() as $m) {
            $notifier->send($m, $order, 'payment_overdue', ['stage' => __("order.stage.{$stage->code}", [], $m->locale), 'url' => route('admin.orders.show', $order)]);
        }
    }

    /** Bitta yozuvdagi xato butun tsiklni to‘xtatmasin. */
    private function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
