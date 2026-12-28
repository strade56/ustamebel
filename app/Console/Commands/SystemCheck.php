<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

/** Navbat ishlayaptimi (ARCH-21). Rejalashtiruvchining o‘zi tirikligi belgisini `/up` tekshiradi. */
class SystemCheck extends Command
{
    /** Kutayotgan ish shuncha daqiqadan eski bo‘lsa, worker to‘xtagan hisoblanadi. */
    public const QUEUE_MINUTES = 10;

    public const HEARTBEAT = 'scheduler:heartbeat';

    protected $signature = 'system:check';

    protected $description = 'Navbat yoshini tekshirish va rejalashtiruvchi belgisini yangilash';

    public function handle(): int
    {
        Cache::forever(self::HEARTBEAT, now()->timestamp);

        $oldest = Queue::creationTimeOfOldestPendingJob();
        if ($oldest && $oldest < now()->subMinutes(self::QUEUE_MINUTES)->timestamp) {
            Log::critical('[system:check] navbat to‘xtagan: xabarlar yuborilmayapti, workerni tekshiring', ['oldest' => $oldest]);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
