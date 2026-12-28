<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Buyurtma bildirishnomasi (saytdagi ro‘yxat, Telegram, SMS) navbatda: Eskiz/Telegram sekinligi HTTP so‘rovni to‘xtatmasin (ARCH-08). */
class SendOrderNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @param array<string, string|int> $params */
    public function __construct(public int $userId, public int $orderId, public string $key, public array $params = [], public bool $sms = false) {}

    public function handle(): void
    {
        $user = User::find($this->userId);
        $order = Order::find($this->orderId);
        if (! $user || ! $order) {
            return;
        }
        $params = ['number' => $order->number, 'url' => route('orders.show', $order), ...$this->params];
        $user->notices()->create(['kind' => "notify.{$this->key}", 'params' => $params]);
        $text = __("notify.{$this->key}", $params, $user->locale);
        // Kanallar mustaqil joblar: Telegram xatosi SMS’ni bekor qilmaydi (ARCH-08)
        if ($user->telegram_chat_id) {
            DeliverMessage::push('telegram', (string) $user->telegram_chat_id, $text);
        }
        if ($this->sms) {
            DeliverMessage::push('sms', $user->phone, $text);
        }
    }
}
