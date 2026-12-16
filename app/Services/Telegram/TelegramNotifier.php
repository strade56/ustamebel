<?php

namespace App\Services\Telegram;

interface TelegramNotifier
{
    public function send(string $chatId, string $text): void;
}
