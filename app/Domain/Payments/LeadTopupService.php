<?php

namespace App\Domain\Payments;

use App\Domain\Ledger\Ledger;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Seller;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Ustaning lid hamyonini Payme/Click orqali to‘ldirish: clearing:{provider} → seller:N:lead_wallet. Muddatli to‘lov yo‘q. */
class LeadTopupService
{
    public const MIN_SOM = 50_000;

    public const MAX_SOM = 10_000_000;

    public const PROVIDERS = ['payme', 'click'];

    public function __construct(private Ledger $ledger) {}

    public function start(Seller $seller, int $som, string $provider): Payment
    {
        if ($som < self::MIN_SOM || $som > self::MAX_SOM || ! in_array($provider, self::PROVIDERS, true)) {
            throw ValidationException::withMessages(['amount' => __('finance.topup.range', ['min' => Money::format(Money::fromSom(self::MIN_SOM)), 'max' => Money::format(Money::fromSom(self::MAX_SOM))])]);
        }
        $payment = Payment::forceCreate([
            'purpose' => 'lead_topup', 'seller_id' => $seller->id, 'provider' => $provider,
            'amount_tiyin' => Money::fromSom($som), 'stage_codes' => [],
        ]);
        AuditLog::record('topup.started', $payment, ['meta' => ['seller_id' => $seller->id, 'amount' => $payment->amount_tiyin, 'provider' => $provider]]);

        return $payment;
    }

    /** To‘lov tushdi (webhook yoki sandbox). Idempotent. */
    public function fund(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status === 'paid') {
                return;
            }
            $this->ledger->transfer("payment:{$payment->id}:funded", 'topup.funded', Ledger::clearing($payment->provider), Ledger::leadWallet((int) $payment->seller_id), $payment->amount_tiyin, $payment, ['seller_id' => $payment->seller_id]);
            $payment->forceFill(['status' => 'paid', 'paid_at' => now(), 'error_code' => null, 'error_note' => null])->save();
            AuditLog::record('topup.funded', $payment, ['meta' => ['seller_id' => $payment->seller_id, 'amount' => $payment->amount_tiyin, 'provider' => $payment->provider]]);
        });
    }
}
