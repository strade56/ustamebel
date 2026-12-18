<?php

namespace App\Domain\Sellers;

use App\Models\Seller;
use App\Services\Telegram\TelegramNotifier;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Usta bildirishnomasi: kabinetdagi ro‘yxatga yoziladi va Telegram ulangan bo‘lsa u yerga ham yuboriladi. */
class SellerNotifier
{
    public function __construct(private TelegramNotifier $telegram) {}

    /** @param array<string, string|int> $params */
    public function notify(Seller $seller, string $kind, array $params = []): void
    {
        $seller->notices()->create(['kind' => $kind, 'params' => $params ?: null]);
        $user = $seller->user;
        $group = match (true) {
            str_starts_with($kind, 'certificate') => 'certificates',
            in_array($kind, ['request_closed', 'offer_not_chosen'], true) => 'requests',
            default => 'questions',
        };
        if (! $user->telegram_chat_id || ! $seller->wantsTelegram($group)) {
            return;
        }
        try {
            $this->telegram->send((string) $user->telegram_chat_id, __("sellernotice.$kind", $params, $user->locale).' '.url('/usta/profil'));
        } catch (Throwable $e) {
            Log::warning('Usta bildirishnomasi Telegramga yuborilmadi', ['seller' => $seller->id, 'kind' => $kind, 'error' => $e->getMessage()]);
        }
    }
}
