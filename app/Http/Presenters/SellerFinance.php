<?php

namespace App\Http\Presenters;

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\LedgerAccount;
use App\Domain\Payouts\PayoutService;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\Lead;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\Plan;
use App\Models\Seller;
use App\Support\Dates;
use Illuminate\Support\Collection;

/** Moliya (Moliya.html): balans, escrowda, o‘tkazmalar tarixi, tarif, lid to‘lovlari. */
class SellerFinance
{
    public function __construct(private Ledger $ledger) {}

    /** @return array<string, mixed> */
    public function build(Seller $seller): array
    {
        $orders = Order::where('seller_id', $seller->id)->with('stages')->get();
        $open = $orders->whereNotIn('status', ['closed', 'cancelled']);
        $escrowBalances = LedgerAccount::whereIn('code', $open->map(fn (Order $o) => Ledger::escrow($o->id))->all())->where('balance_tiyin', '>', 0)->pluck('balance_tiyin', 'code');
        $escrow = $escrowBalances->sum();

        // Faqat ro‘yxat uchun oxirgi 20 ta; oylik summa uchun esa faqat o‘tgan oydan beri yozuvlar (ARCH-14)
        $base = AuditLog::where('event', 'order.stage_released')->where('subject_type', (new Order)->getMorphClass())
            ->whereIn('subject_id', $orders->pluck('id'));
        $released = (clone $base)->latest('id')->limit(20)->get();
        $month = now()->startOfMonth();
        $recent = (clone $base)->where('created_at', '>=', $month->copy()->subMonth())->get(['created_at', 'meta']);
        $net = fn ($from, $to) => (int) $recent->filter(fn (AuditLog $a) => $a->created_at >= $from && $a->created_at < $to)
            ->sum(fn (AuditLog $a) => (int) $a->meta['amount'] - (int) $a->meta['fee']);
        // Nizo qarori bilan ustaga o‘tgan pul (QA2-010) audit'da yo‘q — dispute jadvalidan
        $disputes = Dispute::whereIn('order_id', $orders->pluck('id'))->where('status', 'resolved')->where('release_tiyin', '>', 0)
            ->where('resolved_at', '>=', $month->copy()->subMonth())->get();
        $fee = fn (Dispute $d) => intdiv($d->release_tiyin * (int) $orders->firstWhere('id', $d->order_id)->commission_bps + 5000, 10_000);
        $netD = fn ($from, $to) => (int) $disputes->filter(fn (Dispute $d) => $d->resolved_at >= $from && $d->resolved_at < $to)->sum(fn (Dispute $d) => $d->release_tiyin - $fee($d));
        $paid = $net($month, $month->copy()->addMonth()) + $netD($month, $month->copy()->addMonth());
        $prev = $net($month->copy()->subMonth(), $month) + $netD($month->copy()->subMonth(), $month);

        $leads = Lead::where('seller_id', $seller->id)->whereNull('refunded_at')->where('created_at', '>=', $month);
        $number = $orders->pluck('number', 'id');
        $subscription = $seller->subscription;

        return [
            'month' => mb_convert_case(__('date.month.'.$month->month), MB_CASE_TITLE).' '.$month->year,
            'balance' => $this->ledger->balance(Ledger::sellerBalance($seller->id)),
            'leadBalance' => $this->ledger->balance(Ledger::leadWallet($seller->id)),
            'card' => $seller->payout_card_last4 ? ['brand' => $seller->payout_card_brand, 'last4' => $seller->payout_card_last4] : null,
            'minPayout' => PayoutService::MIN_SOM,
            'escrow' => ['amount' => (int) $escrow, 'orders' => $escrowBalances->count(), 'disputes' => $open->where('status', 'disputed')->count()], // escrowda puli bor buyurtmalar (QA2-011)
            'paid' => ['amount' => $paid, 'change' => $prev > 0 ? (int) round(($paid - $prev) * 100 / $prev) : null],
            'leads' => ['spent' => (int) (clone $leads)->sum('price_tiyin'), 'count' => (clone $leads)->count(),
                'wins' => $orders->where('created_at', '>=', $month)->count()],
            'transfers' => $this->transfers($released, $open, $number->all(), $disputes, $fee),
            'plans' => Plan::orderBy('price_tiyin')->get()->map(fn (Plan $p) => [
                'code' => $p->code, 'price' => (int) $p->price_tiyin, 'commissionBps' => $p->commission_bps,
                'leadDiscountBps' => $p->lead_discount_bps, 'quota' => $p->monthly_lead_quota, 'current' => $p->code === $seller->plan()->code,
            ]),
            'nextCharge' => $subscription?->ends_at && $seller->plan()->price_tiyin > 0 ? ['date' => Dates::day($subscription->ends_at), 'amount' => (int) $seller->plan()->price_tiyin] : null,
            'leadRows' => Lead::where('seller_id', $seller->id)->with('offer.request.furnitureType', 'offer.request.district')->latest('id')->limit(10)->get()
                ->map(fn (Lead $l) => [
                    'date' => Dates::day($l->created_at),
                    'title' => $l->offer->request->furnitureType->localizedName().' · '.$l->offer->request->district->localizedName(),
                    'price' => (int) $l->price_tiyin,
                    'refunded' => $l->refunded_at !== null,
                ]),
        ];
    }

    /**
     * Chiqarilgan bosqichlar + hali chiqmaganlari (xaridor tasdig‘ida / nizoda).
     *
     * @param  Collection<int, AuditLog>  $released
     * @param  Collection<int, Order>  $open
     * @param  array<int, string>  $number
     * @param  Collection<int, Dispute>  $disputes
     * @return list<array<string, mixed>>
     */
    private function transfers($released, $open, array $number, $disputes, \Closure $fee): array
    {
        $rows = $released->take(20)->map(fn (AuditLog $a) => [
            'at' => $a->created_at, 'number' => $number[$a->subject_id] ?? '', 'stage' => $a->meta['stage'],
            'amount' => (int) $a->meta['amount'], 'fee' => (int) $a->meta['fee'], 'status' => 'paid',
        ])->all();

        foreach ($disputes as $d) {
            $rows[] = ['at' => $d->resolved_at, 'number' => $number[$d->order_id] ?? '', 'stage' => 'dispute',
                'amount' => (int) $d->release_tiyin, 'fee' => $fee($d), 'status' => 'paid'];
        }

        foreach ($open as $o) {
            foreach ($o->stages->whereIn('code', OrderStage::PAID) as $s) {
                $pending = $s->status === 'awaiting_confirmation' || ($s->code === 'installation' && $o->status === 'acceptance');
                $frozen = $s->status === 'disputed' || ($o->status === 'disputed' && $s->code === ($o->status_before_dispute ?? '') && $s->funded_at);
                if ($pending || $frozen) {
                    $rows[] = [
                        'at' => $s->submitted_at ?? $s->funded_at ?? $o->updated_at, 'number' => $o->number, 'stage' => $s->code,
                        'amount' => (int) $s->amount_tiyin, 'fee' => intdiv((int) $s->amount_tiyin * $o->commission_bps + 5000, 10_000),
                        'status' => $frozen ? 'disputed' : 'awaiting',
                    ];
                }
            }
        }
        usort($rows, fn ($a, $b) => $b['at'] <=> $a['at']);

        return array_map(fn ($r) => [...$r, 'at' => Dates::day($r['at'])], array_slice($rows, 0, 20));
    }
}
