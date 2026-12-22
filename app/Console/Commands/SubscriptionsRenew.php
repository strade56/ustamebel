<?php

namespace App\Console\Commands;

use App\Domain\Offers\SubscriptionService;
use Illuminate\Console\Command;

/** Muddati tugagan pullik obunalarni yangilaydi yoki bepul tarifga tushiradi (FUNC-18). */
class SubscriptionsRenew extends Command
{
    protected $signature = 'subscriptions:renew';

    protected $description = 'Pullik obunalarni yangilash';

    public function handle(SubscriptionService $subscriptions): int
    {
        $this->info('Yangilandi: '.$subscriptions->renewDue());

        return self::SUCCESS;
    }
}
