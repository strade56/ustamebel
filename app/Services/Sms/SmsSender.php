<?php

namespace App\Services\Sms;

interface SmsSender
{
    /** @param string $phone normallashtirilgan: 998901234567 */
    public function send(string $phone, string $message): void;
}
