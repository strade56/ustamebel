<?php

namespace App\Console\Commands;

use App\Domain\Ledger\LedgerAccount;
use App\Domain\Ledger\LedgerTransaction;
use App\Domain\Orders\EscrowService;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\ProviderTransaction;
use App\Models\Refund;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * To‘lovlar muvofiqligi (ARCH-04). Provayder API’siga so‘rov YO‘Q (Payme o‘zi chaqiradi; Click holat-so‘rovi rasmiy
 * hujjat bilan tasdiqlanmagan) — faqat o‘z bazamizdagi ziddiyatlar:
 *  1) provayder to‘lovni bajargan (state=2), lekin to‘lov yopilmagan → fund() qayta (idempotent);
 *  2) pul olingan, lekin to‘lov bekor/xato → Log::critical (qo‘lda hal qilinadi);
 *  3) to‘lov "paid", lekin ledgerda yozuv yo‘q → Log::critical;
 *  4) yopiq yoki bekor buyurtma escrowida pul qolgan → Log::critical (ARCH-26);
 *  5) natijasi noma‘lum yoki qo‘lda o‘tkazilishi kechikkan yechish → Log::critical (Admin → Yechishlar);
 *  6) xodim bajarishi kerak bo‘lgan qaytarish 24 soatdan oshgan → Log::critical (Admin → Qaytarishlar, FUNC-04);
 *  7) 48 soatdan eski, pul tushmagan ochiq to‘lovlar → cancelled.
 */
class PaymentsReconcile extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'To‘lovlar va ledger muvofiqligini tekshirish (har 10 daqiqa)';

    public const STALE_HOURS = 48;

    public const REFUND_HOURS = 24;

    public function handle(EscrowService $escrow): int
    {
        $fixed = $problems = $closed = 0;

        ProviderTransaction::with('payment')->where('state', 2)->whereHas('payment', fn ($q) => $q->whereIn('status', ['created', 'pending']))
            ->lazyById()->each(function (ProviderTransaction $tx) use ($escrow, &$fixed) {
                try {
                    $escrow->fund($tx->payment);
                    $fixed++;
                    AuditLog::record('payment.reconciled', $tx->payment, ['meta' => ['provider' => $tx->provider, 'tx' => $tx->id]]);
                } catch (Throwable $e) {
                    report($e);
                }
            });

        ProviderTransaction::where('state', 2)->whereHas('payment', fn ($q) => $q->whereIn('status', ['cancelled', 'failed']))
            ->each(function (ProviderTransaction $tx) use (&$problems) {
                Log::critical("[payments:reconcile] pul olingan, lekin to‘lov #{$tx->payment_id} yopilgan (provider tx #{$tx->id})");
                $problems++;
            });

        Payment::where('status', 'paid')
            ->whereNotExists(LedgerTransaction::whereRaw("idempotency_key = 'payment:' || payments.id || ':funded'"))
            ->lazyById()->each(function (Payment $p) use (&$problems) {
                Log::critical("[payments:reconcile] to‘lov #{$p->id} 'paid', lekin ledgerda yozuv yo‘q");
                $problems++;
            });

        LedgerAccount::where('code', 'like', 'escrow:order:%')->where('balance_tiyin', '>', 0)->lazyById()->each(function (LedgerAccount $a) use (&$problems) {
            $id = (int) substr($a->code, strlen('escrow:order:'));
            if (Order::whereKey($id)->whereIn('status', ['closed', 'cancelled'])->exists()) {
                Log::critical("[payments:reconcile] yopiq buyurtma #{$id} escrowida {$a->balance_tiyin} tiyin qolgan");
                $problems++;
            }
        });

        Payout::stuck()->lazyById()->each(function (Payout $p) use (&$problems) {
            Log::critical("[payments:reconcile] yechish #{$p->id} ".($p->manual_at ? 'o‘tkazilmagan' : 'natijasi noma‘lum'));
            $problems++;
        });

        Refund::needsStaff()->where('created_at', '<', now()->subHours(self::REFUND_HOURS))->lazyById()->each(function (Refund $r) use (&$problems) {
            Log::critical("[payments:reconcile] qaytarish #{$r->id} xodimni ".self::REFUND_HOURS.' soatdan beri kutmoqda');
            $problems++;
        });

        $closed = Payment::whereIn('status', ['created', 'pending'])->where('created_at', '<', now()->subHours(self::STALE_HOURS))
            ->whereDoesntHave('transactions', fn ($q) => $q->where('state', 2))
            ->update(['status' => 'cancelled']);

        $this->info("Tiklandi: $fixed, muammo: $problems, yopildi: $closed");

        return $problems ? self::FAILURE : self::SUCCESS;
    }
}
