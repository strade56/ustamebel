<?php

namespace App\Domain\Offers;

use App\Domain\Ledger\Ledger;
use App\Domain\Sellers\SellerNotifier;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lid puli usta hamyoniga qaytadi (COMP-12):
 * - unseen: xaridor taklifni UNSEEN_HOURS ichida umuman ochib ko‘rmagan;
 * - blocked: xaridor bloklangan, so‘rovi buyurtmaga aylanmagan (soxta so‘rov).
 * Usta o‘zi qaytarib olgan taklifda lid qaytmaydi.
 */
class LeadRefundService
{
    public const UNSEEN_HOURS = 72;

    /** Bloklangan xaridorning shuncha kundan eski lidlari qaytmaydi. */
    public const BLOCKED_DAYS = 30;

    public function __construct(private Ledger $ledger, private SellerNotifier $notifier) {}

    public function refundUnseen(): void
    {
        $this->each(Lead::where('created_at', '<=', now()->subHours(self::UNSEEN_HOURS))
            ->whereHas('offer', fn (Builder $q) => $q->where('status', 'sent')->whereHas('request', fn (Builder $r) => $r
                ->where(fn (Builder $s) => $s->whereNull('offers_seen_at')->orWhereColumn('offers_seen_at', '<', 'offers.created_at')))), 'unseen');
    }

    public function refundBlocked(User $buyer): void
    {
        $this->each(Lead::where('created_at', '>=', now()->subDays(self::BLOCKED_DAYS))
            ->whereHas('offer', fn (Builder $q) => $q->where('status', 'sent')->whereHas('request', fn (Builder $r) => $r
                ->where('buyer_id', $buyer->id)->where('status', '!=', 'ordered')->whereDoesntHave('order'))), 'blocked');
    }

    /** @param Builder<Lead> $leads */
    private function each(Builder $leads, string $reason): void
    {
        $leads->whereNull('refunded_at')->lazyById()->each(function (Lead $lead) use ($reason) {
            try {
                $this->refund($lead, $reason);
            } catch (Throwable $e) {
                report($e); // bitta lid xatosi qolganini to‘xtatmasin
            }
        });
    }

    private function refund(Lead $lead, string $reason): void
    {
        $done = DB::transaction(function () use ($lead, $reason) {
            $row = Lead::with('offer.request')->whereKey($lead->id)->lockForUpdate()->firstOrFail();
            if ($row->refunded_at) {
                return null;
            }
            $this->ledger->transfer("lead:{$row->id}:refund", 'lead.refund', 'platform:leads', Ledger::leadWallet($row->seller_id), $row->price_tiyin, $row->offer);
            $row->update(['refunded_at' => now()]);
            AuditLog::record('lead.refunded', $row->offer, ['reason' => $reason, 'meta' => ['lead' => $row->id, 'amount' => $row->price_tiyin]]);

            return $row;
        });
        if ($done) {
            $seller = $done->offer->seller()->with('user')->firstOrFail();
            $this->notifier->notify($seller, "lead_refunded_$reason", ['number' => $done->offer->request->number, 'amount' => Money::format($done->price_tiyin, $seller->user->locale)]);
        }
    }
}
