<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\FurnitureType;
use App\Models\Order;
use App\Models\PortfolioItem;
use App\Models\Review;
use App\Models\Seller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MasterProfileController extends Controller
{
    public function __invoke(Request $request, Seller $seller): Response
    {
        abort_unless($seller->isVerified(), 404);
        $seller->load('district', 'serviceAreas', 'furnitureTypes', 'portfolio.media', 'portfolio.furnitureType');

        // sharh faqat yopilgan va hali baholanmagan buyurtma uchun (bitta buyurtma — bitta sharh)
        $reviewOrder = $request->user() ? Order::where('buyer_id', $request->user()->id)
            ->where('seller_id', $seller->id)->where('status', 'closed')
            ->whereDoesntHave('review')->latest('id')->value('id') : null;

        return Inertia::render('Masters/Show', [
            'reviewOrderId' => $reviewOrder,
            'master' => [
                ...$seller->summary(),
                'since' => $seller->experience_since,
                'warranty' => $seller->warranty_months,
                'areas' => $seller->serviceAreas->map(fn (District $d) => $d->localizedName())->values(),
                'types' => $seller->furnitureTypes->map(fn (FurnitureType $t) => $t->localizedName())->values(),
            ],
            'portfolio' => $seller->portfolio->sortByDesc('id')->values()->map(fn (PortfolioItem $p) => [
                'id' => $p->id,
                'caption' => $p->caption ?: ($p->furnitureType?->localizedName() ?? ''),
                'url' => $p->getFirstMediaUrl('photo') ?: null,
            ]),
            'reviews' => Review::with('buyer')->where('seller_id', $seller->id)->latest('id')->limit(20)->get()
                ->map(fn (Review $r) => [
                    'id' => $r->id,
                    'rating' => $r->rating,
                    'body' => $r->body,
                    'tags' => $r->tags ?? [],
                    'author' => $r->anonymous ? null : explode(' ', (string) $r->buyer?->name)[0],
                    'date' => $r->created_at?->toDateString(),
                ]),
        ]);
    }
}
