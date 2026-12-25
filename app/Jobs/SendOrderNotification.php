<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\User;
use App\Services\Sms\SmsSender;
use App\Services\Telegram\TelegramNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Buyurtma bildirishnomasi (Telegram/SMS) navbatda: Eskiz/Telegram sekinligi HTTP so‘rovni to‘xtatmasin (ARCH-08). */
class SendOrderNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @param array<string, string|int> $params */
    public function __construct(public int $userId, public int $orderId, public string $key, public array $params = [], public bool $sms = false) {}

    public function handle(TelegramNotifier $telegram, SmsSender $smsSender): void
    {
        $user = User::find($this->userId);
        $order = Order::find($this->orderId);
        if (! $user || ! $order) {
            return;
        }
        $text = __("notify.{$this->key}", ['number' => $order->number, 'url' => route('orders.show', $order), ...$this->params], $user->locale);
        // Kanallar mustaqil: Telegram xatosi SMS’ni bekor qilmasin (ARCH-08)
        if ($user->telegram_chat_id) {
            $this->attempt(fn () => $telegram->send((string) $user->telegram_chat_id, $text));
        }
        if ($this->sms) {
            $this->attempt(fn () => $smsSender->send($user->phone, $text));
        }
    }

    private function attempt(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            Log::warning('Bildirishnoma yuborilmadi', ['order' => $this->orderId, 'key' => $this->key, 'error' => $e->getMessage()]);
        }
    }
}
