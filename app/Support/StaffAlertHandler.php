<?php

namespace App\Support;

use App\Services\Telegram\TelegramNotifier;
use Illuminate\Support\Facades\Cache;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Throwable;

/**
 * `critical` yozuvlar xodimlarning Telegram guruhiga ham boradi (ARCH-21). Navbatsiz yuboriladi: navbat to‘xtagani haqida ham xabar beradi.
 * Bir xil matn REPEAT_HOURS da bir marta; kontekst (IP va h.k.) yuborilmaydi — u faqat logda.
 */
class StaffAlertHandler extends AbstractProcessingHandler
{
    public const REPEAT_HOURS = 6;

    public function __construct(private string $chatId)
    {
        parent::__construct(Level::Critical);
    }

    protected function write(LogRecord $record): void
    {
        $key = 'staff-alert:'.md5($record->message);
        try {
            if (Cache::add($key, 1, now()->addHours(self::REPEAT_HOURS))) {
                app(TelegramNotifier::class)->send($this->chatId, mb_substr(config('app.name').' ('.config('app.env')."): {$record->message}", 0, 1000));
            }
        } catch (Throwable) {
            rescue(fn () => Cache::forget($key), report: false); // ogohlantirish xatosi asosiy amalni buzmasin; keyingi safar qayta uriniladi
        }
    }
}
