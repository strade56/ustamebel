<?php

namespace App\Domain\Orders;

use App\Models\AuditLog;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\ServiceRequest;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    /** Xaridor taklifni tanlaydi: buyurtma + 7 bosqich, qolgan takliflar rad etiladi, so‘rov "ordered". */
    public function select(Offer $offer, User $buyer, ?int $expectedPrice = null): Order
    {
        return DB::transaction(function () use ($offer, $buyer, $expectedPrice) {
            $request = ServiceRequest::whereKey($offer->request_id)->lockForUpdate()->firstOrFail();
            $offer = Offer::with('seller.subscription.plan')->lockForUpdate()->findOrFail($offer->id);
            $fail = fn (string $key) => throw ValidationException::withMessages(['offer' => __($key)]);

            if ($request->buyer_id !== $buyer->id) {
                $fail('order.error.not_yours');
            }
            if (! in_array($request->status, ['open', 'closed'], true) || $offer->status !== 'sent') {
                $fail('order.error.already_ordered');
            }

            if ($offer->isExpired()) {
                $fail('order.error.offer_expired'); // usta eski narxga bog‘lanib qolmaydi (FUNC-111)
            }

            if (! $offer->seller->isVerified()) {
                $fail('order.error.seller_unavailable'); // taklifdan keyin to‘xtatilgan usta
            }

            // Xaridor ko‘rgan narx o‘zgargan bo‘lsa, yangi narxga jim rozi bo‘lib qolmasin (SEC-16)
            if ($expectedPrice !== null && $expectedPrice !== $offer->price_tiyin) {
                $fail('order.error.price_changed');
            }

            $total = $offer->price_tiyin;
            /** @var array{int, int, int} $split */
            $split = Setting::get('escrow_split_bps', [3000, 5000, 2000]);
            $advance = intdiv($total * $split[0], 10_000);
            $production = intdiv($total * $split[1], 10_000);
            $amounts = ['advance' => $advance, 'production' => $production, 'installation' => $total - $advance - $production];
            $request->update(['preferred_date' => $request->measureDate()]); // qayta tanlangan eski so‘rovda sana o‘tib ketgan bo‘lishi mumkin
            $deadline = $request->preferred_date->copy()->addDays($offer->duration_days)->endOfDay();

            $order = Order::forceCreate([
                'request_id' => $request->id,
                'offer_id' => $offer->id,
                'buyer_id' => $buyer->id,
                'seller_id' => $offer->seller_id,
                'total_tiyin' => $total,
                'commission_bps' => $offer->seller->plan()->commission_bps,
                'split_bps' => $split,
                'status' => 'awaiting_advance',
                'deadline_at' => $deadline,
            ]);
            foreach (OrderStage::CODES as $i => $code) {
                $order->stages()->create([
                    'code' => $code,
                    'position' => $i + 1,
                    'status' => $code === 'advance' ? 'awaiting_funding' : 'pending',
                    'amount_tiyin' => $amounts[$code] ?? null,
                    'due_at' => match ($code) {
                        'advance' => now()->addDay(), // 24 soatda to‘lanmasa bekor (5-bosqich taymeri)
                        'measurement' => $request->preferred_date->copy()->endOfDay(),
                        // shortcut: o‘rnatishdan 2 kun oldin (preview: 18-dek / 20-dek); usta kanbanda o‘zgartira oladigan bo‘lsin — 6-bosqich
                        'production' => $deadline->copy()->subDays(2),
                        'installation' => $deadline,
                        default => null,
                    },
                ]);
            }

            $offer->update(['status' => 'selected']);
            $request->offers()->whereKeyNot($offer->id)->where('status', 'sent')->update(['status' => 'rejected']);
            $request->update(['status' => 'ordered']);
            AuditLog::record('order.created', $order, ['actor_id' => $buyer->id, 'to' => 'awaiting_advance', 'meta' => ['offer_id' => $offer->id, 'total_tiyin' => $total]]);

            return $order;
        });
    }

    /**
     * Pul ustaga o‘tmasdan bekor bo‘ldi: so‘rov va boshqa takliflar qaytadi, xaridor boshidan boshlamaydi (FUNC-112).
     * Usta o‘zi voz kechgan bo‘lsa, uning taklifi qaytmaydi.
     */
    public function reopenRequest(Order $order, bool $sellerLeft): void
    {
        $request = ServiceRequest::whereKey($order->request_id)->lockForUpdate()->firstOrFail();
        if ($request->status !== 'ordered') {
            return;
        }
        $request->offers()->where('status', 'rejected')->update(['status' => 'sent']);
        $request->offers()->whereKey($order->offer_id)->update(['status' => $sellerLeft ? 'withdrawn' : 'sent']);
        $request->update(['status' => 'closed']);
        AuditLog::record('request.restored', $request, ['meta' => ['order_id' => $order->id]]);
    }
}
