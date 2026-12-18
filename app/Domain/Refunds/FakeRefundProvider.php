<?php

namespace App\Domain\Refunds;

use App\Models\Refund;

class FakeRefundProvider implements RefundProvider
{
    public function refund(Refund $refund): string
    {
        return 'fake-refund-'.$refund->id;
    }
}
