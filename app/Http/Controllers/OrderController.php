<?php

namespace App\Http\Controllers;

use App\Domain\Orders\EscrowService;
use App\Domain\Orders\OrderNotifier;
use App\Domain\Orders\OrderService;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\OrderTransitionException;
use App\Domain\Sellers\SellerNotifier;
use App\Http\Presenters\OrderPage;
use App\Models\AuditLog;
use App\Models\DisputeEvent;
use App\Models\MeasurementReport;
use App\Models\Message;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\Review;
use App\Models\ServiceRequest;
use App\Models\StageEvidence;
use App\Models\WarrantyClaim;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function select(Request $request, Offer $offer, OrderService $orders, OrderNotifier $notifier, SellerNotifier $sellers): RedirectResponse
    {
        abort_unless($offer->request->buyer_id === $request->user()->id, 404);
        $order = $orders->select($offer, $request->user(), $request->integer('price') ?: null);

        // Tanlangan ustaga — yangi buyurtma; qolganlarga — tanlanmagani haqida (kabinet bildirishnomasi)
        $notifier->sendAwaiting($order->seller->user, $order, 'order_selected');
        Offer::with('seller.user')->where('request_id', $order->request_id)->where('status', 'rejected')->get()
            ->each(fn (Offer $o) => $sellers->notify($o->seller, 'offer_not_chosen', ['number' => $order->request->number]));

        return to_route('orders.show', $order)->with('status', __('order.created', ['number' => $order->number]));
    }

    /** Buyurtmalarim: xaridor buyurtmalari, yangisi birinchi. */
    public function index(Request $request): Response
    {
        $orders = Order::with('stages', 'seller.district', 'request.furnitureType')
            ->where('buyer_id', $request->user()->id)->latest('id')->get();

        // Hali buyurtmaga aylanmagan so‘rovlar (taklif kutayotgan yoki muddati o‘tgan) — takliflar sahifasiga havola
        $requests = ServiceRequest::with('furnitureType', 'district')->where('buyer_id', $request->user()->id)
            ->whereDoesntHave('order')->where('status', '!=', 'ordered')->latest('id')->limit(20)->get();

        return Inertia::render('Orders/Index', [
            'requests' => $requests->map(fn (ServiceRequest $r) => [
                'id' => $r->id,
                'number' => $r->number,
                'type' => $r->furnitureType->localizedName(),
                'district' => $r->district->localizedName(),
                'open' => $r->acceptsOffers(),
                'offers' => $r->offers_count,
            ]),
            'orders' => $orders->map(fn (Order $o) => [
                'id' => $o->id,
                'number' => $o->number,
                'status' => $o->status,
                'type' => $o->request->furnitureType->localizedName(),
                'master' => $o->seller->brand_name,
                'total' => $o->total_tiyin,
                'stages' => $o->stages->pluck('status', 'code'),
            ]),
        ]);
    }

    public function show(Request $request, Order $order, OrderPage $page): Response
    {
        $this->authorizeView($request, $order);

        return Inertia::render('Orders/Show', [
            'order' => $page->build($order, $request->user()),
            // Provayderdan qaytgan, lekin tasdig‘i (webhook) hali kelmagan to‘lov
            'paying' => $order->buyer_id === $request->user()->id && $request->integer('tolov')
                && $order->payments()->whereKey($request->integer('tolov'))->whereIn('status', ['created', 'pending'])->exists(),
        ]);
    }

    public function approveEstimate(Request $request, Order $order, EscrowService $escrow): RedirectResponse
    {
        return $this->act($request, $order, fn () => $escrow->approveEstimate($order, $request->user()), 'order.done.estimate');
    }

    public function rejectEstimate(Request $request, Order $order, EscrowService $escrow): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return $this->act($request, $order, fn () => $escrow->rejectEstimate($order, $request->user(), $reason), 'order.done.rejected');
    }

    public function acceptRevision(Request $request, Order $order, EscrowService $escrow): RedirectResponse
    {
        return $this->act($request, $order, fn () => $escrow->acceptRevision($order, $request->user(), $request->integer('price') ?: null), 'order.done.revision_accepted');
    }

    public function declineRevision(Request $request, Order $order, EscrowService $escrow): RedirectResponse
    {
        return $this->act($request, $order, fn () => $escrow->declineRevision($order, $request->user()), 'order.done.revision_declined');
    }

    public function cancel(Request $request, Order $order, EscrowService $escrow): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:300']])['reason'] ?? null;

        return $this->act($request, $order, fn () => $escrow->cancel($order, $request->user(), $reason), 'order.done.cancelled', stay: true);
    }

    public function proposeCancel(Request $request, Order $order, EscrowService $escrow): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']])['reason'];

        return $this->act($request, $order, fn () => $escrow->proposeCancel($order, $request->user(), $reason), 'order.done.cancel_proposed', stay: true);
    }

    public function acceptCancel(Request $request, Order $order, EscrowService $escrow): RedirectResponse
    {
        return $this->act($request, $order, fn () => $escrow->acceptCancel($order, $request->user()), 'order.done.cancelled', stay: true);
    }

    public function declineCancel(Request $request, Order $order, EscrowService $escrow): RedirectResponse
    {
        return $this->act($request, $order, fn () => $escrow->declineCancel($order, $request->user()), 'order.done.cancel_declined', stay: true);
    }

    public function confirmStage(Request $request, Order $order, OrderStage $stage, EscrowService $escrow): RedirectResponse
    {
        return $this->act($request, $order, fn () => $escrow->confirm($order, $stage, $request->user()), "order.done.confirmed_{$stage->code}");
    }

    /** Buyurtma fayllari (bosqich dalillari, o‘lchash dalolatnomasi, nizo fotolari) — faqat buyurtma ishtirokchilariga, maxfiy diskdan. */
    public function file(Request $request, Order $order, Media $media): StreamedResponse
    {
        $this->authorizeView($request, $order);
        $owner = $media->model;
        $belongs = match (true) {
            $owner instanceof StageEvidence => OrderStage::whereKey($owner->order_stage_id)->where('order_id', $order->id)->exists(),
            $owner instanceof MeasurementReport => $owner->order_id === $order->id,
            $owner instanceof Message => $owner->order_id === $order->id,
            $owner instanceof Review => $owner->order_id === $order->id,
            $owner instanceof WarrantyClaim => $owner->order_id === $order->id,
            $owner instanceof DisputeEvent => $order->disputes()->whereKey($owner->dispute_id)->exists(),
            default => false,
        };
        abort_unless($belongs, 404);
        // Taraf bo‘lmagan xodim mijoz faylini ochdi: iz qoladi (SEC-18)
        if (app(OrderStateMachine::class)->roles($order, $request->user()) === ['moderator']) {
            AuditLog::record('order.file_viewed', $owner, ['meta' => ['order_id' => $order->id, 'media_id' => $media->id]]);
        }

        return $media->toInlineResponse($request);
    }

    private function authorizeView(Request $request, Order $order): void
    {
        $user = $request->user();
        abort_unless(app(OrderStateMachine::class)->roles($order, $user) !== [], 404);
    }

    private function act(Request $request, Order $order, callable $fn, string $done, bool $stay = false): RedirectResponse
    {
        $this->authorizeView($request, $order);
        try {
            $fn();
        } catch (OrderTransitionException $e) {
            return back()->withErrors(['order' => __($e->key)]);
        }

        // Bekor qilish usta kanbanidan ham bosiladi: o‘sha sahifada qolamiz
        return ($stay ? back() : to_route('orders.show', $order))->with('status', __($done));
    }
}
