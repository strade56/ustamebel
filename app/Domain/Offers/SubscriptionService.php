<?php

namespace App\Domain\Offers;

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\LedgerException;
use App\Domain\Sellers\SellerNotifier;
use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Seller;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Tarif almashtirish: pullik tarif lid balansidan 1 oyga yechiladi; muddati tugaganda renewDue() yangilaydi yoki bepul tarifga tushiradi. */
class SubscriptionService
{
    public function __construct(private Ledger $ledger, private SellerNotifier $notifier) {}

    /** Muddati o‘tgan pullik obunalar: balansdan yana 1 oyga yechiladi, yetmasa obuna tugaydi (bepul tarif) va usta xabar oladi. */
    public function renewDue(): int
    {
        $n = 0;
        Subscription::with('seller.user', 'plan')->where('status', 'active')->whereNotNull('ends_at')->where('ends_at', '<=', now())->lazyById()->each(function (Subscription $sub) use (&$n) {
            try {
                DB::transaction(function () use ($sub) {
                    $this->ledger->transfer("subscription:{$sub->id}:renew:{$sub->ends_at->timestamp}", 'subscription.charge', Ledger::leadWallet($sub->seller_id), 'platform:subscriptions', (int) $sub->plan->price_tiyin, $sub);
                    $sub->update(['ends_at' => now()->addMonth()]);
                });
                $n++;
            } catch (Throwable $e) {
                // Tarif faqat mablag‘ yetmaganda tushadi; boshqa xato qolgan obunalarni to‘xtatmaydi, ertaga qayta uriniladi
                if (! $e instanceof LedgerException || ! $e->isInsufficientFunds()) {
                    report($e);

                    return;
                }
                $sub->update(['status' => 'ended']);
                $this->notifier->notify($sub->seller, 'plan_lapsed', ['plan' => $sub->plan->code]);
            }
        });

        return $n;
    }

    public function change(Seller $seller, Plan $plan): void
    {
        DB::transaction(function () use ($seller, $plan) {
            // Ikki parallel so‘rov ikki marta yechmasin: joriy tarif qulf ostida qayta o‘qiladi
            if (Seller::whereKey($seller->id)->lockForUpdate()->firstOrFail()->plan()->id === $plan->id) {
                return;
            }
            Subscription::where('seller_id', $seller->id)->where('status', 'active')->update(['status' => 'ended', 'ends_at' => now()]);
            $sub = Subscription::create(['seller_id' => $seller->id, 'plan_id' => $plan->id, 'starts_at' => now(), 'ends_at' => $plan->price_tiyin > 0 ? now()->addMonth() : null, 'status' => 'active']);
            if ($plan->price_tiyin > 0) {
                try {
                    $this->ledger->transfer("subscription:{$sub->id}:charge", 'subscription.charge', Ledger::leadWallet($seller->id), 'platform:subscriptions', (int) $plan->price_tiyin, $sub);
                } catch (LedgerException) {
                    throw ValidationException::withMessages(['plan' => __('finance.error.plan_balance')]);
                }
            }
            AuditLog::record('subscription.changed', $seller, ['meta' => ['plan' => $plan->code]]);
        });
    }
}
