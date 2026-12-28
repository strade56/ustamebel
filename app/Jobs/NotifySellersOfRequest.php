<?php

namespace App\Jobs;

use App\Domain\Offers\LeadPricing;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Support\Money;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Yangi so‘rov haqida mos (tekshirilgan, hudud + tur) ustalarga Telegram xabari; shaxsiy murojaat Telegramsiz ustaga SMS bilan boradi (COMP-102). */
class NotifySellersOfRequest implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $requestId) {}

    public function handle(LeadPricing $pricing): void
    {
        $request = ServiceRequest::with('furnitureType', 'district')->find($this->requestId);
        if (! $request?->acceptsOffers()) {
            return;
        }

        // mos ustalar + (bo‘lsa) murojaat yuborilgan usta; hammasi tekshirilgan; umumiy xabar faqat Telegram ulanganlarga
        $sellers = Seller::with('user', 'subscription.plan')->where('status', 'verified')
            ->where(fn ($q) => $q->where(fn ($m) => $m
                ->whereHas('serviceAreas', fn ($a) => $a->whereKey($request->district_id))
                ->whereHas('furnitureTypes', fn ($t) => $t->whereKey($request->furniture_type_id)))
                ->orWhere('id', $request->invited_seller_id))
            ->whereNotIn('id', $request->offers()->select('seller_id')) // qayta ochilganda taklif berganlarga takror bormaydi
            ->where(fn ($q) => $q->whereHas('user', fn ($u) => $u->whereNotNull('telegram_chat_id'))->orWhere('id', $request->invited_seller_id))
            ->get();

        foreach ($sellers as $seller) {
            // o‘chirib qo‘ygan usta umumiy lentadan xabar olmaydi; unga yuborilgan shaxsiy murojaat esa doim boradi
            if ($seller->id !== $request->invited_seller_id && ! $seller->wantsTelegram('requests')) {
                continue;
            }
            $locale = $seller->user->locale;
            $url = url("/usta/sorovlar/{$request->id}/taklif");
            if ($seller->id === $request->invited_seller_id) {
                $seller->notices()->create(['kind' => 'invited_request', 'params' => ['number' => $request->number]]);
                if (! $seller->user->telegram_chat_id) {
                    DeliverMessage::push('sms', $seller->user->phone, __('sms.invited_request', ['number' => $request->number, 'url' => $url], $locale));

                    continue;
                }
            }
            $budget = $request->budget_low_tiyin && $request->budget_high_tiyin
                ? Money::range($request->budget_low_tiyin, $request->budget_high_tiyin, $locale)
                : '—';
            $text = __($seller->id === $request->invited_seller_id ? 'telegram.invited_request' : 'telegram.new_request', [
                'number' => $request->number,
                'type' => $request->furnitureType->localizedName($locale),
                'district' => $request->district->localizedName($locale),
                'budget' => $budget,
                'lead' => Money::format($pricing->quote($seller, $request)['price'], $locale),
                'url' => $url,
            ], $locale);

            // Har usta uchun alohida job: bittasining xatosi yoki sekinligi qolganlarini to‘xtatmaydi
            DeliverMessage::push('telegram', (string) $seller->user->telegram_chat_id, $text);
        }
    }
}
