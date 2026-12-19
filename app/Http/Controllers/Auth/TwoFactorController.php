<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Xodimlar uchun TOTP: birinchi kirishda sozlash, keyin har sessiyada kod. */
class TwoFactorController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasAnyRole(['admin', 'moderator']), 403);
        if ($request->session()->get('2fa_ok')) {
            return redirect()->intended('/admin');
        }
        $setup = $user->totp_confirmed_at === null;
        if ($setup && ! $request->session()->get('totp_pending')) {
            $request->session()->put('totp_pending', Totp::secret());
        }
        $secret = $setup ? (string) $request->session()->get('totp_pending') : null;

        return Inertia::render('Auth/TwoFactor', [
            'setup' => $setup,
            'secret' => $secret,
            'uri' => $secret ? Totp::uri($secret, (string) $user->phone) : null,
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasAnyRole(['admin', 'moderator']), 403);
        $request->validate(['code' => ['required', 'digits:6']]);

        $setup = $user->totp_confirmed_at === null;
        $secret = $setup ? (string) $request->session()->get('totp_pending') : (string) $user->totp_secret;
        $step = $secret !== '' ? Totp::verify($secret, $request->string('code')->toString()) : null;
        // Bir martalik: bir xil qadam qayta qabul qilinmaydi
        if ($step === null || ($user->totp_last_step !== null && $step <= $user->totp_last_step)) {
            throw ValidationException::withMessages(['code' => __('auth.code_invalid')]);
        }

        $user->forceFill(['totp_last_step' => $step] + ($setup ? ['totp_secret' => $secret, 'totp_confirmed_at' => now()] : []))->save();
        $request->session()->forget('totp_pending');
        $request->session()->put('2fa_ok', true);
        $request->session()->regenerate();
        AuditLog::record($setup ? 'auth.2fa_enabled' : 'auth.2fa_passed', $user);

        return redirect()->intended('/admin');
    }
}
