<?php

namespace App\Console\Commands;

use App\Domain\Offers\LeadRefundService;
use App\Domain\Users\UserNotifier;
use App\Models\AuditLog;
use App\Models\ServiceRequest;
use Illuminate\Console\Command;
use Throwable;

/** 24 soat o‘tgan ochiq so‘rovlarni yopadi (5 ta taklifda OfferService o‘zi yopadi) va ko‘rilmagan takliflar lidini qaytaradi. */
class CloseExpiredRequests extends Command
{
    protected $signature = 'requests:close';

    protected $description = 'Muddati o‘tgan so‘rovlarni yopish';

    public function handle(UserNotifier $notifier, LeadRefundService $leads): void
    {
        // Muddatga 3 soatdan kam qolgan, taklifi bor, buyurtma berilmagan so‘rovlar: xaridorga bir marta eslatamiz
        ServiceRequest::where('status', 'open')->where('offers_count', '>', 0)
            ->whereBetween('closes_at', [now(), now()->addHours(3)])->whereDoesntHave('order')
            ->with('buyer')->lazyById()->each(function (ServiceRequest $r) use ($notifier) {
                try {
                    $buyer = $r->buyer;
                    // atomik: faqat birinchi jarayon ustunni NULL dan to‘ldiradi
                    if ($buyer && ServiceRequest::whereKey($r->id)->whereNull('expiry_reminded_at')->update(['expiry_reminded_at' => now()])) {
                        $notifier->notify($buyer, 'request_expiring', ['number' => $r->number, 'url' => url("/sorov/{$r->id}/takliflar")]);
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            });

        ServiceRequest::where('status', 'open')->where('closes_at', '<=', now())->lazyById()->each(function (ServiceRequest $r) {
            try {
                // Shartli: shu payt tanlangan so‘rov «ordered» holida qoladi (ARCH-110)
                if (ServiceRequest::whereKey($r->id)->where('status', 'open')->update(['status' => 'closed'])) {
                    AuditLog::record('request.closed', $r, ['meta' => ['reason' => 'timeout']]);
                }
            } catch (Throwable $e) {
                report($e);
            }
        });

        $leads->refundUnseen();
    }
}
