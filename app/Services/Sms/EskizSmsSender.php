<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Eskiz.uz adapteri. Token keshda saqlanadi, 401 bo‘lsa bir marta yangilanadi.
 * shortcut: endpointlar notify.eskiz.uz ning ommaviy hujjatiga ko‘ra yozilgan, jonli kalit bilan
 * hali sinalmagan — prod’dan oldin sandbox’da tekshirish kerak.
 */
class EskizSmsSender implements SmsSender
{
    private const BASE = 'https://notify.eskiz.uz/api';

    public function __construct(private string $email, private string $password, private string $from) {}

    public function send(string $phone, string $message, string $kind = self::NOTICE): void
    {
        $response = $this->request($phone, $message, $this->token());
        if ($response->status() === 401) {
            Cache::forget('eskiz.token');
            $response = $this->request($phone, $message, $this->token());
        }
        $response->throw();
    }

    private function request(string $phone, string $message, string $token): Response
    {
        return Http::withToken($token)->asForm()->timeout(10)->post(self::BASE.'/message/sms/send', [
            'mobile_phone' => $phone,
            'message' => $message,
            'from' => $this->from,
        ]);
    }

    private function token(): string
    {
        return Cache::remember('eskiz.token', now()->addDays(25), fn () => Http::asForm()->timeout(10)
            ->post(self::BASE.'/auth/login', ['email' => $this->email, 'password' => $this->password])
            ->throw()->json('data.token'));
    }
}
