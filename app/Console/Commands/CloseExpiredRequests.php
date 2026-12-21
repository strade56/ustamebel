<?php

namespace App\Console\Commands;

use App\Domain\Users\UserNotifier;
use App\Models\AuditLog;
use App\Models\ServiceRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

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
            ->with('buyer')->lazyById()->each(function (ServiceRequest $r) use ($notifier) {
                try {
                    $buyer = $r->buyer;
                    if ($buyer && Cache::add("request-remind:{$r->id}", 1, now()->addDay())) {
                        $notifier->notify($buyer, 'request_expiring', ['number' => $r->number, 'url' => url("/sorov/{$r->id}/takliflar")]);
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            });

        ServiceRequest::where('status', 'open')->where('closes_at', '<=', now())->lazyById()->each(function (ServiceRequest $r) {
            try {
                $r->update(['status' => 'closed']);
                AuditLog::record('request.closed', $r, ['meta' => ['reason' => 'timeout']]);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }
}
