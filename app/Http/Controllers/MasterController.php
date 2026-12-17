<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\Seller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MasterController extends Controller
{
    private const SORTS = ['rating', 'reviews', 'orders'];

    public function __invoke(Request $request): Response
    {
        $q = trim($request->string('q')->limit(60)->toString());
        $district = $request->integer('district');
        $certified = $request->boolean('sertifikat');
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'rating';

        return Inertia::render('Masters/Index', [
            'masters' => Seller::with('district')->where('status', 'verified')
                ->when($q !== '', fn ($b) => $b->where('brand_name', 'like', '%'.addcslashes($q, '%_\\').'%'))
                ->when($district > 0, fn ($b) => $b->where('district_id', $district))
                ->when($certified, fn ($b) => $b->whereHas('certificates', fn ($c) => $c->where('status', 'approved')))
                ->when($sort === 'rating', fn ($b) => $b->orderByDesc('rating_avg')->orderByDesc('rating_count'))
                ->when($sort === 'reviews', fn ($b) => $b->orderByDesc('rating_count')->orderByDesc('rating_avg'))
                ->when($sort === 'orders', fn ($b) => $b->orderByDesc('orders_done')->orderByDesc('rating_avg'))
                ->get()
                ->map(fn (Seller $s) => $s->summary()),
            'districts' => District::orderBy('sort')->get()->map(fn (District $d) => ['value' => $d->id, 'label' => $d->localizedName()]),
            'filters' => ['q' => $q, 'district' => $district ?: '', 'sort' => $sort, 'certified' => $certified],
        ]);
    }
}
