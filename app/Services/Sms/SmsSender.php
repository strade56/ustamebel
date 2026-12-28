<?php

namespace App\Services\Sms;

interface SmsSender
{
    public const NOTICE = 'notice';

    /** Kod hali hisobi yo‘q raqamga */
    public const NEW_LOGIN = 'new_login';

    public const LOGIN = 'login';

    /**
     * @param  string  $phone  normallashtirilgan: 998901234567
     * @param  self::*  $kind
     *
     * @throws SmsBudgetExceeded kirish kodi uchun kunlik byudjet tugagan
     */
    public function send(string $phone, string $message, string $kind = self::NOTICE): void;
}
