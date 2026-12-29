<?php

namespace App\Domain\Refunds;

use App\Domain\Ledger\Ledger;
use App\Domain\Users\UserNotifier;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Xaridorga qaytariladigan pul: ledgerga (escrow → refunds:payable) yozilgach `queue` to‘lovlar bo‘yicha so‘rov ochadi,
 * `process` provayderga yuboradi va faqat muvaffaqiyatda refunds:payable → clearing:{provider} yozadi.
 */
class RefundService
{
    /** Shundan ko‘p urinishdan keyin so‘rov `failed` bo‘ladi va qo‘lda ko‘riladi. */
    public const MAX_ATTEMPTS = 5;

    public function __construct(private Ledger $ledger, private RefundProvider $provider, private UserNotifier $notifier) {}

    /** Tranzaksiya ichida chaqiriladi: $amount to‘langan to‘lovlarga (yangisidan) bo‘lib beriladi, qolgani — to‘lovsiz (qo‘lda). */
    public function queue(Order $order, int $amount): void
    {
        $left = $amount;
        foreach ($order->payments()->where('status', 'paid')->orderByDesc('id')->get() as $payment) {
            $room = $payment->amount_tiyin - (int) Refund::where('payment_id', $payment->id)->sum('amount_tiyin');
            $part = min($left, $room);
            if ($part > 0) {
                Refund::forceCreate(['order_id' => $order->id, 'payment_id' => $payment->id, 'amount_tiyin' => $part]);
                $left -= $part;
            }
        }
        if ($left > 0) {
            Refund::forceCreate(['order_id' => $order->id, 'amount_tiyin' => $left, 'status' => 'failed', 'error' => 'To‘lov topilmadi']);
        }
    }

    /** Kutilayotgan barcha so‘rovlarni yuboradi. Qaytaradi: muvaffaqiyatli soni. */
    public function processPending(): int
    {
        $this->releaseStuck();
        $n = 0;
        foreach (Refund::where('status', 'pending')->orderBy('id')->pluck('id') as $id) {
            $n += $this->process($id) ? 1 : 0;
        }

        return $n;
    }

    /**
     * Uch bosqich (NEW-001): 1) 'sending' belgisi commit; 2) provayder chaqiruvi — tranzaksiyasiz, qator qulfisiz;
     * 3) natija alohida tranzaksiyada. Jarayon 2-bosqichda uzilsa, qator 'sending' bo‘lib qoladi va qayta yuborilmaydi
     * (ikki marta qaytarish xavfi yo‘q) — {@see self::releaseStuck()} uni qo‘lda hal qilishga o‘tkazadi.
     */
    public function process(int $id): bool
    {
        $refund = DB::transaction(function () use ($id) {
            $refund = Refund::whereKey($id)->lockForUpdate()->first();
            if (! $refund || $refund->status !== 'pending') {
                return null;
            }
            $refund->forceFill(['status' => 'sending'])->save();

            return $refund;
        });
        if (! $refund) {
            return false;
        }

        try {
            $ref = $this->provider->refund($refund);
        } catch (RefundAwaiting $e) {
            $refund->forceFill(['status' => 'pending', 'error' => $e->getMessage()])->save();

            return false;
        } catch (RefundFailed $e) {
            $attempts = $refund->attempts + 1;
            $final = $e instanceof RefundNeedsManual || $attempts >= self::MAX_ATTEMPTS;
            $refund->forceFill(['attempts' => $attempts, 'error' => $e->getMessage(), 'status' => $final ? 'failed' : 'pending'])->save();

            return false;
        } catch (Throwable $e) {
            // Natija noma‘lum: provayder pulni qaytargan bo‘lishi mumkin — qayta urinmaymiz, qo‘lda tekshiriladi
            report($e);
            $refund->forceFill(['status' => 'failed', 'error' => 'Natija noma‘lum: provayder kabinetida tekshiring'])->save();

            return false;
        }
        DB::transaction(function () use ($refund, $ref) {
            $this->settle($refund->load('payment', 'order.buyer'), $ref);
        });

        return true;
    }

    /** 'sending' holatida 1 soatdan ortiq qotib qolganlar (jarayon uzilgan) — qo‘lda tekshirish uchun failed. */
    public function releaseStuck(): int
    {
        return Refund::where('status', 'sending')->where('updated_at', '<', now()->subHour())
            ->update(['status' => 'failed', 'error' => 'Natija noma‘lum: provayder kabinetida tekshiring']);
    }

    /** Provayder qaytarishni bajargan: refunds:payable → clearing:{provider}. Tranzaksiya ichida chaqiriladi (jarayon yoki Payme CancelTransaction). */
    public function settle(Refund $refund, string $ref): void
    {
        $this->ledger->transfer("refund:{$refund->id}:paid", 'refund.paid', Ledger::REFUNDS, Ledger::clearing($refund->payment_id ? $refund->payment->provider : 'manual'), $refund->amount_tiyin, $refund);
        $refund->forceFill(['status' => 'refunded', 'external_ref' => $ref, 'error' => null, 'refunded_at' => now()])->save();
        AuditLog::record('refund.paid', $refund, ['meta' => ['order_id' => $refund->order_id, 'amount' => $refund->amount_tiyin]]);
        DB::afterCommit(function () use ($refund) {
            $buyer = $refund->order->buyer;
            $this->notifier->notify($buyer, 'refunded', ['amount' => Money::format($refund->amount_tiyin, $buyer->locale)]);
        });
    }

    /** Payme CancelTransaction (bajarilgan to‘lov): faqat shu to‘lov uchun to‘liq summali kutilayotgan qaytarish bo‘lsa ruxsat. */
    public function pendingFullFor(Payment $payment): ?Refund
    {
        return Refund::where('payment_id', $payment->id)->where('status', 'pending')->where('amount_tiyin', $payment->amount_tiyin)->lockForUpdate()->first();
    }
}
