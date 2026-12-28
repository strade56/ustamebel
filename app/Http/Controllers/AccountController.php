<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SupportTicket;
use App\Models\UserNotice;
use App\Support\NoLink;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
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
                'deletionRequested' => $this->deletion($user->id)->exists(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:60', NoLink::RULE]]);
        $request->user()->update(['name' => trim($data['name'])]);

        return back()->with('status', __('account.saved'));
    }

    /** Shaxsiy ma’lumotni o‘chirish so‘rovi: admin murojaatlar navbatida ko‘radi va bajaradi (SEC-23). */
    public function requestDeletion(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $this->deletion($user->id)->exists()) {
            $ticket = SupportTicket::create(['topic' => SupportTicket::DELETION, 'body' => __('account.delete_body'), 'user_id' => $user->id, 'phone' => $user->phone]);
            AuditLog::record('user.deletion_requested', $user, ['meta' => ['ticket' => $ticket->id]]);
        }

        return back()->with('status', __('account.delete_sent'));
    }

    /** @return Builder<SupportTicket> */
    private function deletion(int $userId): Builder
    {
        return SupportTicket::where('user_id', $userId)->where('topic', SupportTicket::DELETION)->where('status', 'open');
    }

    public function disconnectTelegram(Request $request): RedirectResponse
    {
        $request->user()->update(['telegram_chat_id' => null]);
        AuditLog::record('telegram.disconnected', $request->user());

        return back()->with('status', __('account.telegram_off'));
    }
}
