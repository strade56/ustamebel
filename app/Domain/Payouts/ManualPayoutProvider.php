<?php

namespace App\Domain\Payouts;

use App\Models\Payout;

/** Onlayn kanal tanlanmaguncha (PLAN savol 11): admin pulni bank orqali o‘tkazadi va Admin → Yechishlar’da yopadi. */
class ManualPayoutProvider implements PayoutProvider
{
    public function send(Payout $payout): string
    {
        throw new PayoutAwaiting;
    }
}
