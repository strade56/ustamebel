<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Auth\SmsCodeService;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PhoneLoginController extends Controller
{
    public function create(Request $request, SmsCodeService $codes): Response
    {
        if ($request->boolean('yangi')) {
            $request->session()->forget('sms_phone');
        }
        $phone = $request->session()->get('sms_phone');

        return Inertia::render('Auth/Login', [
            'phone' => $phone,
            'resendIn' => $phone ? $codes->secondsUntilResend($phone) : 0,
        ]);
    }

    public function sendCode(Request $request, SmsCodeService $codes): RedirectResponse
    {
        $phone = $this->phone($request);
        $codes->send($phone);
        $request->session()->put('sms_phone', $phone);

        return to_route('login');
    }

    public function verify(Request $request, SmsCodeService $codes): RedirectResponse
    {
        $phone = $this->phone($request);
        $request->validate(['code' => ['required', 'digits:6']]);

        if (! $codes->verify($phone, $request->string('code'))) {
            throw ValidationException::withMessages(['code' => __('auth.code_invalid')]);
        }

        $user = User::firstOrCreate(['phone' => $phone], ['locale' => app()->getLocale()]);
        if ($user->wasRecentlyCreated) {
            $user->assignRole('buyer');
        }
        $user->forceFill(['phone_verified_at' => $user->phone_verified_at ?? now()])->save();

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $request->session()->forget('sms_phone');
        AuditLog::record('auth.login', $user);

        return redirect()->intended('/');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    private function phone(Request $request): string
    {
        $phone = Phone::normalize($request->input('phone'));
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => __('auth.phone_invalid')]);
        }

        return $phone;
    }
}
