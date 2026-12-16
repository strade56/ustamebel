<?php

namespace App\Domain\Payouts;

use App\Models\Payout;

class FakePayoutProvider implements PayoutProvider
{
    public function send(Payout $payout): string
    {
        return 'fake-'.$payout->id;
    }
}
