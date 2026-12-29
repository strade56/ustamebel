<?php

namespace App\Http\Controllers;

use App\Models\FurnitureType;
use App\Models\Seller;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Home', [
            'types' => FurnitureType::orderBy('sort')->limit(4)->get()->map(fn (FurnitureType $t) => [
                'slug' => $t->slug,
                'name' => $t->localizedName(),
                'from' => $t->from_price_tiyin,
                'days' => [$t->days_min, $t->days_max],
            ]),
            'masters' => Seller::with('district')->where('status', 'verified')
                ->orderByDesc('rating_avg')->orderByDesc('rating_count')->limit(3)->get()
                // shortcut: bosh sahifada portfolio rasmlari o‘rniga joy egalari (preview ham shunday)
                ->map(fn (Seller $s) => $s->summary(array_fill(0, 3, ['url' => null, 'caption' => __('home.work')]))),
            'verifiedCount' => Seller::where('status', 'verified')->count(),
        ])->withViewData('description', __('home.hero_text_lead'));
    }
}
