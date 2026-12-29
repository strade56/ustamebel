<?php

namespace App\Domain\Payments;

use App\Domain\Orders\OrderTransitionException;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public const MONTHS = [3, 6, 12];

    /** Xaridor to‘lovni boshlaydi. Muddatli to‘lov — qolgan barcha bosqichlar uchun bir martada (ochiq savol 2). */
    public function start(Order $order, OrderStage $stage, User $buyer, string $provider, ?int $months = null): Payment
    {
        return DB::transaction(function () use ($order, $stage, $buyer, $provider, $months) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $stage = $order->stage($stage->code);
            if ($order->buyer_id !== $buyer->id) {
                throw new OrderTransitionException('order.error.role', $order->status, 'payment.start');
            }
            if (! $this->isPayable($order, $stage) || ! in_array($provider, Payment::PROVIDERS, true)
                || ($provider === 'installment') !== in_array($months, self::MONTHS, true)) {
                throw new OrderTransitionException('order.error.transition', $order->status, 'payment.start');
            }

            $stages = $provider === 'installment' ? $this->unfunded($order) : collect([$stage]);
            // Buyurtmada bitta faol to‘lov: eskisi bekor (Payme’ning "bir martalik hisob" qoidasiga mos)
            $order->payments()->whereIn('status', ['created', 'pending'])->update(['status' => 'cancelled']);

            $payment = $order->payments()->forceCreate([
                'order_stage_id' => $stage->id,
                'provider' => $provider,
                'amount_tiyin' => (int) $stages->sum('amount_tiyin'),
                'stage_codes' => $stages->pluck('code')->values()->all(),
                'months' => $months,
            ]);
            AuditLog::record('payment.started', $order, ['actor_id' => $buyer->id, 'meta' => [
                'payment_id' => $payment->id, 'provider' => $provider, 'amount' => $payment->amount_tiyin,
            ]]);

            return $payment;
        });
    }

    public function fail(Payment $payment, string $code, string $note): void
    {
        if ($payment->status === 'paid') {
            return;
        }
        $payment->forceFill(['status' => 'failed', 'failed_at' => now(), 'error_code' => $code, 'error_note' => $note])->save();
        AuditLog::record('payment.failed', $payment->order_id ? $payment->order : $payment, ['meta' => ['payment_id' => $payment->id, 'code' => $code]]);
    }

    /** Bosqich hozir to‘lanishi mumkinmi (pul kutilyapti, nizo yo‘q). */
    public function isPayable(Order $order, OrderStage $stage): bool
    {
        return $stage->status === 'awaiting_funding' && ! $stage->funded_at
            && ! in_array($order->status, ['disputed', 'cancelled', 'closed'], true);
    }

    /** Callback paytida qayta tekshiruv: to‘lov hali faol va bosqich pul kutyapti. */
    public function acceptsFunds(Payment $payment): bool
    {
        if ($payment->isTopup()) {
            return $payment->isPayable();
        }
        $stage = $payment->stage()->firstOrFail();

        return $payment->isPayable() && $this->isPayable($payment->order()->firstOrFail(), $stage);
    }

    /** @return Collection<int, OrderStage> */
    public function unfunded(Order $order): Collection
    {
        return $order->stages()->whereIn('code', OrderStage::PAID)->whereNull('funded_at')->get();
    }

    /**
     * Muddatli to‘lov: oylik summa (bank ustamasi bilan, 10 000 so‘mgacha yuqoriga yaxlitlanadi).
     * Preview: 8 600 000 → 3 oy 2 960 000, 6 oy 1 520 000, 12 oy 790 000.
     *
     * @return array<int, int> oylar => oylik tiyin
     */
    public function installmentPlan(int $amount): array
    {
        /** @var array<int|string, int> $markup */
        $markup = Setting::get('installment_markup_bps', [3 => 300, 6 => 600, 12 => 1000]);
        $step = 1_000_000; // 10 000 so‘m

        $plan = [];
        foreach (self::MONTHS as $m) {
            $total = intdiv($amount * (10_000 + (int) $markup[$m]), 10_000);
            $monthly = intdiv($total + $m - 1, $m);
            $plan[$m] = intdiv($monthly + $step - 1, $step) * $step;
        }

        return $plan;
    }
}
