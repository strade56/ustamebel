<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\ServiceRequest;
use Illuminate\Console\Command;

/** 24 soat o‘tgan ochiq so‘rovlarni yopadi (5 ta taklifda OfferService o‘zi yopadi). */
class CloseExpiredRequests extends Command
{
    protected $signature = 'requests:close';

    protected $description = 'Muddati o‘tgan so‘rovlarni yopish';

    public function handle(): void
    {
        ServiceRequest::where('status', 'open')->where('closes_at', '<=', now())->each(function (ServiceRequest $r) {
            $r->update(['status' => 'closed']);
            AuditLog::record('request.closed', $r, ['meta' => ['reason' => 'timeout']]);
        });
    }
}
