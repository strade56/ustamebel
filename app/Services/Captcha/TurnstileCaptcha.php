<?php

namespace App\Services\Captcha;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Cloudflare Turnstile. Foydalanuvchi IP manzili yuborilmaydi (ixtiyoriy maydon). */
class TurnstileCaptcha implements Captcha
{
    public function __construct(private string $secret) {}

    public function verify(string $token): bool
    {
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }
        try {
            $r = Http::asForm()->connectTimeout(3)->timeout(6)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', ['secret' => $this->secret, 'response' => $token]);
        } catch (ConnectionException) {
            $r = null;
        }
        $errors = (array) $r?->json('error-codes', []);
        if (! $r?->successful() || in_array('internal-error', $errors, true)) {
            Log::warning('[captcha] Turnstile javob bermadi, kirish to‘silmadi'); // SMS baribir IP, raqam va kunlik byudjet bilan cheklangan

            return true;
        }
        if (array_intersect($errors, ['invalid-input-secret', 'missing-input-secret'])) {
            Log::critical('[captcha] TURNSTILE_SECRET noto‘g‘ri: shubhali deb topilgan foydalanuvchilar kira olmayapti');
        }

        return $r->json('success') === true;
    }
}
