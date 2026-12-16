<?php

namespace App\Http\Controllers\Seller;

use App\Domain\Offers\SubscriptionService;
use App\Domain\Payouts\PayoutService;
use App\Http\Controllers\Controller;
use App\Http\Presenters\SellerFinance;
use App\Models\Plan;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Moliya: balans, yechish, tarif (PLAN §7.6). */
class FinanceController extends Controller
{
    public function show(Request $request, SellerFinance $page): Response
    {
        return Inertia::render('Seller/Finance', $page->build(FeedController::seller($request)));
    }

    /** Butun balansni kartaga yechish (kartasi bo‘lmasa yoki summa kam bo‘lsa — xato). */
    public function withdraw(Request $request, PayoutService $payouts): RedirectResponse
    {
        $payout = $payouts->request(FeedController::seller($request));

        return back()->with($payout->status === 'paid' ? 'status' : 'error', __('finance.payout.'.$payout->status, ['amount' => Money::format($payout->amount_tiyin, $request->user()->locale)]));
    }

    public function plan(Request $request, SubscriptionService $subscriptions): RedirectResponse
    {
        $data = $request->validate(['plan' => ['required', 'exists:plans,code']]);
        $subscriptions->change(FeedController::seller($request), Plan::where('code', $data['plan'])->firstOrFail());

        return back()->with('status', __('finance.plan_changed'));
    }
}
