<?php

namespace App\Http\Controllers\Seller;

use App\Domain\Ledger\Ledger;
use App\Domain\Offers\LeadPricing;
use App\Domain\Offers\OfferService;
use App\Domain\Users\UserNotifier;
use App\Http\Controllers\Controller;
use App\Http\Presenters\RequestCard;
use App\Models\AuditLog;
use App\Models\Offer;
use App\Models\PortfolioItem;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OfferController extends Controller
{
    public function create(Request $request, ServiceRequest $serviceRequest, RequestCard $card, LeadPricing $pricing, Ledger $ledger): Response|RedirectResponse
    {
        $seller = FeedController::seller($request);
        $serviceRequest->load('furnitureType', 'district', 'estimate');
        abort_unless($seller->serves($serviceRequest), 404);

        if ($serviceRequest->offers()->where('seller_id', $seller->id)->exists()) {
            return to_route('seller.feed')->with('status', __('offer.already_sent'));
        }

        $others = $serviceRequest->offers()->where('seller_id', '!=', $seller->id);
        $quote = $pricing->quote($seller, $serviceRequest);

        return Inertia::render('Seller/OfferForm', [
            'request' => $card->make($serviceRequest, $seller),
            'preferredDate' => $serviceRequest->preferred_date->toDateString(),
            'others' => (clone $others)->count() ? ['min' => (int) (clone $others)->min('price_tiyin'), 'max' => (int) (clone $others)->max('price_tiyin')] : null,
            'portfolio' => $seller->portfolio()->with('media', 'furnitureType')->latest('id')->get()->map(fn (PortfolioItem $p) => [
                'id' => $p->id,
                'caption' => $p->caption ?? $p->furnitureType?->localizedName() ?? '',
                'url' => $p->getFirstMediaUrl('photo') ?: null,
            ]),
            'quote' => [...$quote, 'plan' => $seller->plan()->code],
            'balance' => $ledger->balance(Ledger::leadWallet($seller->id)),
            'quotaLeft' => $pricing->quotaLeft($seller),
            'warranty' => $seller->warranty_months,
        ]);
    }

    /** Yuborilgan taklif narxini o‘zgartirish: xaridor hali tanlamagan va so‘rov ochiq bo‘lsa. Lid to‘lovi o‘zgarmaydi. */
    public function update(Request $request, Offer $offer, UserNotifier $notifier): RedirectResponse
    {
        $seller = FeedController::seller($request);
        abort_unless($offer->seller_id === $seller->id, 404);
        $data = $request->validate(['price' => ['required', 'integer', 'min:100000', 'max:2000000000']]);

        $req = ServiceRequest::find($offer->request_id);
        if ($offer->status !== 'sent' || ! $req?->acceptsOffers()) {
            throw ValidationException::withMessages(['offer' => __('offer.error.not_editable')]);
        }
        $new = Money::fromSom((int) $data['price']);
        if ($new !== $offer->price_tiyin) {
            AuditLog::record('offer.price_changed', $offer, ['meta' => ['from' => $offer->price_tiyin, 'to' => $new]]);
            $offer->update(['price_tiyin' => $new]);
            if ($buyer = User::find($req->buyer_id)) {
                $notifier->notify($buyer, 'offer_price_changed', ['seller' => $seller->brand_name, 'price' => Money::format($new, $buyer->locale), 'url' => url("/sorov/{$req->id}/takliflar")]);
            }
        }

        return back()->with('status', __('offer.price_saved'));
    }

    /** Taklifni qaytarib olish: lid to‘lovi qaytarilmaydi, so‘rovdagi o‘rin ham bo‘shamaydi (qayta yuborib bo‘lmaydi). */
    public function withdraw(Request $request, Offer $offer, UserNotifier $notifier): RedirectResponse
    {
        $seller = FeedController::seller($request);
        abort_unless($offer->seller_id === $seller->id, 404);
        $req = ServiceRequest::find($offer->request_id);
        if ($offer->status !== 'sent' || ! $req?->acceptsOffers()) {
            throw ValidationException::withMessages(['offer' => __('offer.error.not_editable')]);
        }
        $offer->update(['status' => 'withdrawn']);
        AuditLog::record('offer.withdrawn', $offer, ['meta' => ['request' => $req->number]]);
        if ($buyer = User::find($req->buyer_id)) {
            $notifier->notify($buyer, 'offer_withdrawn', ['seller' => $seller->brand_name, 'number' => $req->number]);
        }

        return back()->with('status', __('offer.withdrawn'));
    }

    public function store(Request $request, ServiceRequest $serviceRequest, OfferService $offers, UserNotifier $notifier): RedirectResponse
    {
        $seller = FeedController::seller($request);
        $data = $request->validate([
            'price' => ['required', 'integer', 'min:100000', 'max:2000000000'], // so‘mda
            'duration_days' => ['required', 'integer', 'between:1,120'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'portfolio_item_ids' => ['nullable', 'array', 'max:6'],
            'portfolio_item_ids.*' => ['integer', Rule::exists('portfolio_items', 'id')->where('seller_id', $seller->id)],
        ]);

        $offers->submit($seller, $serviceRequest, [
            'price_tiyin' => Money::fromSom((int) $data['price']),
            'duration_days' => (int) $data['duration_days'],
            'comment' => $data['comment'] ?? null,
            'portfolio_item_ids' => array_map('intval', $data['portfolio_item_ids'] ?? []),
        ]);

        // Xaridorga faqat birinchi taklif haqida xabar (spam bo‘lmasligi uchun)
        if ($serviceRequest->fresh()?->offers_count === 1 && ($buyer = User::find($serviceRequest->buyer_id))) {
            $notifier->notify($buyer, 'first_offer', ['number' => $serviceRequest->number, 'url' => url("/sorov/{$serviceRequest->id}/takliflar")]);
        }

        return to_route('seller.feed')->with('status', __('offer.sent', ['number' => $serviceRequest->number]));
    }
}
