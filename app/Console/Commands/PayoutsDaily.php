<?php

namespace App\Console\Commands;

use App\Domain\Payouts\PayoutService;
use Illuminate\Console\Command;

class PayoutsDaily extends Command
{
    protected $signature = 'payouts:daily';

    protected $description = 'Rekviziti tasdiqlangan ustalarga balansni avtomatik yechish (har kuni 18:00)';

    public function handle(PayoutService $payouts): void
    {
        $this->info('Yechildi: '.$payouts->daily());
    }
}
