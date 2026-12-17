<?php

namespace App\Http\Controllers;

use App\Models\Seller;
use Inertia\Inertia;
use Inertia\Response;

class MasterController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Masters/Index', [
            'masters' => Seller::with('district')->where('status', 'verified')
                ->orderByDesc('rating_avg')->orderByDesc('rating_count')->get()
                ->map(fn (Seller $s) => $s->summary()),
        ]);
    }
}
