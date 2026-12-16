<?php

namespace App\Domain\Payouts;

use App\Models\Payout;

/** Ustaning kartasiga pul yuborish (ochiq savol 11: kanal hali tanlanmagan — hozircha Fake). */
interface PayoutProvider
{
    /**
     * @return string provayderdagi havola
     *
     * @throws PayoutFailed
     */
    public function send(Payout $payout): string;
}
