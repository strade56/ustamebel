<?php

namespace App\Http\Presenters;

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\LedgerAccount;
use App\Domain\Ledger\LedgerEntry;
use App\Domain\Payouts\PayoutService;
use App\Models\Lead;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\Payout;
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
        $open = Order::where('seller_id', $seller->id)->whereNotIn('status', ['closed', 'cancelled'])->with('stages')->get();
        $escrowBalances = LedgerAccount::whereIn('code', $open->map(fn (Order $o) => Ledger::escrow($o->id))->all())->where('balance_tiyin', '>', 0)->pluck('balance_tiyin', 'code');
        $escrow = $escrowBalances->sum();

        // Ustaga chiqarilgan pul (bosqich va nizo qarori) — manba ledger, audit matni emas (ARCH-14)
        $credits = LedgerEntry::where('side', Ledger::CREDIT)
            ->where('ledger_account_id', LedgerAccount::where('code', Ledger::sellerBalance($seller->id))->value('id'))
            ->whereHas('transaction', fn ($q) => $q->whereIn('type', ['stage.released', 'dispute.release']));
        $released = (clone $credits)->with('transaction.entries')->latest('id')->limit(20)->get();
        $month = now()->startOfMonth();
        $paid = (int) (clone $credits)->where('created_at', '>=', $month)->sum('amount_tiyin');
        $prev = (int) (clone $credits)->where('created_at', '>=', $month->copy()->subMonth())->where('created_at', '<', $month)->sum('amount_tiyin');

        $leads = Lead::where('seller_id', $seller->id)->whereNull('refunded_at')->where('created_at', '>=', $month);
        $subscription = $seller->subscription;

        return [
            'month' => mb_convert_case(__('date.month.'.$month->month), MB_CASE_TITLE).' '.$month->year,
            'balance' => $this->ledger->balance(Ledger::sellerBalance($seller->id)),
            'leadBalance' => $this->ledger->balance(Ledger::leadWallet($seller->id)),
            'card' => $seller->payout_card_last4 ? ['brand' => $seller->payout_card_brand, 'last4' => $seller->payout_card_last4] : null,
            'account' => ['bank' => $seller->payout_account['bank'] ?? null, 'mfo' => $seller->payout_account['mfo'] ?? null, 'enabled' => $seller->canWithdraw()],
            'inTransit' => (int) Payout::where('seller_id', $seller->id)->where('status', 'pending')->sum('amount_tiyin'),
            'minPayout' => PayoutService::MIN_SOM,
            'escrow' => ['amount' => (int) $escrow, 'orders' => $escrowBalances->count(), 'disputes' => $open->where('status', 'disputed')->count()], // escrowda puli bor buyurtmalar (QA2-011)
            'paid' => ['amount' => $paid, 'change' => $prev > 0 ? (int) round(($paid - $prev) * 100 / $prev) : null],
            'leads' => ['spent' => (int) (clone $leads)->sum('price_tiyin'), 'count' => (clone $leads)->count(),
                'wins' => Order::where('seller_id', $seller->id)->where('created_at', '>=', $month)->count()],
            'transfers' => $this->transfers($released, $open),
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
     * @param  Collection<int, LedgerEntry>  $released
     * @param  Collection<int, Order>  $open
     * @return list<array<string, mixed>>
     */
    private function transfers($released, $open): array
    {
        // Yozuv egasi: bosqich puli — OrderStage, nizo qarori — Order
        $ids = fn (string $type) => $released->pluck('transaction')->where('type', $type)->pluck('subject_id');
        $stages = OrderStage::with('order')->findMany($ids('stage.released'))->keyBy('id');
        $disputed = Order::findMany($ids('dispute.release'))->keyBy('id');

        $rows = $released->map(function (LedgerEntry $e) use ($stages, $disputed) {
            $tx = $e->transaction;
            $stage = $tx->type === 'stage.released' ? $stages[$tx->subject_id] : null;
            $gross = (int) $tx->entries->where('side', Ledger::DEBIT)->sum('amount_tiyin');

            return [
                'at' => $e->created_at, 'number' => ($stage ? $stage->order : $disputed[$tx->subject_id])->number, 'stage' => $stage->code ?? 'dispute',
                'amount' => $gross, 'fee' => $gross - $e->amount_tiyin, 'status' => 'paid',
            ];
        })->all();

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
