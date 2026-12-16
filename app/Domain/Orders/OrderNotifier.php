<?php

namespace App\Domain\Orders;

use App\Models\Order;
use App\Models\User;
use App\Services\Sms\SmsSender;
use App\Services\Telegram\TelegramNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Buyurtma bildirishnomalari: Telegram (ulangan bo‘lsa) va kerak bo‘lsa SMS. Tranzaksiya yakunlangandan keyin yuboriladi. */
class OrderNotifier
{
    public function __construct(private TelegramNotifier $telegram, private SmsSender $sms) {}

    /** @param array<string, string|int> $params */
    public function send(User $user, Order $order, string $key, array $params = [], bool $sms = false): void
    {
        DB::afterCommit(function () use ($user, $order, $key, $params, $sms) {
            $text = __("notify.$key", ['number' => $order->number, 'url' => route('orders.show', $order), ...$params], $user->locale);
            try {
                if ($user->telegram_chat_id) {
                    $this->telegram->send((string) $user->telegram_chat_id, $text);
                }
                if ($sms) {
                    $this->sms->send($user->phone, $text);
                }
            } catch (Throwable $e) {
                // Bildirishnoma xatosi pul oqimini to‘xtatmasin
                Log::warning('Bildirishnoma yuborilmadi', ['order' => $order->id, 'key' => $key, 'error' => $e->getMessage()]);
            }
        });
    }
}
