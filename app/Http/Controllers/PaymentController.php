<?php

namespace App\Http\Controllers;

use App\Domain\Orders\EscrowService;
use App\Domain\Orders\OrderTransitionException;
use App\Domain\Payments\FakePaymentGateway;
use App\Domain\Payments\Gateways;
use App\Domain\Payments\PaymentService;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** To‘lov oynasi (Tolov.html, xato holati — Holatlar.html) va sandbox. */
class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    public function show(Request $request, Order $order, OrderStage $stage, Gateways $gateways): Response|RedirectResponse
    {
        abort_unless($order->buyer_id === $request->user()->id, 404);
        if (! $this->payments->isPayable($order, $stage)) {
            return to_route('orders.show', $order);
        }
        $remaining = (int) $this->payments->unfunded($order)->sum('amount_tiyin');
        $last = $order->payments()->where('order_stage_id', $stage->id)->latest('id')->first();

        return Inertia::render('Orders/Pay', [
            'order' => ['id' => $order->id, 'number' => $order->number, 'total' => $order->total_tiyin],
            'stage' => [
                'code' => $stage->code,
                'position' => $stage->position,
                'amount' => $stage->amount_tiyin,
                'bps' => $order->split_bps[array_search($stage->code, OrderStage::PAID, true)] ?? null,
            ],
            'installment' => ['amount' => $remaining, 'plan' => $this->payments->installmentPlan($remaining), 'available' => $gateways->available('installment')],
            'error' => $last?->status === 'failed' ? [
                'provider' => $last->provider,
                'code' => $last->error_code,
                'note' => $last->error_note,
                'at' => __('date.day_month', ['d' => $last->failed_at->day, 'm' => __('date.month_short.'.$last->failed_at->month)]).', '.$last->failed_at->format('H:i'),
            ] : null,
        ]);
    }

    public function start(Request $request, Order $order, OrderStage $stage, Gateways $gateways): HttpResponse
    {
        abort_unless($order->buyer_id === $request->user()->id, 404);
        $data = $request->validate([
            'provider' => ['required', Rule::in(Payment::PROVIDERS)],
            'months' => ['nullable', 'required_if:provider,installment', Rule::in(PaymentService::MONTHS)],
        ]);

        // start() oldingi faol to‘lovlarni bekor qiladi — shuning uchun provayderni avval tekshiramiz
        if (! $gateways->available($data['provider'])) {
            return back()->withErrors(['payment' => __('payment.unavailable')]);
        }

        try {
            $payment = $this->payments->start($order, $stage, $request->user(), $data['provider'], isset($data['months']) ? (int) $data['months'] : null);
        } catch (OrderTransitionException $e) {
            return back()->withErrors(['payment' => __($e->key)]);
        }

        try {
            $url = $gateways->for($payment->provider)->checkoutUrl($payment, route('payments.return', [$order, $payment]));
        } catch (RuntimeException $e) {
            // Provayder sozlanmagan (masalan prodda muddatli to‘lov): 500 o‘rniga xabar, to‘lov bekor
            $payment->forceFill(['status' => 'cancelled'])->save();
            report($e);

            return back()->withErrors(['payment' => __('payment.unavailable')]);
        }

        return Inertia::location($url);
    }

    /** Provayderdan qaytish: webhook hali kelmagan bo‘lishi mumkin, buyurtma sahifasi “tekshirilmoqda” holatini ko‘rsatadi (UX-112). */
    public function returned(Request $request, Order $order, Payment $payment): RedirectResponse
    {
        abort_unless($order->buyer_id === $request->user()->id, 404);

        return $payment->status === 'failed'
            ? to_route('payments.show', [$order, $payment->stage()->firstOrFail()->code])
            : to_route('orders.show', [$order, 'tolov' => $payment->id]);
    }

    /** Sandbox: provayder sahifasi o‘rnida (faqat payments.sandbox yoqilganda). */
    public function sandbox(Request $request, Payment $payment): Response
    {
        $this->sandboxGuard($request, $payment);

        return Inertia::render('Payments/Sandbox', [
            'payment' => [
                'id' => $payment->id,
                'provider' => $payment->provider,
                'amount' => $payment->amount_tiyin,
                'months' => $payment->months,
                'order' => $payment->order_id ? $payment->order->number : __('finance.topup.title'),
                'payable' => $this->payments->acceptsFunds($payment),
            ],
        ]);
    }

    public function sandboxComplete(Request $request, Payment $payment, EscrowService $escrow): RedirectResponse
    {
        $this->sandboxGuard($request, $payment);
        $outcome = $request->validate(['outcome' => ['required', Rule::in(['success', 'fail'])]])['outcome'];
        if ($payment->isTopup()) {
            return $this->sandboxTopup($payment, $outcome, $escrow);
        }
        $order = $payment->order;
        $stage = $payment->stage()->firstOrFail();

        if (! $this->payments->acceptsFunds($payment)) {
            return to_route('orders.show', $order);
        }
        if ($outcome === 'fail') {
            $this->payments->fail($payment, 'P-51', __('payment.sandbox_fail_note', ['provider' => __("payment.provider.{$payment->provider}")]));

            return to_route('payments.show', [$order, $stage->code]);
        }
        $escrow->fund($payment);

        return to_route('orders.show', $order)->with('status', __('payment.done'));
    }

    private function sandboxTopup(Payment $payment, string $outcome, EscrowService $escrow): RedirectResponse
    {
        if ($this->payments->acceptsFunds($payment)) {
            if ($outcome === 'fail') {
                $this->payments->fail($payment, 'P-51', __('payment.sandbox_fail_note', ['provider' => __("payment.provider.{$payment->provider}")]));

                return to_route('seller.finance')->with('error', __('finance.topup.failed'));
            }
            $escrow->fund($payment);

            return to_route('seller.finance')->with('status', __('finance.topup.done'));
        }

        return to_route('seller.finance');
    }

    private function sandboxGuard(Request $request, Payment $payment): void
    {
        $owner = $payment->isTopup() ? $payment->seller->user_id : $payment->order->buyer_id;
        // Sandbox faqat soxta gateway bilan: haqiqiy merchant sozlangan provayderda yopiq
        abort_unless(config('payments.sandbox') && app(Gateways::class)->for($payment->provider) instanceof FakePaymentGateway && $owner === $request->user()->id, 404);
    }
}
