<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Foydalanuvchi hisobi: ism, telefon (faqat ko‘rish), Telegram ulanishi. */
class AccountController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Account', [
            'account' => [
                'name' => $user->name,
                'phone' => Phone::format($user->phone),
                'telegram' => (bool) $user->telegram_chat_id,
                'bot' => (bool) config('services.telegram.bot'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:60']]);
        $request->user()->update(['name' => trim($data['name'])]);

        return back()->with('status', __('account.saved'));
    }

    public function disconnectTelegram(Request $request): RedirectResponse
    {
        $request->user()->update(['telegram_chat_id' => null]);
        AuditLog::record('telegram.disconnected', $request->user());

        return back()->with('status', __('account.telegram_off'));
    }
}
