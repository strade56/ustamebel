<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\FurnitureType;
use App\Models\Order;
use App\Models\PortfolioItem;
use App\Models\Review;
use App\Models\Seller;
use App\Models\SellerCertificate;
use App\Models\SellerQuestion;
use App\Models\Setting;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

        $stars = $request->integer('baho');
        $photos = $request->boolean('foto');
        $dist = Review::where('seller_id', $seller->id)->selectRaw('rating, count(*) as c')->groupBy('rating')->pluck('c', 'rating');

        // O‘xshash: bir xil yo‘nalish yoki tuman; ko‘proq umumiy yo‘nalish, keyin bir tuman, keyin reyting
        $typeIds = $seller->furnitureTypes->pluck('id');
        $similar = Seller::with('district')->where('status', 'verified')->where('id', '!=', $seller->id)
            ->withCount(['furnitureTypes as shared' => fn ($q) => $q->whereIn('furniture_types.id', $typeIds)])
            ->where(fn ($q) => $q->where('district_id', $seller->district_id)
                ->orWhereHas('furnitureTypes', fn ($t) => $t->whereIn('furniture_types.id', $typeIds)))
            ->orderByDesc('shared')->orderByRaw('district_id = ? desc', [$seller->district_id])
            ->orderByDesc('rating_avg')->limit(3)->get();

        // Telefon ommaga ochiq emas (kirish raqami; platformadan chetga chiqmaslik uchun): faqat shu usta bilan
        // bekor qilinmagan va avansi to‘langan buyurtmasi bor xaridorga (COMP-13) — buyurtma sahifasidagi qoida bilan bir xil.
        $phone = $request->user() && Order::where('buyer_id', $request->user()->id)
            ->where('seller_id', $seller->id)->where('status', '!=', 'cancelled')
            ->whereHas('stages', fn ($q) => $q->where('code', 'advance')->whereNotNull('funded_at'))->exists()
            ? Phone::format($seller->user->phone) : null;

        $response = $this->responseTime($seller);
        $stats = $this->stats($seller);

        return Inertia::render('Masters/Show', [
            'recommend' => $this->recommend($seller, $dist),
            // Pul bosqichlari (avans / ishlab chiqarish / o‘rnatish) — admin sozlamasidagi haqiqiy ulushlar, foizda
            'payShares' => array_map(fn ($bps) => (int) round($bps / 100), Setting::get('escrow_split_bps', [3000, 5000, 2000])),
            'history' => $this->history($seller),
            'awards' => $this->awards($seller, $stats, $response),
            'phone' => $phone,
            'favorite' => $request->user() && DB::table('seller_favorites')->where('user_id', $request->user()->id)->where('seller_id', $seller->id)->exists(),
            'response' => $response,
            'stats' => $stats,
            'prices' => $this->prices($seller),
            'social' => $phone ? array_values(array_filter([
                $seller->telegram_username ? ['kind' => 'telegram', 'handle' => '@'.$seller->telegram_username, 'url' => 'https://t.me/'.$seller->telegram_username] : null,
                $seller->instagram_username ? ['kind' => 'instagram', 'handle' => '@'.$seller->instagram_username, 'url' => 'https://instagram.com/'.$seller->instagram_username] : null,
            ])) : [],
            'warrantyTerms' => $seller->warranty_terms,
            'lead' => $seller->lead_days_min ? ['min' => $seller->lead_days_min, 'max' => $seller->lead_days_max] : null,
            'hours' => $seller->work_days ? ['days' => $seller->work_days, 'from' => $seller->work_from, 'to' => $seller->work_to] : null,
            'specialties' => $this->specialties($seller),
            'questions' => $seller->questions()->whereNotNull('answered_at')->latest('answered_at')->limit(20)->get()->map(fn (SellerQuestion $q) => [
                'id' => $q->id,
                'body' => $q->body,
                'answer' => $q->answer,
                'date' => $q->answered_at?->translatedFormat('j F Y'),
            ]),
            'certificates' => $seller->certificates()->where('status', 'approved')->latest('id')->get()->map(fn (SellerCertificate $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'issuer' => $c->issuer,
                'year' => $c->year,
                'url' => route('masters.certificate', [$seller, $c]),
            ]),
            'similar' => $similar->map(fn (Seller $s) => $s->summary())->values(),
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
                'typeId' => $p->furniture_type_id,
                'type' => $p->furnitureType?->localizedName(),
                'url' => $p->photoUrl(),
                'full' => $p->photoUrl('large'),
            ]),
            // 5 dan 1 gacha: har bahoga nechta sharh (faqat haqiqiy sharhlar)
            'distribution' => collect(range(5, 1))->map(fn (int $n) => ['stars' => $n, 'count' => $dist[$n] ?? 0])->all(),
            'filters' => ['stars' => $stars ?: null, 'photos' => $photos],
            'reviews' => Review::with('buyer', 'media')->where('seller_id', $seller->id)
                ->when($stars >= 1 && $stars <= 5, fn ($q) => $q->where('rating', $stars))
                ->when($photos, fn ($q) => $q->whereHas('media', fn ($m) => $m->where('collection_name', 'photos')))
                ->latest('id')->limit(20)->get()
                ->map(fn (Review $r) => [
                    'id' => $r->id,
                    'rating' => $r->rating,
                    'body' => $r->body,
                    'tags' => $r->tags ?? [],
                    'photos' => $r->getMedia('photos')->map(fn (Media $m) => route('masters.review-photo', [$seller, $m]))->all(),
                    'author' => $r->anonymous ? null : explode(' ', (string) $r->buyer?->name)[0],
                    'date' => $r->created_at?->toDateString(),
                    'reply' => $r->reply,
                ]),
        ])->withViewData('og', [ // Telegram va qidiruv robotlari JS ishlatmaydi (UX-121)
            'title' => $seller->brand_name,
            'description' => implode(' · ', array_filter([
                $seller->district?->localizedName(),
                $seller->furnitureTypes->map(fn (FurnitureType $t) => $t->localizedName())->implode(', '),
                $seller->rating_count ? '★ '.str_replace('.', ',', (string) $seller->rating_avg)." ({$seller->rating_count})" : null,
            ])),
            'image' => ($photo = $seller->portfolio->sortByDesc('id')->map(fn (PortfolioItem $p) => $p->photoUrl('large'))->filter()->first()) ? url($photo) : null,
        ]);
    }

    /** @return list<array{name: string, done: int, rating: float|null, photos: int, from: int|null}> */
    private function specialties(Seller $seller): array
    {
        $done = DB::table('orders')->join('requests', 'requests.id', '=', 'orders.request_id')
            ->where('orders.seller_id', $seller->id)->where('orders.status', 'closed')
            ->groupBy('requests.furniture_type_id')->selectRaw('requests.furniture_type_id as t, count(*) as n')->pluck('n', 't'); // PostgreSQL: pluck(raw count(*)) ustun nomi 'count' bo‘ladi
        $rating = DB::table('reviews')->join('orders', 'orders.id', '=', 'reviews.order_id')->join('requests', 'requests.id', '=', 'orders.request_id')
            ->where('reviews.seller_id', $seller->id)->whereNull('reviews.hidden_at')->groupBy('requests.furniture_type_id')
            ->selectRaw('requests.furniture_type_id as t, avg(reviews.rating) as r')->pluck('r', 't');

        $from = DB::table('seller_furniture_types')->where('seller_id', $seller->id)->pluck('from_price_tiyin', 'furniture_type_id');

        return $seller->furnitureTypes->sortBy('sort')->map(fn (FurnitureType $t) => [
            'name' => $t->localizedName(),
            'done' => (int) ($done[$t->id] ?? 0),
            'rating' => isset($rating[$t->id]) ? round((float) $rating[$t->id], 1) : null,
            'photos' => $seller->portfolio->where('furniture_type_id', $t->id)->count(),
            'from' => ($from[$t->id] ?? null) ? (int) $from[$t->id] : null,
        ])->values()->all();
    }

    /**
     * Mijozlar tavsiyasi: 4–5 baho bergan mijozlar ulushi (kamida 5 ta sharh bo‘lganda) va eng so‘nggi 3 ta ijobiy sharh matni.
     *
     * @param  Collection<int|string, mixed>  $dist  baho => sharhlar soni
     * @return array{percent: int|null, total: int, quotes: list<array{id: int, rating: int, body: string|null, author: string|null}>}
     */
    private function recommend(Seller $seller, $dist): array
    {
        $total = (int) $dist->sum();
        $positive = (int) ($dist[4] ?? 0) + (int) ($dist[5] ?? 0);

        return [
            'percent' => $total >= 5 ? (int) round($positive / $total * 100) : null,
            'total' => $total,
            'quotes' => Review::with('buyer')->where('seller_id', $seller->id)->where('rating', '>=', 4)
                ->whereRaw('length(body) >= 20')->latest('id')->limit(3)->get()
                ->map(fn (Review $r) => [
                    'id' => $r->id,
                    'rating' => $r->rating,
                    'body' => $r->body,
                    'author' => $r->anonymous ? null : explode(' ', (string) $r->buyer?->name)[0],
                ])->all(),
        ];
    }

    /**
     * Ish tarixi: oxirgi 10 ta yopilgan buyurtma. Xaridor, manzil va summa ko‘rsatilmaydi — faqat oy, mebel turi, tuman va (bo‘lsa) baho.
     *
     * @return list<array{id: int, month: string, type: string, district: string, rating: int|null}>
     */
    private function history(Seller $seller): array
    {
        return Order::with('request.furnitureType', 'request.district', 'review')
            ->where('seller_id', $seller->id)->where('status', 'closed')->whereNotNull('closed_at')
            ->latest('closed_at')->limit(10)->get()
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'month' => $o->closed_at->format('m.Y'),
                'type' => $o->request->furnitureType->localizedName(),
                'district' => $o->request->district->localizedName(),
                'rating' => $o->review?->hidden_at ? null : $o->review?->rating,
            ])->all();
    }

    /**
     * Mukofotlar avtomatik: qo‘lda berilmaydi, faqat haqiqiy ko‘rsatkichlar chegaradan o‘tsa chiqadi.
     *
     * @param  array{closed: int, repeat: int, smooth: int|null, since: string|null}  $stats
     * @param  array{minutes: int, count: int}|null  $response
     * @return list<string>
     */
    private function awards(Seller $seller, array $stats, ?array $response): array
    {
        return array_keys(array_filter([
            'top_rated' => $seller->rating_count >= 10 && $seller->rating_avg >= 4.8,
            'fast' => $response !== null && $response['minutes'] <= 60,
            'smooth' => $stats['smooth'] === 100,
            'loyal' => $stats['repeat'] >= 3,
            'proven' => $stats['closed'] >= 10,
            'veteran' => $seller->experience_since !== null && now()->year - $seller->experience_since >= 5,
            'certified' => $seller->certificates()->where('status', 'approved')->exists(),
        ]));
    }

    /**
     * Statistika: faqat platformadagi haqiqiy buyurtmalardan. Nizosiz ulush kamida 5 ta buyurtma bo‘lganda ko‘rsatiladi.
     *
     * @return array{closed: int, repeat: int, smooth: int|null, since: string|null}
     */
    private function stats(Seller $seller): array
    {
        $orders = DB::table('orders')->where('seller_id', $seller->id)->where('status', '!=', 'cancelled');
        $repeat = DB::query()->fromSub((clone $orders)->groupBy('buyer_id')->havingRaw('count(*) >= 2')->select('buyer_id'), 'r')->count();
        $started = (clone $orders)->whereIn('status', ['production', 'installation', 'acceptance', 'closed', 'disputed'])->pluck('id');
        $disputed = $started->isEmpty() ? 0 : DB::table('disputes')->whereIn('order_id', $started)->distinct()->count('order_id');

        return [
            'closed' => (clone $orders)->where('status', 'closed')->count(),
            'repeat' => $repeat,
            'smooth' => $started->count() >= 5 ? (int) round(($started->count() - $disputed) / $started->count() * 100) : null,
            'since' => $seller->verified_at?->format('m.Y'),
        ];
    }

    /**
     * Javob tezligi: so‘rov tushganidan ustaning taklifigacha o‘tgan vaqtning medianasi (oxirgi 50 taklif).
     * Kamida 3 ta taklif bo‘lmasa ko‘rsatilmaydi — tasodifiy son chiqmasligi uchun.
     *
     * @return array{minutes: int, count: int}|null
     */
    private function responseTime(Seller $seller): ?array
    {
        $mins = DB::table('offers')->join('requests', 'requests.id', '=', 'offers.request_id')
            ->where('offers.seller_id', $seller->id)->orderByDesc('offers.id')->limit(50)
            ->get(['offers.created_at as o', 'requests.created_at as r'])
            ->map(fn ($x) => max(0, Carbon::parse($x->r)->diffInMinutes(Carbon::parse($x->o), true)))->sort()->values();
        if ($mins->count() < 3) {
            return null;
        }

        return ['minutes' => (int) round($mins->median()), 'count' => $mins->count()];
    }

    /**
     * Haqiqiy narxlar: usta bilan tasdiqlangan (ishlab chiqarishga o‘tgan) buyurtmalar summasi, mebel turi bo‘yicha.
     * Qo‘lda kiritilgan narxnoma yo‘q — soxta "dan" narxlar bo‘lmasligi uchun.
     *
     * @return list<array{type: string, min: int, max: int, count: int}>
     */
    private function prices(Seller $seller): array
    {
        $rows = DB::table('orders')->join('requests', 'requests.id', '=', 'orders.request_id')
            ->where('orders.seller_id', $seller->id)
            ->whereIn('orders.status', ['production', 'installation', 'acceptance', 'closed'])
            ->groupBy('requests.furniture_type_id')
            ->select('requests.furniture_type_id', DB::raw('min(orders.total_tiyin) as lo'), DB::raw('max(orders.total_tiyin) as hi'), DB::raw('count(*) as n'))
            ->get();
        $types = FurnitureType::whereIn('id', $rows->pluck('furniture_type_id'))->get()->keyBy('id');

        return $rows->sortBy(fn ($r) => $types[$r->furniture_type_id]->sort)->map(fn ($r) => [
            'type' => $types[$r->furniture_type_id]->localizedName(),
            'min' => (int) $r->lo,
            'max' => (int) $r->hi,
            'count' => (int) $r->n,
        ])->values()->all();
    }

    /** Sharh fotolari maxfiy diskda; faqat tasdiqlangan ustaning o‘z sharhi uchun ommaviy beriladi. */
    public function reviewPhoto(Request $request, Seller $seller, Media $media): StreamedResponse
    {
        abort_unless($seller->isVerified(), 404);
        $review = $media->model;
        abort_unless($review instanceof Review && $review->seller_id === $seller->id && $media->collection_name === 'photos', 404);

        return $media->toInlineResponse($request);
    }

    /** Sertifikat fayli maxfiy diskda; faqat tasdiqlangan ustaning tasdiqlangan sertifikati ommaviy beriladi. */
    public function certificateFile(Request $request, Seller $seller, SellerCertificate $certificate): StreamedResponse
    {
        abort_unless($seller->isVerified() && $certificate->seller_id === $seller->id && $certificate->status === 'approved', 404);
        $media = $certificate->getFirstMedia('file');
        abort_if($media === null, 404);

        return $media->toInlineResponse($request);
    }
}
