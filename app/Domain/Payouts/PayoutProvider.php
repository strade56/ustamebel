<?php

namespace App\Domain\Payouts;

use App\Models\Payout;

/** Ustaning kartasiga pul yuborish (ochiq savol 11: kanal hali tanlanmagan — hozircha Fake). */
interface PayoutProvider
{
    /**
     * Provayderga idempotentlik kaliti sifatida "payout:{id}" yuboriladi: qayta so‘rov ikkinchi marta to‘lamasin.
     *
     * @return string provayderdagi havola
     *
     * @throws PayoutFailed pul ketmagani aniq
     * @throws PayoutAwaiting pulni xodim qo‘lda o‘tkazadi
     */
    public function send(Payout $payout): string;
}
