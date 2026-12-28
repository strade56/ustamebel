<?php

namespace App\Domain\Offers;

use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\Setting;
use App\Support\Money;

/**
 * Lid narxi: settings.lead_price_matrix (byudjetning yuqori chegarasi bo‘yicha) − tarif chegirmasi.
 * Byudjet yo‘q bo‘lsa (kalkulyatorsiz tur) — turning "…dan" narxi olinadi.
 */
class LeadPricing
{
    public function base(ServiceRequest $request): int
    {
        $budget = $request->budget_high_tiyin ?? $request->furnitureType->from_price_tiyin;
        $rows = Setting::get('lead_price_matrix', []);
        foreach ($rows as $row) {
            if ($row['max_budget'] === null || $budget <= Money::fromSom($row['max_budget'])) {
                return Money::fromSom($row['price']);
            }
        }

        // Jadvalda cheksiz qator bo‘lmasa — oxirgi narx (0 bo‘lsa ledger o‘tkazmani rad etadi)
        return Money::fromSom($rows ? end($rows)['price'] : 0);
    }

    /** @return array{price:int, base:int, discount_bps:int} */
    public function quote(Seller $seller, ServiceRequest $request): array
    {
        $base = $this->base($request);
        $discount = $seller->plan()->lead_discount_bps;

        return ['price' => $base - intdiv($base * $discount, 10_000), 'base' => $base, 'discount_bps' => $discount];
    }

    /** Oylik lid limiti qolganmi (Pro — cheksiz). */
    public function quotaLeft(Seller $seller): ?int
    {
        $quota = $seller->plan()->monthly_lead_quota;
        if ($quota === null) {
            return null;
        }

        return max(0, $quota - $seller->leads()->whereNull('refunded_at')->where('created_at', '>=', now()->startOfMonth())->count());
    }
}
