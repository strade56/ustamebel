<?php

namespace App\Console\Commands;

use App\Domain\Refunds\RefundService;
use Illuminate\Console\Command;

class RefundsProcess extends Command
{
    protected $signature = 'refunds:process';

    protected $description = 'Xaridorga qaytarish so‘rovlarini provayderga yuborish (har soat)';

    public function handle(RefundService $refunds): void
    {
        $this->info('Qaytarildi: '.$refunds->processPending());
    }
}
