<?php

namespace App\Jobs;

use App\Domain\Offers\LeadPricing;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Services\Telegram\TelegramNotifier;
use App\Support\Money;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Yangi so‘rov haqida mos (tekshirilgan, hudud + tur) ustalarga Telegram xabari. */
class NotifySellersOfRequest implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $requestId) {}

    public function handle(TelegramNotifier $telegram, LeadPricing $pricing): void
    {
        $request = ServiceRequest::with('furnitureType', 'district')->find($this->requestId);
        if (! $request?->acceptsOffers()) {
            return;
        }

        // mos ustalar + (bo‘lsa) murojaat yuborilgan usta; hammasi tekshirilgan va Telegram ulangan
        $sellers = Seller::with('user', 'subscription.plan')->where('status', 'verified')
            ->where(fn ($q) => $q->where(fn ($m) => $m
                ->whereHas('serviceAreas', fn ($a) => $a->whereKey($request->district_id))
                ->whereHas('furnitureTypes', fn ($t) => $t->whereKey($request->furniture_type_id)))
                ->orWhere('id', $request->invited_seller_id))
            ->whereHas('user', fn ($q) => $q->whereNotNull('telegram_chat_id'))
            ->get();

        foreach ($sellers as $seller) {
            // o‘chirib qo‘ygan usta umumiy lentadan xabar olmaydi; unga yuborilgan shaxsiy murojaat esa doim boradi
            if ($seller->id !== $request->invited_seller_id && ! $seller->wantsTelegram('requests')) {
                continue;
            }
            $locale = $seller->user->locale;
            $budget = $request->budget_low_tiyin && $request->budget_high_tiyin
                ? Money::range($request->budget_low_tiyin, $request->budget_high_tiyin, $locale)
                : '—';
            $text = __($seller->id === $request->invited_seller_id ? 'telegram.invited_request' : 'telegram.new_request', [
                'number' => $request->number,
                'type' => $request->furnitureType->localizedName($locale),
                'district' => $request->district->localizedName($locale),
                'budget' => $budget,
                'lead' => Money::format($pricing->quote($seller, $request)['price'], $locale),
                'url' => url("/usta/sorovlar/{$request->id}/taklif"),
            ], $locale);

            try {
                $telegram->send((string) $seller->user->telegram_chat_id, $text);
            } catch (Throwable $e) {
                // Bitta ustaning xatosi qolganlarini to‘xtatmasin
                Log::warning('Telegram yuborilmadi', ['seller' => $seller->id, 'error' => $e->getMessage()]);
            }
        }
    }
}
