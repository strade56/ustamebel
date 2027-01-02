<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\PhoneLogin;
use App\Services\Auth\SmsCodeService;
use App\Services\Auth\SmsGate;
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
        // Kirgach shu sahifaga qaytadi; faqat ichki yo‘l (UX-117)
        if (is_string($to = $request->query('qaytish')) && preg_match('~^/(?![/\\\\])[\w/?=&.-]*$~D', $to)) {
            $request->session()->put('url.intended', url($to));
        }
        $phone = $request->session()->get('sms_phone');

        return Inertia::render('Auth/Login', [
            'phone' => $phone,
            'resendIn' => $phone ? $codes->secondsUntilResend($phone) : 0,
        ]);
    }

    public function sendCode(Request $request, SmsCodeService $codes, SmsGate $gate): RedirectResponse
    {
        $phone = self::phoneFrom($request);
        $gate->check((string) $request->ip(), (string) $request->string('captcha'));
        $codes->send($phone);
        $request->session()->put('sms_phone', $phone);

        // Kirish sahifasi ham, so‘rov formasi ham shu yerdan kod so‘raydi
        return redirect()->back(fallback: route('login'));
    }

    public function verify(Request $request, PhoneLogin $login): RedirectResponse
    {
        $phone = self::phoneFrom($request);
        $request->validate(['code' => ['required', 'digits:6']]);
        $login->login($request, $phone, $request->string('code')->toString());

        $user = $request->user();

        return redirect()->intended(match (true) {
            $user->hasRole('measurer') => '/olchovchi',
            $user->hasAnyRole(['moderator', 'admin']) => '/admin',
            $user->hasRole('seller') => '/usta/sorovlar',
            default => '/',
        });
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return redirect('/');
    }

    public static function phoneFrom(Request $request): string
    {
        $phone = Phone::normalize($request->input('phone'));
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => __('auth.phone_invalid')]);
        }

        return $phone;
    }
}
