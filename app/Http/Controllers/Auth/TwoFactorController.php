<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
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
        $setup = $user->totp_confirmed_at === null;
        $request->validate(['code' => ['required', 'digits:6'], 'setup_code' => [$setup ? 'required' : 'nullable', 'string', 'max:20']]);
        if ($setup && ! ($user->totp_setup_code && $user->totp_setup_expires_at && now()->lt($user->totp_setup_expires_at) && Hash::check(trim($request->string('setup_code')->toString()), $user->totp_setup_code))) {
            AuditLog::record('auth.2fa_failed', $user, ['meta' => ['field' => 'setup_code']]);
            throw ValidationException::withMessages(['setup_code' => __('twofa.setup_code_invalid')]);
        }
        $secret = $setup ? (string) $request->session()->get('totp_pending') : (string) $user->totp_secret;
        $step = $secret !== '' ? Totp::verify($secret, $request->string('code')->toString()) : null;
        // Bir martalik: bir xil qadam qayta qabul qilinmaydi; shartli UPDATE — ikki parallel so‘rovdan bittasi o‘tadi
        $fresh = $step !== null && User::whereKey($user->id)
            ->where(fn ($q) => $q->whereNull('totp_last_step')->orWhere('totp_last_step', '<', $step))
            ->when($setup, fn ($q) => $q->whereNull('totp_confirmed_at'))
            ->update(['totp_last_step' => $step]) === 1;
        if (! $fresh) {
            AuditLog::record('auth.2fa_failed', $user, ['meta' => ['field' => 'code']]);
            throw ValidationException::withMessages(['code' => __('auth.code_invalid')]);
        }

        if ($setup) {
            $user->forceFill(['totp_secret' => $secret, 'totp_confirmed_at' => now(), 'totp_setup_code' => null, 'totp_setup_expires_at' => null])->save();
        }
        $request->session()->forget('totp_pending');
        $request->session()->put('2fa_ok', true);
        $request->session()->regenerate();
        AuditLog::record($setup ? 'auth.2fa_enabled' : 'auth.2fa_passed', $user);

        return redirect()->intended('/admin');
    }
}
