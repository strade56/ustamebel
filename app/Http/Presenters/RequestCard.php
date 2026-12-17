<?php

namespace App\Http\Presenters;

use App\Domain\Offers\LeadPricing;
use App\Models\Seller;
use App\Models\ServiceRequest;

/** Sotuvchi ko‘radigan so‘rov kartasi (lenta va taklif formasi uchun bir xil). Uy raqami va telefon ko‘rsatilmaydi. */
class RequestCard
{
    public function __construct(private LeadPricing $pricing) {}

    /** @return array<string, mixed> */
    public function make(ServiceRequest $r, Seller $seller, ?int $myOfferTiyin = null): array
    {
        $p = $r->estimate?->params;
        $type = $r->furnitureType->localizedName();

        return [
            'id' => $r->id,
            'number' => $r->number,
            'title' => $p ? $type.', '.__('feed.doors_n', ['n' => $p['doors']]) : $type,
            'spec' => $p
                ? "{$p['w']} × {$p['h']} × {$p['d']} mm · {$p['material']}".($p['doors'] >= 3 ? ' · '.__('feed.mirror') : '')
                : __('feed.measure_on', ['date' => __('date.day_month', ['d' => $r->preferred_date->day, 'm' => __('date.month.'.$r->preferred_date->month)]), 'slot' => str_replace('-', '–', $r->preferred_slot)]),
            'place' => $this->place($r),
            'distanceKm' => $this->distance($seller, $r),
            'low' => $r->budget_low_tiyin,
            'high' => $r->budget_high_tiyin,
            'closesAt' => $r->closes_at->toIso8601String(),
            'offersCount' => $r->offers_count,
            'open' => $r->acceptsOffers(),
            'leadPrice' => $this->pricing->quote($seller, $r)['price'],
            'myOffer' => $myOfferTiyin,
            'invited' => $r->invited_seller_id === $seller->id,
        ];
    }

    /** "Chilonzor, 9-kvartal, 14-uy" -> "Chilonzor, 9-kvartal" (uy raqami usta tanlangach ochiladi). */
    private function place(ServiceRequest $r): string
    {
        $district = $r->district->localizedName();
        $parts = array_values(array_filter(array_map('trim', explode(',', $r->address))));
        if (count($parts) > 1) {
            array_pop($parts);
        }
        if (! $parts || mb_strtolower($parts[0]) !== mb_strtolower($district)) {
            array_unshift($parts, $district);
        }

        return implode(', ', array_slice($parts, 0, 2));
    }

    /** Ustaxonadan masofa, km (0,1 aniqlikda), ikkala nuqta ma’lum bo‘lsa. */
    private function distance(Seller $s, ServiceRequest $r): ?float
    {
        if ($s->workshop_lat === null || $r->lat === null) {
            return null;
        }
        [$la1, $lo1, $la2, $lo2] = array_map('deg2rad', [(float) $s->workshop_lat, (float) $s->workshop_lng, (float) $r->lat, (float) $r->lng]);
        $a = sin(($la2 - $la1) / 2) ** 2 + cos($la1) * cos($la2) * sin(($lo2 - $lo1) / 2) ** 2;

        return round(6371 * 2 * asin(min(1, sqrt($a))), 1);
    }
}
