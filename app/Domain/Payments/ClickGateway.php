<?php

namespace App\Domain\Payments;

use App\Models\Payment;

/** Click to‘lov tugmasi: my.click.uz/services/pay?… (summa so‘mda, N.NN). */
class ClickGateway implements PaymentGateway
{
    public function checkoutUrl(Payment $payment, string $returnUrl): string
    {
        $c = config('payments.click');

        return $c['pay_url'].'?'.http_build_query([
            'service_id' => $c['service_id'],
            'merchant_id' => $c['merchant_id'],
            'amount' => self::decimal($payment->amount_tiyin),
            'transaction_param' => $payment->id,
            'return_url' => $returnUrl,
        ]);
    }

    /** 258000000 tiyin -> "2580000.00" */
    public static function decimal(int $tiyin): string
    {
        return intdiv($tiyin, 100).'.'.str_pad((string) ($tiyin % 100), 2, '0', STR_PAD_LEFT);
    }

    /** "2580000.00" / "2580000" / "2580000.5" -> tiyin; noto‘g‘ri format — null. Float ishlatilmaydi. */
    public static function tiyin(string $amount): ?int
    {
        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', trim($amount), $m)) {
            return null;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }
}
