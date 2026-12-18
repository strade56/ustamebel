<?php

namespace App\Domain\Refunds;

use App\Models\Refund;

/**
 * Payme Merchant API'da savdogar qaytarishni o‘zi boshlay olmaydi: developer.help.paycom.uz/metody-merchant-api/canceltransaction —
 * qaytarish Payme Business kabinetida bajariladi va Payme bizning CancelTransaction'ni chaqiradi (PaymeController::cancel, u shu so‘rovni yopadi).
 * Payme tranzaksiyani faqat to‘liq bekor qiladi, shuning uchun qisman summa qo‘lda ko‘riladi.
 */
class PaymeRefundProvider implements RefundProvider
{
    public function refund(Refund $refund): string
    {
        if ($refund->amount_tiyin !== $refund->payment->amount_tiyin) {
            throw new RefundNeedsManual('Payme tranzaksiyani faqat to‘liq summaga bekor qiladi');
        }

        throw new RefundAwaiting('Payme Business kabinetida tranzaksiyani bekor qiling');
    }
}
