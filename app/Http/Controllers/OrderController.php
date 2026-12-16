<?php

namespace App\Http\Controllers;

use App\Domain\Orders\OrderService;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderStage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function select(Request $request, Offer $offer, OrderService $orders): RedirectResponse
    {
        abort_unless($offer->request->buyer_id === $request->user()->id, 404);
        $order = $orders->select($offer, $request->user());

        return to_route('orders.show', $order)->with('status', __('order.created', ['number' => $order->number]));
    }

    // shortcut: to‘liq kuzatuv ekrani (Kuzatuv-mobil/desktop, to‘lov, tasdiq) 5-bosqichda; hozircha holat va bosqichlar
    public function show(Request $request, Order $order): Response
    {
        $user = $request->user();
        abort_unless($order->buyer_id === $user->id || $order->seller->user_id === $user->id || $user->hasAnyRole(['moderator', 'admin']), 404);
        $order->load('stages', 'seller.district', 'request.furnitureType');

        return Inertia::render('Orders/Show', [
            'order' => [
                'id' => $order->id,
                'number' => $order->number,
                'status' => $order->status,
                'type' => $order->request->furnitureType->localizedName(),
                'total' => $order->total_tiyin,
                'deadline' => $order->deadline_at?->toDateString(),
                'master' => $order->seller->summary(),
                'stages' => $order->stages->map(fn (OrderStage $s) => [
                    'code' => $s->code,
                    'status' => $s->status,
                    'amount' => $s->amount_tiyin,
                ]),
            ],
        ]);
    }
}
