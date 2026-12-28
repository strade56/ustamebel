<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Kunlik SMS byudjeti (SEC-07). Byudjet tugay boshlaganda avval bildirishnomalar, keyin yangi raqamlarga kod to‘xtaydi:
 * soxta raqamlar byudjetni yoqib yuborsa ham mavjud foydalanuvchilar kira olishi uchun joy qoladi.
 */
class BudgetedSmsSender implements SmsSender
{
    /** Har tur kunlik limitning shuncha foizigacha yuboriladi. */
    private const SHARE = [self::NOTICE => 80, self::NEW_LOGIN => 90, self::LOGIN => 100];

    public function __construct(private SmsSender $inner, private int $limit) {}

    public function send(string $phone, string $message, string $kind = self::NOTICE): void
    {
        $key = 'sms-budget:'.now()->format('Y-m-d');
        Cache::add($key, 0, now()->addDays(2));
        $n = (int) Cache::increment($key);

        if ($n > intdiv($this->limit * self::SHARE[$kind], 100)) {
            Cache::decrement($key);
            Log::warning('[sms] kunlik byudjet sabab yuborilmadi', ['kind' => $kind]);
            if ($kind === self::NOTICE) {
                return; // xabarnoma saytda baribir bor; qayta urinish foydasiz
            }
            throw new SmsBudgetExceeded;
        }
        if ($n === intdiv($this->limit * 80, 100)) {
            Log::critical('[sms] kunlik byudjetning 80% i ishlatildi: SMS bildirishnomalar ertagacha to‘xtadi');
        }
        if ($n === $this->limit) {
            Log::critical('[sms] kunlik byudjet tugadi: SMS bilan kirish ertagacha to‘xtadi');
        }
        $this->inner->send($phone, $message, $kind);
    }
}
