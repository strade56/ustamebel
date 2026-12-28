<?php

namespace App\Domain\Users;

use App\Jobs\DeliverMessage;
use App\Models\User;

/** Foydalanuvchiga xabar: saytdagi ro‘yxat va (ulangan bo‘lsa) Telegram. Matn: `usernotice.<kind>`. */
class UserNotifier
{
    /**
     * @param  array<string, string|int>  $params
     * @param  bool  $smsFallback  javob kutadigan xabar: Telegram ulanmagan bo‘lsa SMS ham boradi
     */
    public function notify(User $user, string $kind, array $params = [], bool $smsFallback = false): void
    {
        $user->notices()->create(['kind' => "usernotice.$kind", 'params' => $params ?: null]);
        $text = __("usernotice.$kind", $params, $user->locale);
        if ($user->telegram_chat_id) {
            DeliverMessage::push('telegram', (string) $user->telegram_chat_id, $text);
        } elseif ($smsFallback) {
            DeliverMessage::push('sms', $user->phone, "UstaMebel: $text");
        }
    }
}
