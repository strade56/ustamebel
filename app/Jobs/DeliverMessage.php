<?php

namespace App\Jobs;

use App\Services\Sms\SmsSender;
use App\Services\Telegram\TelegramNotifier;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Bitta kanalga bitta xabar: xato bo‘lsa qayta urinadi, boshqa kanal yoki qabul qiluvchiga ta’sir qilmaydi (ARCH-08). */
class DeliverMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    /** @param 'telegram'|'sms' $channel */
    public function __construct(public string $channel, public string $to, public string $text) {}

    /**
     * Navbat ishlamay qolsa ham asosiy amal (to‘lov, tasdiq) to‘xtamaydi.
     *
     * @param  'telegram'|'sms'  $channel
     */
    public static function push(string $channel, string $to, string $text): void
    {
        try {
            self::dispatch($channel, $to, $text);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function handle(TelegramNotifier $telegram, SmsSender $sms): void
    {
        $this->channel === 'sms' ? $sms->send($this->to, $this->text) : $telegram->send($this->to, $this->text);
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Bildirishnoma yetkazilmadi', ['channel' => $this->channel, 'error' => $e?->getMessage()]);
    }
}
