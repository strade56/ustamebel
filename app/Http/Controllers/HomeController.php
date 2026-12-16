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
                ->map(fn (Seller $s) => [
                    'id' => $s->id,
                    'name' => $s->brand_name,
                    'initials' => $s->initials(),
                    'color' => $s->avatar_color,
                    'district' => $s->district?->localizedName() ?? '',
                    'verified' => true,
                    'rating' => (float) $s->rating_avg,
                    'reviews' => $s->rating_count,
                    'orders' => $s->orders_done,
                    // shortcut: portfolio rasmlari 3-bosqichda (profil) — hozircha joy egalari
                    'photos' => array_fill(0, 3, ['caption' => __('home.work')]),
                ]),
            'verifiedCount' => Seller::where('status', 'verified')->count(),
        ]);
    }
}
