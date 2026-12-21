<?php

namespace App\Domain\Orders;

use App\Jobs\SendOrderNotification;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Buyurtma bildirishnomalari: Telegram (ulangan bo‘lsa) va kerak bo‘lsa SMS (navbatda, SendOrderNotification). Tranzaksiya yakunlangandan keyin yuboriladi. */
class OrderNotifier
{
    /** @param array<string, string|int> $params */
    public function send(User $user, Order $order, string $key, array $params = [], bool $sms = false): void
    {
        DB::afterCommit(fn () => SendOrderNotification::dispatch($user->id, $order->id, $key, $params, $sms));
    }
}
