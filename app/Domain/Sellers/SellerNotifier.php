<?php

namespace App\Domain\Sellers;

use App\Jobs\DeliverMessage;
use App\Models\Seller;

/** Usta bildirishnomasi: kabinetdagi ro‘yxatga yoziladi va Telegram ulangan bo‘lsa u yerga ham yuboriladi. */
class SellerNotifier
{
    /** @param array<string, string|int> $params */
    public function notify(Seller $seller, string $kind, array $params = []): void
    {
        $seller->notices()->create(['kind' => $kind, 'params' => $params ?: null]);
        $user = $seller->user;
        $group = match (true) {
            str_starts_with($kind, 'certificate') => 'certificates',
            in_array($kind, ['request_closed', 'offer_not_chosen', 'lead_refunded_unseen', 'lead_refunded_blocked'], true) => 'requests',
            default => 'questions',
        };
        if (! $user->telegram_chat_id || ! $seller->wantsTelegram($group)) {
            return;
        }
        DeliverMessage::push('telegram', (string) $user->telegram_chat_id, __("sellernotice.$kind", $params, $user->locale).' '.url('/usta/profil'));
    }
}
