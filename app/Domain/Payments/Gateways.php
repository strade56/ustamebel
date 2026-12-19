<?php

namespace App\Domain\Payments;

use RuntimeException;

class Gateways
{
    /** Provayder hozir ishlaydimi (prodda muddatli to‘lov hamkori yo‘q → false). */
    public function available(string $provider): bool
    {
        try {
            $this->for($provider);

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    public function for(string $provider): PaymentGateway
    {
        $payme = config('payments.payme');
        $click = config('payments.click');

        return match (true) {
            $provider === 'payme' && $payme['merchant_id'] && $payme['key'] => new PaymeGateway,
            $provider === 'click' && $click['service_id'] && $click['merchant_id'] && $click['secret_key'] => new ClickGateway,
            // shortcut: muddatli to‘lov hamkor banki noma’lum (ochiq savol 2) — hozircha faqat sandbox
            (bool) config('payments.sandbox') => new FakePaymentGateway,
            default => throw new RuntimeException("To‘lov provayderi sozlanmagan: $provider"),
        };
    }
}
