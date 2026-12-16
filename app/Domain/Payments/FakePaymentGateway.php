<?php

namespace App\Domain\Payments;

use App\Models\Payment;

/** Sandbox: provayder kalitlari yo‘q (lokal/staging) — o‘zimizning sinov sahifasi muvaffaqiyat/xatoni taqlid qiladi. */
class FakePaymentGateway implements PaymentGateway
{
    public function checkoutUrl(Payment $payment, string $returnUrl): string
    {
        return route('payments.sandbox', $payment);
    }
}
