<?php

namespace App\Console\Commands;

use App\Domain\Users\UserNotifier;
use App\Models\AuditLog;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** 24 soat o‘tgan ochiq so‘rovlarni yopadi (5 ta taklifda OfferService o‘zi yopadi). */
class CloseExpiredRequests extends Command
{
    protected $signature = 'requests:close';

    protected $description = 'Muddati o‘tgan so‘rovlarni yopish';

    public function handle(UserNotifier $notifier): void
    {
        // Muddatga 3 soatdan kam qolgan, taklifi bor, buyurtma berilmagan so‘rovlar: xaridorga bir marta eslatamiz
        ServiceRequest::where('status', 'open')->where('offers_count', '>', 0)
            ->whereBetween('closes_at', [now(), now()->addHours(3)])->whereDoesntHave('order')
            ->each(function (ServiceRequest $r) use ($notifier) {
                $buyer = User::find($r->buyer_id);
                if ($buyer && Cache::add("request-remind:{$r->id}", 1, now()->addDay())) {
                    $notifier->notify($buyer, 'request_expiring', ['number' => $r->number, 'url' => url("/sorov/{$r->id}/takliflar")]);
                }
            });

        ServiceRequest::where('status', 'open')->where('closes_at', '<=', now())->each(function (ServiceRequest $r) {
            $r->update(['status' => 'closed']);
            AuditLog::record('request.closed', $r, ['meta' => ['reason' => 'timeout']]);
        });
    }
}
