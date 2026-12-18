<?php

namespace App\Domain\Refunds;

use App\Models\ProviderTransaction;
use App\Models\Refund;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Click Merchant API: DELETE {base}/payment/reversal/{service_id}/{payment_id}, sarlavha `Auth: merchant_user_id:sha1(timestamp+secret):timestamp`.
 * shortcut: docs.click.uz ga ulanib bo‘lmadi — shakl uchinchi tomon manbalaridan (rasmiy hujjat bilan tasdiqlanmagan). payment_id = click_paydoc_id deb olingan.
 * Prodda CLICK_REFUND_ENABLED=true ni Click sandbox'ida sinab, rasmiy hujjat bilan solishtirgandan keyin yoqing.
 * Click faqat butun to‘lovni qaytaradi. Natija noaniq bo‘lsa (tarmoq/javob) qayta urinilmaydi: pul ikki marta qaytmasin.
 */
class ClickRefundProvider implements RefundProvider
{
    public function refund(Refund $refund): string
    {
        $c = config('payments.click');
        if (! $c['refund_enabled'] || ! $c['merchant_user_id'] || ! $c['secret_key'] || ! $c['service_id']) {
            throw new RefundFailed('Click qaytarishi yoqilmagan');
        }
        if ($refund->amount_tiyin !== $refund->payment->amount_tiyin) {
            throw new RefundNeedsManual('Click to‘lovni faqat to‘liq summaga qaytaradi');
        }
        $tx = ProviderTransaction::where('payment_id', $refund->payment_id)->where('provider', 'click')->where('state', 2)->first();
        $paydoc = $tx?->request_payload['click_paydoc_id'] ?? null;
        if (! $paydoc) {
            throw new RefundNeedsManual('Click to‘lov identifikatori (click_paydoc_id) topilmadi');
        }

        $ts = time();
        try {
            $res = Http::timeout(15)->acceptJson()
                ->withHeaders(['Auth' => "{$c['merchant_user_id']}:".sha1($ts.$c['secret_key']).":$ts"])
                ->delete("{$c['api_url']}/payment/reversal/{$c['service_id']}/$paydoc");
            $body = $res->json();
        } catch (Throwable $e) {
            throw new RefundNeedsManual('Click javobi noaniq: '.$e->getMessage());
        }
        if (! is_array($body) || ! isset($body['error_code'])) {
            throw new RefundNeedsManual('Click javobi noaniq (HTTP '.$res->status().')');
        }
        if ((int) $body['error_code'] !== 0) {
            throw new RefundFailed('Click: '.(int) $body['error_code'].' '.($body['error_note'] ?? ''));
        }
        $tx->update(['state' => -2]);

        return 'click-'.$paydoc;
    }
}
