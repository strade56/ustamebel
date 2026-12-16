<?php

namespace App\Domain\Payouts;

use App\Domain\Ledger\Ledger;
use App\Models\AuditLog;
use App\Models\Payout;
use App\Models\Seller;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Balansdan kartaga yechish: avval ledger (pul "yo‘lda"), keyin provayder; xato bo‘lsa balansga qaytadi. */
class PayoutService
{
    /** Eng kam yechish summasi (so‘m). */
    public const MIN_SOM = 50_000;

    public function __construct(private Ledger $ledger, private PayoutProvider $provider) {}

    /** @param int|null $amount tiyin; null — butun balans */
    public function request(Seller $seller, ?int $amount = null, string $source = 'manual'): Payout
    {
        $balance = $this->ledger->balance(Ledger::sellerBalance($seller->id));
        $amount ??= $balance;
        $this->validate($seller, $amount, $balance);

        $payout = DB::transaction(function () use ($seller, $amount, $source) {
            $payout = Payout::create(['seller_id' => $seller->id, 'amount_tiyin' => $amount, 'card_last4' => $seller->payout_card_last4, 'source' => $source]);
            $this->ledger->transfer("payout:{$payout->id}:request", 'payout.request', Ledger::sellerBalance($seller->id), Ledger::PAYOUTS, $amount, $payout);
            AuditLog::record('payout.requested', $payout, ['meta' => ['seller_id' => $seller->id, 'amount' => $amount, 'source' => $source]]);

            return $payout;
        });

        try {
            $ref = $this->provider->send($payout);
            $payout->update(['status' => 'paid', 'external_ref' => $ref]);
        } catch (PayoutFailed $e) {
            DB::transaction(function () use ($payout, $seller, $amount, $e) {
                $this->ledger->transfer("payout:{$payout->id}:revert", 'payout.revert', Ledger::PAYOUTS, Ledger::sellerBalance($seller->id), $amount, $payout);
                $payout->update(['status' => 'failed', 'error' => $e->getMessage()]);
            });
        }
        AuditLog::record('payout.'.$payout->status, $payout, ['meta' => ['seller_id' => $seller->id]]);

        return $payout;
    }

    /** Har kuni 18:00: kartasi bor, balansi minimumdan oshgan ustalarga. */
    public function daily(): int
    {
        $n = 0;
        foreach (Seller::whereNotNull('payout_card_last4')->get() as $seller) {
            if ($this->ledger->balance(Ledger::sellerBalance($seller->id)) >= Money::fromSom(self::MIN_SOM)) {
                $this->request($seller, null, 'auto');
                $n++;
            }
        }

        return $n;
    }

    private function validate(Seller $seller, int $amount, int $balance): void
    {
        $key = match (true) {
            $seller->payout_card_last4 === null => 'finance.error.no_card',
            $amount < Money::fromSom(self::MIN_SOM) => 'finance.error.min',
            $amount > $balance => 'finance.error.insufficient',
            default => null,
        };
        if ($key) {
            throw ValidationException::withMessages(['amount' => __($key, ['min' => Money::format(Money::fromSom(self::MIN_SOM), app()->getLocale())])]);
        }
    }
}
