<?php

namespace App\Services\Auth;

use App\Models\SmsCode;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\Hash;

class SmsCodeService
{
    public const TTL_MINUTES = 5;

    public const RESEND_SECONDS = 60;

    public const MAX_ATTEMPTS = 5;

    public function __construct(private SmsSender $sms) {}

    public function secondsUntilResend(string $phone): int
    {
        $last = SmsCode::where('phone', $phone)->latest('id')->first();

        return $last ? max(0, self::RESEND_SECONDS - (int) $last->created_at->diffInSeconds(now())) : 0;
    }

    /** @return int soniyalar: qayta yuborishgacha qolgan vaqt (0 — yuborildi) */
    public function send(string $phone): int
    {
        if ($wait = $this->secondsUntilResend($phone)) {
            return $wait;
        }

        $code = (string) random_int(100000, 999999);
        SmsCode::create([
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);
        $this->sms->send($phone, __('auth.sms_text', ['code' => $code]));

        return 0;
    }

    public function verify(string $phone, string $code): bool
    {
        $row = SmsCode::where('phone', $phone)->whereNull('used_at')->where('expires_at', '>', now())->latest('id')->first();
        if (! $row || $row->attempts >= self::MAX_ATTEMPTS) {
            return false;
        }
        // Atomik: parallel so‘rovlar urinish chegarasini aylanib o‘ta olmasin
        if (SmsCode::whereKey($row->id)->where('attempts', '<', self::MAX_ATTEMPTS)->increment('attempts') === 0) {
            return false;
        }
        if (! Hash::check($code, $row->code_hash)) {
            return false;
        }

        // Atomik: bir xil to‘g‘ri kod bilan parallel so‘rovlardan faqat bittasi o‘tadi
        return SmsCode::whereKey($row->id)->whereNull('used_at')->update(['used_at' => now()]) === 1;
    }
}
