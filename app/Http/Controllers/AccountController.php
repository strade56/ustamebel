<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\UserNotice;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Foydalanuvchi hisobi: bildirishnomalar, ism, telefon (faqat ko‘rish), Telegram ulanishi. */
class AccountController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $notices = $user->notices()->latest('id')->limit(30)->get()->map(fn (UserNotice $n) => $n->present());
        $user->notices()->whereNull('read_at')->update(['read_at' => now()]); // sahifa ochildi — o‘qildi

        return Inertia::render('Account', [
            'notices' => $notices,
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
