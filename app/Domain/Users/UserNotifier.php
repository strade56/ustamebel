<?php

namespace App\Domain\Users;

use App\Jobs\DeliverMessage;
use App\Models\User;

/** Xaridorga qisqa Telegram xabari (ulangan bo‘lsa). Matn: `usernotice.<kind>`. Xato asosiy amalni to‘xtatmaydi. */
class UserNotifier
{
    /** @param array<string, string|int> $params */
    public function notify(User $user, string $kind, array $params = []): void
    {
        if ($user->telegram_chat_id) {
            DeliverMessage::push('telegram', (string) $user->telegram_chat_id, __("usernotice.$kind", $params, $user->locale));
        }
    }
}
