<?php

namespace App\Domain\Payments;

use App\Models\Payment;

/** Payme checkout (GET): base64("m=…;ac.payment_id=…;a=<tiyin>;c=<qaytish>;l=<til>"), developer.help.paycom.uz. */
class PaymeGateway implements PaymentGateway
{
    public function checkoutUrl(Payment $payment, string $returnUrl): string
    {
        $c = config('payments.payme');
        $lang = app()->getLocale() === 'ru' ? 'ru' : 'uz';
        $params = "m={$c['merchant_id']};ac.{$c['account_field']}={$payment->id};a={$payment->amount_tiyin};c={$returnUrl};l={$lang}";

        return rtrim((string) $c['checkout_url'], '/').'/'.base64_encode($params);
    }
}
