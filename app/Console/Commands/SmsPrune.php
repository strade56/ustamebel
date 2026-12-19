<?php

namespace App\Console\Commands;

use App\Models\SmsCode;
use Illuminate\Console\Command;

/** Muddati o‘tgan SMS kodlarni o‘chiradi (SEC-21): hash'lar bazada yig‘ilib qolmasin. */
class SmsPrune extends Command
{
    protected $signature = 'sms:prune';

    protected $description = 'Bir kundan eski SMS kodlarni o‘chirish';

    public function handle(): int
    {
        $n = SmsCode::where('expires_at', '<', now()->subDay())->delete();
        $this->info("O‘chirildi: $n");

        return self::SUCCESS;
    }
}
