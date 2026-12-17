<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\Seller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MasterController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $q = trim($request->string('q')->limit(60)->toString());
        $district = $request->integer('district');

        return Inertia::render('Masters/Index', [
            'masters' => Seller::with('district')->where('status', 'verified')
                ->when($q !== '', fn ($b) => $b->where('brand_name', 'like', '%'.addcslashes($q, '%_\\').'%'))
                ->when($district > 0, fn ($b) => $b->where('district_id', $district))
                ->orderByDesc('rating_avg')->orderByDesc('rating_count')->get()
                ->map(fn (Seller $s) => $s->summary()),
            'districts' => District::orderBy('sort')->get()->map(fn (District $d) => ['value' => $d->id, 'label' => $d->localizedName()]),
            'filters' => ['q' => $q, 'district' => $district ?: ''],
        ]);
    }
}
