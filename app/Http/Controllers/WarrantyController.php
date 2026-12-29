<?php

namespace App\Http\Controllers;

use App\Domain\Orders\OrderTransitionException;
use App\Domain\Orders\WarrantyService;
use App\Models\Order;
use App\Models\WarrantyClaim;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Kafolat murojaati (FUNC-14): begona foydalanuvchiga 404. */
class WarrantyController extends Controller
{
    public function __construct(private WarrantyService $warranty) {}

    public function store(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->buyer_id === $request->user()->id, 404);
        $data = $request->validate([
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'photos' => ['array', 'max:6'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp,heic', 'max:10240'],
        ]);

        return $this->act(fn () => $this->warranty->open($order, $request->user(), $data['description'], $request->file('photos', [])), 'warranty.done.opened');
    }

    public function answer(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        abort_unless($claim->order->seller->user_id === $request->user()->id, 404);
        $reply = $request->validate(['reply' => ['required', 'string', 'min:5', 'max:2000']])['reply'];

        return $this->act(fn () => $this->warranty->answer($claim, $request->user(), $reply), 'warranty.done.answered');
    }

    public function resolve(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        abort_unless($claim->order->buyer_id === $request->user()->id, 404);

        return $this->act(fn () => $this->warranty->resolve($claim, $request->user()), 'warranty.done.resolved');
    }

    public function escalate(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        abort_unless($claim->order->buyer_id === $request->user()->id, 404);

        return $this->act(fn () => $this->warranty->escalate($claim, $request->user()), 'warranty.done.escalated');
    }

    private function act(callable $fn, string $done): RedirectResponse
    {
        try {
            $fn();
        } catch (OrderTransitionException $e) {
            return back()->withErrors(['warranty' => __($e->key)]);
        }

        return back()->with('status', __($done));
    }
}
