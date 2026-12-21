<?php

namespace App\Http\Controllers;

use App\Models\FurnitureType;
use App\Models\Seller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MasterCompareController extends Controller
{
    public const MAX = 3;

    /** 2–3 tasdiqlangan ustani yonma-yon solishtiradi (?id[]=1&id[]=2). */
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $ids = collect((array) $request->query('id'))->filter(fn ($v) => ctype_digit((string) $v))->map(fn ($v) => (int) $v)->unique()->take(self::MAX);
        $masters = Seller::with('district', 'serviceAreas', 'furnitureTypes')->where('status', 'verified')->whereIn('id', $ids)->get()
            ->sortBy(fn (Seller $s) => $ids->search($s->id))->values();
        // Bitta (yoki hech) usta bilan solishtirib bo‘lmaydi — ro‘yxatga qaytaramiz (BUG-003)
        if ($masters->count() < 2) {
            return to_route('masters.index');
        }

        return Inertia::render('Masters/Compare', [
            'masters' => $masters->map(fn (Seller $s) => [
                ...$s->summary(),
                'since' => $s->experience_since,
                'warranty' => $s->warranty_months,
                'lead' => $s->lead_days_min ? ['min' => $s->lead_days_min, 'max' => $s->lead_days_max] : null,
                'hours' => $s->work_days ? ['days' => $s->work_days, 'from' => $s->work_from, 'to' => $s->work_to] : null,
                'areas' => $s->serviceAreas->count(),
                'types' => $s->furnitureTypes->map(fn (FurnitureType $t) => $t->localizedName())->values(),
            ]),
        ]);
    }
}
