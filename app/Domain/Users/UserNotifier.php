<?php

namespace App\Domain\Users;

use App\Models\User;
use App\Services\Telegram\TelegramNotifier;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Xaridorga qisqa Telegram xabari (ulangan bo‘lsa). Matn: `usernotice.<kind>`. Xato asosiy amalni to‘xtatmaydi. */
class UserNotifier
{
    public function __construct(private TelegramNotifier $telegram) {}

    /** @param array<string, string|int> $params */
    public function notify(User $user, string $kind, array $params = []): void
    {
        if (! $user->telegram_chat_id) {
            return;
        }
        try {
            $this->telegram->send((string) $user->telegram_chat_id, __("usernotice.$kind", $params, $user->locale));
        } catch (Throwable $e) {
            Log::warning('Foydalanuvchi bildirishnomasi yuborilmadi', ['user' => $user->id, 'kind' => $kind, 'error' => $e->getMessage()]);
        }
    }
}
