<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

/** Navbat ishlayaptimi (ARCH-21), zaxira yangimi (ARCH-24). Rejalashtiruvchining o‘zi tirikligi belgisini `/up` tekshiradi. */
class SystemCheck extends Command
{
    /** Kutayotgan ish shuncha daqiqadan eski bo‘lsa, worker to‘xtagan hisoblanadi. */
    public const QUEUE_MINUTES = 10;

    /** Zaxira har soatda olinadi; shuncha soatdan eski bo‘lsa xabar. */
    public const BACKUP_HOURS = 6;

    public const HEARTBEAT = 'scheduler:heartbeat';

    protected $signature = 'system:check';

    protected $description = 'Navbat va zaxira yoshini tekshirish, rejalashtiruvchi belgisini yangilash';

    public function handle(): int
    {
        Cache::forever(self::HEARTBEAT, now()->timestamp);

        $ok = true;
        $marker = config('services.backup.marker');
        if ($marker && (! is_file($marker) || filemtime($marker) < now()->subHours(self::BACKUP_HOURS)->timestamp)) {
            Log::critical('[system:check] yangi zaxira yo‘q: backup konteynerining logini tekshiring');
            $ok = false;
        }

        $oldest = Queue::creationTimeOfOldestPendingJob();
        if ($oldest && $oldest < now()->subMinutes(self::QUEUE_MINUTES)->timestamp) {
            Log::critical('[system:check] navbat to‘xtagan: xabarlar yuborilmayapti, workerni tekshiring', ['oldest' => $oldest]);
            $ok = false;
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
