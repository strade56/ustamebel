<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/** Lokal va test uchun: SMS yubormaydi, laravel.log ga yozadi. */
class LogSmsSender implements SmsSender
{
    /** @var list<array{phone: string, message: string}> */
    public array $sent = [];

    public function send(string $phone, string $message, string $kind = self::NOTICE): void
    {
        $this->sent[] = compact('phone', 'message');
        Log::info("[SMS] {$phone}: {$message}");
    }
}
