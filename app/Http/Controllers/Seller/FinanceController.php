<?php

namespace App\Http\Controllers\Seller;

use App\Domain\Offers\SubscriptionService;
use App\Domain\Payments\Gateways;
use App\Domain\Payments\LeadTopupService;
use App\Domain\Payouts\PayoutService;
use App\Http\Controllers\Controller;
use App\Http\Presenters\SellerFinance;
use App\Models\Plan;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Moliya: balans, yechish, tarif (PLAN §7.6). */
class FinanceController extends Controller
{
    public function show(Request $request, SellerFinance $page): Response
    {
        return Inertia::render('Seller/Finance', $page->build(FeedController::seller($request)));
    }

    /** Hisob raqami: admin tasdiqlagach yechish ochiladi. */
    public function account(Request $request, PayoutService $payouts): RedirectResponse
    {
        $request->merge(['account' => preg_replace('/\s+/', '', (string) $request->input('account'))]);
        /** @var array{account: string, mfo: string, bank: string} $data */
        $data = $request->validate(['account' => ['required', 'digits:20'], 'mfo' => ['required', 'digits:5'], 'bank' => ['required', 'string', 'min:2', 'max:80']]);
        $payouts->setAccount(FeedController::seller($request), $data);

        return back()->with('status', __('finance.account.saved'));
    }

    /** Butun balansni hisob raqamiga yechish (rekvizit tasdiqlanmagan yoki summa kam bo‘lsa — xato). */
    public function withdraw(Request $request, PayoutService $payouts): RedirectResponse
    {
        $payout = $payouts->request(FeedController::seller($request));

        return back()->with($payout->status === 'failed' ? 'error' : 'status', __('finance.payout.'.$payout->status, ['amount' => Money::format($payout->amount_tiyin, $request->user()->locale)]));
    }

    /** Lid hamyonini Payme/Click orqali to‘ldirish. */
    public function topup(Request $request, LeadTopupService $topups, Gateways $gateways): HttpResponse
    {
        $data = $request->validate(['amount' => ['required', 'integer'], 'provider' => ['required', 'in:payme,click']]);
        $payment = $topups->start(FeedController::seller($request), (int) $data['amount'], $data['provider']);

        try {
            $url = $gateways->for($payment->provider)->checkoutUrl($payment, route('seller.finance'));
        } catch (RuntimeException $e) {
            $payment->forceFill(['status' => 'cancelled'])->save();
            report($e);

            return back()->withErrors(['amount' => __('payment.unavailable')]);
        }

        return Inertia::location($url);
    }

    public function plan(Request $request, SubscriptionService $subscriptions): RedirectResponse
    {
        $data = $request->validate(['plan' => ['required', 'exists:plans,code']]);
        $subscriptions->change(FeedController::seller($request), Plan::where('code', $data['plan'])->firstOrFail());

        return back()->with('status', __('finance.plan_changed'));
    }
}
