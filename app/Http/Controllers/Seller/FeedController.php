<?php

namespace App\Http\Controllers\Seller;

use App\Domain\Ledger\Ledger;
use App\Http\Controllers\Controller;
use App\Http\Presenters\RequestCard;
use App\Models\District;
use App\Models\FurnitureType;
use App\Models\Offer;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FeedController extends Controller
{
    /** Byudjet filtri: yuqori chegara (so‘m) bo‘yicha */
    public const BUDGETS = ['all' => null, 'lt7' => [0, 7_000_000], '7-12' => [7_000_000, 12_000_000], '12-18' => [12_000_000, 18_000_000], 'gt18' => [18_000_000, null]];

    private const PAGE = 50;

    public const SORTS = ['new', 'deadline', 'budget'];

    public function index(Request $request, RequestCard $card, Ledger $ledger): Response
    {
        $seller = self::seller($request);
        $areas = $seller->serviceAreas->pluck('id')->all();
        $types = $seller->furnitureTypes->pluck('id')->all();

        // Filtr: standart — o‘z hududlari va turlari
        $f = [
            'districts' => array_map('intval', (array) $request->query('tuman', $areas)),
            'types' => array_map('intval', (array) $request->query('tur', $types)),
            'budget' => array_key_exists((string) $request->query('byudjet'), self::BUDGETS) ? (string) $request->query('byudjet') : 'all',
            'sort' => in_array($request->query('saralash'), self::SORTS, true) ? (string) $request->query('saralash') : 'new',
        ];

        $q = ServiceRequest::with('furnitureType', 'district', 'estimate')
            ->whereIn('status', ['open', 'closed'])
            // qayta ochilgan so‘rov eski bo‘lsa ham ochiq turganda ko‘rinadi
            ->where(fn ($q) => $q->where('status', 'open')->orWhere('created_at', '>=', now()->subDays(2)))
            ->whereIn('district_id', $f['districts'])
            ->whereIn('furniture_type_id', $f['types']);
        if ($range = self::BUDGETS[$f['budget']]) {
            $q->where('budget_high_tiyin', '>', Money::fromSom($range[0]));
            if ($range[1]) {
                $q->where('budget_high_tiyin', '<=', Money::fromSom($range[1]));
            }
        }
        match ($f['sort']) {
            'deadline' => $q->orderByRaw("status = 'open' desc")->orderBy('closes_at'),
            'budget' => $q->orderByRaw('budget_high_tiyin desc nulls last'), // PostgreSQL null’ni tepaga qo‘yadi
            default => null, // yangisi birinchi: pastdagi id tartibi
        };
        $total = (clone $q)->count();
        // shortcut: 500 tagacha; undan ko‘pida lentada filtr toraytiriladi (qancha ko‘rsatilgani yozilgan)
        $requests = $q->orderByDesc('id')->limit(min(max($request->integer('soni', self::PAGE), self::PAGE), 500))->get();
        $mine = Offer::where('seller_id', $seller->id)->whereIn('request_id', $requests->pluck('id'))->get(['id', 'request_id', 'price_tiyin', 'status'])->keyBy('request_id');

        $today = ServiceRequest::matching($seller)->where('created_at', '>=', today());

        return Inertia::render('Seller/Feed', [
            'items' => $requests->map(fn (ServiceRequest $r) => $card->make($r, $seller, $mine[$r->id]->price_tiyin ?? null) + ['myOfferId' => $r->status !== 'ordered' && ($mine[$r->id]->status ?? null) === 'sent' ? $mine[$r->id]->id : null]),
            'total' => $total,
            'filters' => $f,
            'districts' => District::orderBy('sort')->get()->map(fn (District $d) => ['id' => $d->id, 'name' => $d->localizedName()]),
            'types' => FurnitureType::orderBy('sort')->get()->map(fn (FurnitureType $t) => ['id' => $t->id, 'name' => $t->localizedName()]),
            'stats' => [
                'today' => (clone $today)->count(),
                'avgOffers' => round((float) (clone $today)->avg('offers_count'), 1),
            ],
            'balance' => $ledger->balance(Ledger::leadWallet($seller->id)),
        ]);
    }

    public static function seller(Request $request): Seller
    {
        $seller = $request->user()->seller;
        abort_unless($seller !== null, 403);
        $seller->load('serviceAreas', 'furnitureTypes', 'subscription.plan');

        return $seller;
    }
}
