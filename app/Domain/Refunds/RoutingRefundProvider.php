<?php

namespace App\Domain\Refunds;

use App\Models\Refund;

/** To‘lov qaysi provayder orqali kelgan bo‘lsa, qaytarish shu orqali (taksit va boshqalar — sozlanmagan). */
class RoutingRefundProvider implements RefundProvider
{
    public function refund(Refund $refund): string
    {
        return match ($refund->payment->provider) {
            'payme' => (new PaymeRefundProvider)->refund($refund),
            'click' => (new ClickRefundProvider)->refund($refund),
            default => (new UnconfiguredRefundProvider)->refund($refund),
        };
    }
}
