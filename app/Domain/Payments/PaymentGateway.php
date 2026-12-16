<?php

namespace App\Domain\Payments;

use App\Models\Payment;

/** Provayder to‘lov sahifasiga yo‘naltirish. Natija callback (webhook) orqali keladi. */
interface PaymentGateway
{
    public function checkoutUrl(Payment $payment, string $returnUrl): string;
}
