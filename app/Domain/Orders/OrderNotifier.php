<?php

namespace App\Domain\Orders;

use App\Jobs\SendOrderNotification;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Buyurtma bildirishnomalari: saytdagi ro‘yxat, Telegram (ulangan bo‘lsa) va kerak bo‘lsa SMS (navbatda, SendOrderNotification). Tranzaksiya yakunlangandan keyin yuboriladi. */
class OrderNotifier
{
    /** @param array<string, string|int> $params */
    public function send(User $user, Order $order, string $key, array $params = [], bool $sms = false): void
    {
        DB::afterCommit(fn () => SendOrderNotification::dispatch($user->id, $order->id, $key, $params, $sms));
    }

    /**
     * Keyingi qadam shu odamning javobini kutadi: Telegram ulanmagan bo‘lsa SMS ham boradi (FUNC-24).
     *
     * @param  array<string, string|int>  $params
     */
    public function sendAwaiting(User $user, Order $order, string $key, array $params = []): void
    {
        $this->send($user, $order, $key, $params, sms: ! $user->telegram_chat_id);
    }
}
