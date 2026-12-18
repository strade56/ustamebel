<?php

namespace App\Domain\Refunds;

use App\Models\Refund;

/** Xaridor to‘lagan provayder orqali pulni qaytarish (Payme/Click adapterlari hali yo‘q — hozircha Fake). */
interface RefundProvider
{
    /**
     * @return string provayderdagi havola
     *
     * @throws RefundFailed|RefundAwaiting
     */
    public function refund(Refund $refund): string;
}
