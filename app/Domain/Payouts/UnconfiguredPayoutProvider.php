<?php

namespace App\Domain\Payouts;

use App\Models\Payout;

/** Prodda haqiqiy provayder ulanmaguncha: soxta "to‘landi" o‘rniga xato (PayoutService balansni qaytaradi). */
class UnconfiguredPayoutProvider implements PayoutProvider
{
    public function send(Payout $payout): string
    {
        throw new PayoutFailed('Payout provayderi sozlanmagan');
    }
}
