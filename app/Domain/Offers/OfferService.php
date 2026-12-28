<?php

namespace App\Domain\Offers;

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\LedgerException;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Offer;
use App\Models\Seller;
use App\Models\ServiceRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Taklif yuborish: tekshiruvlar + lid yechish (ledger) + so‘rov hisoblagichi — bitta tranzaksiyada. */
class OfferService
{
    public function __construct(private Ledger $ledger, private LeadPricing $pricing) {}

    /**
     * @param  array{price_tiyin:int, duration_days:int, comment?:?string, portfolio_item_ids?:list<int>, material?:?string, hardware?:?string, measurement_fee_tiyin?:int}  $data
     */
    public function submit(Seller $seller, ServiceRequest $request, array $data): Offer
    {
        return DB::transaction(function () use ($seller, $request, $data) {
            // So‘rov qatorini bloklaymiz: 5-taklif poygasi va ikki marta yuborishning oldini olish
            $request = ServiceRequest::with('furnitureType')->lockForUpdate()->findOrFail($request->id);

            $fail = fn (string $key) => throw ValidationException::withMessages(['offer' => __($key)]);
            if ($request->buyer_id === $seller->user_id) {
                $fail('offer.error.own');
            }
            if (! $seller->isVerified()) {
                $fail('offer.error.not_verified');
            }
            if (! $request->acceptsOffers()) {
                $fail('offer.error.closed');
            }
            if (! $seller->serves($request)) {
                $fail('offer.error.not_matching');
            }
            if ($request->offers()->where('seller_id', $seller->id)->exists()) {
                $fail('offer.error.duplicate');
            }
            Seller::whereKey($seller->id)->lockForUpdate()->first(); // boshqa so‘rovga parallel taklif kvotani oshirib yubormasin (SEC-107)
            if ($this->pricing->quotaLeft($seller) === 0) {
                $fail('offer.error.quota');
            }

            $quote = $this->pricing->quote($seller, $request);
            $offer = Offer::create([
                'request_id' => $request->id,
                'seller_id' => $seller->id,
                'price_tiyin' => $data['price_tiyin'],
                'duration_days' => $data['duration_days'],
                'warranty_months' => $seller->warranty_months,
                'comment' => $data['comment'] ?? null,
                'portfolio_item_ids' => $data['portfolio_item_ids'] ?? [],
                'material' => $data['material'] ?? null,
                'hardware' => $data['hardware'] ?? null,
                'measurement_fee_tiyin' => $data['measurement_fee_tiyin'] ?? 0,
            ]);

            try {
                $tx = $this->ledger->transfer("lead:{$request->id}:{$seller->id}", 'lead.charge', Ledger::leadWallet($seller->id), 'platform:leads', $quote['price'], $offer);
            } catch (LedgerException $e) {
                $e->isInsufficientFunds() ? $fail('offer.error.balance') : throw $e;
            }
            Lead::create([
                'offer_id' => $offer->id,
                'seller_id' => $seller->id,
                'price_tiyin' => $quote['price'],
                'discount_bps' => $quote['discount_bps'],
                'ledger_transaction_id' => $tx->id,
            ]);

            $request->increment('offers_count');
            if ($request->offers_count >= ServiceRequest::MAX_OFFERS) {
                $request->update(['status' => 'closed']);
            }
            $this->updateResponseTime($seller);
            AuditLog::record('offer.sent', $offer, ['meta' => ['request' => $request->number, 'lead_tiyin' => $quote['price']]]);

            return $offer;
        });
    }

    /** O‘rtacha javob vaqti: oxirgi 20 taklif, so‘rov ochilganidan taklifgacha (FUNC-108). */
    private function updateResponseTime(Seller $seller): void
    {
        $minutes = Offer::with('request')->where('seller_id', $seller->id)->latest('id')->limit(20)->get()
            ->avg(fn (Offer $o) => $o->request->created_at->diffInMinutes($o->created_at, true));
        Seller::whereKey($seller->id)->update(['avg_response_minutes' => (int) round((float) $minutes)]);
    }
}
