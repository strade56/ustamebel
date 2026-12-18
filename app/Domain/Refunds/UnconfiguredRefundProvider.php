<?php

namespace App\Domain\Refunds;

use App\Models\Refund;

/** Prodda haqiqiy provayder ulanmaguncha: soxta "qaytarildi" yo‘q, so‘rov navbatda qoladi. */
class UnconfiguredRefundProvider implements RefundProvider
{
    public function refund(Refund $refund): string
    {
        throw new RefundFailed('Refund provayderi sozlanmagan');
    }
}
