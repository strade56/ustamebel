<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Log;

/** Lokal va test uchun: Telegram’ga yubormaydi, laravel.log ga yozadi. */
class LogTelegramNotifier implements TelegramNotifier
{
    /** @var list<array{chat: string, text: string}> */
    public array $sent = [];

    public function send(string $chatId, string $text): void
    {
        $this->sent[] = ['chat' => $chatId, 'text' => $text];
        Log::info("[Telegram] {$chatId}: {$text}");
    }
}
