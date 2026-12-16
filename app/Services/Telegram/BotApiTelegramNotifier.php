<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Http;

/**
 * Telegram Bot API: sendMessage (https://core.telegram.org/bots/api#sendmessage).
 * shortcut: jonli bot tokeni bilan hali sinalmagan (ochiq savol 15) — tokendan keyin tekshirish.
 */
class BotApiTelegramNotifier implements TelegramNotifier
{
    public function __construct(private string $token) {}

    public function send(string $chatId, string $text): void
    {
        Http::timeout(10)->post("https://api.telegram.org/bot{$this->token}/sendMessage", [
            'chat_id' => $chatId,
            'text' => $text,
            'link_preview_options' => ['is_disabled' => true],
        ])->throw();
    }
}
