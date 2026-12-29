<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\FurnitureType;
use App\Models\Seller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MasterController extends Controller
{
    private const MIN_RATINGS = ['4', '4.5'];

    private const PAGE = 24;

    private const SORTS = ['rating', 'reviews', 'orders'];

    public function __invoke(Request $request): Response
    {
        $q = trim($request->string('q')->limit(60)->toString());
        $district = $request->integer('district');
        $type = $request->integer('yonalish');
        $minRating = in_array($request->query('reyting'), self::MIN_RATINGS, true) ? (float) $request->query('reyting') : 0.0;
        $certified = $request->boolean('sertifikat');
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'rating';

        $limit = min(max($request->integer('soni', self::PAGE), self::PAGE), 240);
        $list = Seller::with('district')->where('status', 'verified')
            ->when($q !== '', fn ($b) => $b->whereLike('brand_name', '%'.addcslashes($q, '%_\\').'%'))
                // tuman: ustaxona shu tumanda yoki usta shu tumanga xizmat ko‘rsatadi
            ->when($district > 0, fn ($b) => $b->where(fn ($d) => $d->where('district_id', $district)
                ->orWhereHas('serviceAreas', fn ($a) => $a->whereKey($district))))
            ->when($type > 0, fn ($b) => $b->whereHas('furnitureTypes', fn ($t) => $t->whereKey($type)))
            ->when($minRating > 0, fn ($b) => $b->where('rating_avg', '>=', $minRating)->where('rating_count', '>', 0))
            ->when($certified, fn ($b) => $b->whereHas('certificates', fn ($c) => $c->where('status', 'approved')))
            ->when($sort === 'rating', fn ($b) => $b->orderByDesc('rating_avg')->orderByDesc('rating_count'))
            ->when($sort === 'reviews', fn ($b) => $b->orderByDesc('rating_count')->orderByDesc('rating_avg'))
            ->when($sort === 'orders', fn ($b) => $b->orderByDesc('orders_done')->orderByDesc('rating_avg'));
        $total = (clone $list)->count();

        return Inertia::render('Masters/Index', [
            'masters' => $list->limit($limit)->get()->map(fn (Seller $s) => $s->summary()),
            'total' => $total,
            'types' => FurnitureType::orderBy('sort')->get()->map(fn (FurnitureType $t) => ['value' => $t->id, 'label' => $t->localizedName()]),
            'districts' => District::orderBy('sort')->get()->map(fn (District $d) => ['value' => $d->id, 'label' => $d->localizedName()]),
            'filters' => ['q' => $q, 'district' => $district ?: '', 'sort' => $sort, 'type' => $type ?: '', 'rating' => $minRating ? (string) (float) $minRating : '', 'certified' => $certified],
        ])->withViewData('description', __('masters.meta'));
    }
}
