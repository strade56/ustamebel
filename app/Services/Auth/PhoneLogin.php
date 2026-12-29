<?php

namespace App\Services\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** SMS kodni tekshirib, foydalanuvchini topadi/yaratadi va tizimga kiritadi (kirish sahifasi va so‘rov formasi uchun). */
class PhoneLogin
{
    public function __construct(private SmsCodeService $codes) {}

    public function login(Request $request, string $phone, string $code): User
    {
        if (! $this->codes->verify($phone, $code)) {
            AuditLog::record('auth.code_failed', User::firstWhere('phone', $phone), ['meta' => ['phone_last4' => substr($phone, -4)]]);
            throw ValidationException::withMessages(['code' => __('auth.code_invalid')]);
        }

        $user = DB::transaction(function () use ($phone) { // rol berilmasa, rolsiz foydalanuvchi ham qolmaydi
            $user = User::firstOrCreate(['phone' => $phone], ['locale' => app()->getLocale()]);
            if ($user->wasRecentlyCreated) {
                $user->assignRole('buyer');
            }

            return $user;
        });
        if ($user->blocked_at) {
            AuditLog::record('auth.blocked', $user);
            throw ValidationException::withMessages(['code' => __('auth.blocked')]);
        }
        $user->forceFill(['phone_verified_at' => $user->phone_verified_at ?? now()])->save();

        // Xodimlar (admin/moderator) uchun "eslab qolish" yo‘q: SMS-OTP yagona omil, 5 yillik cookie xavfli (SEC-02)
        Auth::login($user, remember: ! $user->hasAnyRole(['admin', 'moderator']));
        $request->session()->regenerate();
        $request->session()->forget('sms_phone');
        AuditLog::record('auth.login', $user);

        return $user;
    }
}
