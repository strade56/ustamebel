<?php

namespace App\Http\Controllers;

use App\Domain\Reviews\ReviewService;
use App\Models\Order;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReviewController extends Controller
{
    public function create(Request $request, Order $order): Response|RedirectResponse
    {
        abort_unless($order->buyer_id === $request->user()->id, 404);
        if ($order->status !== 'closed' || Review::where('order_id', $order->id)->exists()) {
            return to_route('orders.show', $order);
        }
        $order->load('seller', 'request.furnitureType');

        return Inertia::render('Orders/Review', [
            'order' => ['id' => $order->id, 'number' => $order->number, 'type' => $order->request->furnitureType->localizedName(), 'master' => $order->seller->brand_name],
            'tags' => Review::TAGS,
            'name' => $this->shortName((string) $request->user()->name),
        ]);
    }

    public function store(Request $request, Order $order, ReviewService $reviews): RedirectResponse
    {
        abort_unless($order->buyer_id === $request->user()->id, 404);
        $score = ['required', 'integer', 'between:1,5'];
        $data = $request->validate([
            'rating' => $score, 'quality' => $score, 'deadline' => $score, 'communication' => $score, 'cleanliness' => $score,
            'tags' => ['nullable', 'array', 'max:5'],
            'tags.*' => ['string', Rule::in(Review::TAGS)],
            'body' => ['nullable', 'string', 'max:2000'],
            'anonymous' => ['boolean'],
            'photos' => ['nullable', 'array', 'max:3'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp,heic', 'max:8192'],
        ]);
        $photos = $data['photos'] ?? [];
        unset($data['photos']);
        $reviews->create($order, $request->user(), $data, $photos);

        return to_route('orders.show', $order)->with('status', __('review.thanks'));
    }

    /** "Nodira Rahimova" → "Nodira R." */
    private function shortName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];

        return count($parts) > 1 ? $parts[0].' '.mb_substr($parts[1], 0, 1).'.' : $name;
    }
}
