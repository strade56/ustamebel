<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Telegram\TelegramNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class TelegramController extends Controller
{
    /** Bot deep-link: t.me/<bot>?start=<bir martalik token> (1 soat). */
    public function connect(Request $request): RedirectResponse
    {
        $bot = config('services.telegram.bot');
        if (! $bot) {
            return back()->with('error', __('seller.telegram_unavailable'));
        }
        $token = Str::random(32);
        Cache::put("tg-link:$token", $request->user()->id, now()->addHour());

        return redirect()->away("https://t.me/{$bot}?start={$token}");
    }

    /** Bot webhook: faqat "/start <token>" — chat_id ni foydalanuvchiga bog‘laydi. */
    public function webhook(Request $request, TelegramNotifier $telegram): Response
    {
        $secret = (string) config('services.telegram.webhook_secret');
        abort_unless($secret !== '' && hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);

        $chatId = $request->input('message.chat.id');
        if (preg_match('/^\/start\s+([A-Za-z0-9]{32})$/', (string) $request->input('message.text'), $m) && $chatId && $request->input('message.chat.type') === 'private') {
            $user = User::find(Cache::pull("tg-link:{$m[1]}"));
            // Guruh/kanal emas, faqat shaxsiy chat; bitta chat bitta hisobga bog‘lanadi
            if ($user && ! User::where('telegram_chat_id', (string) $chatId)->whereKeyNot($user->id)->exists()) {
                $user->update(['telegram_chat_id' => (string) $chatId]);
                AuditLog::record('telegram.connected', $user);
                $telegram->send((string) $chatId, __('telegram.connected', [], $user->locale));
            }
        }

        // Telegram har doim 200 kutadi, aks holda qayta yuboradi
        return response()->noContent(200);
    }
}
