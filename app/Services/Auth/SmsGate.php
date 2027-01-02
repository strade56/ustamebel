<?php

namespace App\Services\Auth;

use App\Services\Captcha\Captcha;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Kod so‘rashda CAPTCHA faqat shubhali holatda: bitta IP dan yoki umuman ko‘p so‘rov kelsa (SEC-07). Kalit yo‘q bo‘lsa o‘chiq. */
class SmsGate
{
    public const PER_IP_HOUR = 3;

    public const TOTAL_10_MIN = 30;

    public function __construct(private Captcha $captcha) {}

    public static function enabled(): bool
    {
        return filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret'));
    }

    public function check(string $ip, string $token): void
    {
        if (! self::enabled()) {
            return;
        }
        $suspicious = RateLimiter::tooManyAttempts("sms-gate:$ip", self::PER_IP_HOUR) || RateLimiter::tooManyAttempts('sms-gate', self::TOTAL_10_MIN);
        if ($suspicious && ! $this->captcha->verify($token)) {
            throw ValidationException::withMessages(['captcha' => __('auth.captcha')]);
        }
        RateLimiter::hit("sms-gate:$ip", 3600);
        RateLimiter::hit('sms-gate', 600);
    }
}
