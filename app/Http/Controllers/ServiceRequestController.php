<?php

namespace App\Http\Controllers;

use App\Domain\Sellers\SellerNotifier;
use App\Http\Controllers\Auth\PhoneLoginController;
use App\Jobs\NotifySellersOfRequest;
use App\Models\AuditLog;
use App\Models\District;
use App\Models\FurnitureType;
use App\Models\Offer;
use App\Models\Order;
use App\Models\PortfolioItem;
use App\Models\PriceEstimate;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Models\Setting;
use App\Services\Auth\PhoneLogin;
use App\Services\Auth\SmsCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ServiceRequestController extends Controller
{
    public const MAX_PHOTOS = 6;

    public const MAX_OPEN = 3;

    /** Har yili sanasi o‘zgarmaydigan bayramlar; hayit va ko‘chirilgan kunlar — Admin → Sozlamalar (FUNC-116). */
    private const HOLIDAYS = ['01-01', '03-08', '03-21', '05-09', '09-01', '10-01', '12-08'];

    public function create(Request $request, SmsCodeService $codes): Response
    {
        $estimate = $this->estimate($request);
        $type = $estimate->furnitureType ?? FurnitureType::where('slug', $request->query('tur'))->first();
        $phone = $request->user() ? null : $request->session()->get('sms_phone');
        $invited = Seller::where('status', 'verified')->find($request->integer('usta'));

        return Inertia::render('Requests/Create', [
            'estimate' => $estimate ? [
                'params' => $estimate->params,
                'low' => $estimate->low_tiyin,
                'high' => $estimate->high_tiyin,
            ] : null,
            'typeId' => $type?->id,
            'invite' => $invited ? ['id' => $invited->id, 'name' => $invited->brand_name] : null,
            'types' => FurnitureType::orderBy('sort')->get()->map(fn (FurnitureType $t) => ['value' => $t->id, 'label' => $t->localizedName()]),
            'districts' => District::orderBy('sort')->get()->map(fn (District $d) => ['value' => $d->id, 'label' => $d->localizedName()]),
            'dates' => array_map(fn (Carbon $d) => ['value' => $d->toDateString(), 'dow' => $d->dayOfWeekIso, 'day' => $d->day], self::dates()),
            'slots' => ServiceRequest::SLOTS,
            'smsPhone' => $phone,
            'resendIn' => $phone ? $codes->secondsUntilResend($phone) : 0,
        ]);
    }

    public function store(Request $request, PhoneLogin $login): RedirectResponse
    {
        $estimate = $this->estimate($request);
        $data = $request->validate([
            'furniture_type_id' => ['required', 'integer', Rule::exists('furniture_types', 'id')],
            'district_id' => ['required', 'integer', Rule::exists('districts', 'id')],
            'address' => ['required', 'string', 'max:255'],
            'apartment' => ['nullable', 'string', 'max:20'],
            'floor' => ['nullable', 'string', 'max:40'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'preferred_date' => ['required', Rule::in(array_map(fn (Carbon $d) => $d->toDateString(), self::dates()))],
            'preferred_slot' => ['required', Rule::in(ServiceRequest::SLOTS)],
            'photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'invited_seller_id' => ['nullable', 'integer', Rule::exists('sellers', 'id')->where('status', 'verified')],
            'code' => [Rule::requiredIf(! $request->user()), 'nullable', 'digits:6'],
        ]);

        // Kod faqat qolgan maydonlar to‘g‘ri bo‘lgandan keyin ishlatiladi — aks holda behuda yonib ketadi
        $user = $request->user() ?? $login->login($request, PhoneLoginController::phoneFrom($request), $data['code']);

        // Spamga qarshi (SEC-08): bitta xaridorda ko‘pi bilan MAX_OPEN ta ochiq va kuniga 5 ta so‘rov
        if (ServiceRequest::where('buyer_id', $user->id)->where('status', 'open')->count() >= self::MAX_OPEN
            || ServiceRequest::where('buyer_id', $user->id)->where('created_at', '>', now()->subDay())->count() >= 5) {
            throw ValidationException::withMessages(['limit' => __('request.error.limit')]);
        }

        $req = DB::transaction(function () use ($data, $estimate, $user) {
            $req = ServiceRequest::create([
                'buyer_id' => $user->id,
                'price_estimate_id' => $estimate?->id,
                'furniture_type_id' => $estimate->furniture_type_id ?? $data['furniture_type_id'],
                'district_id' => $data['district_id'],
                'address' => $data['address'],
                'apartment' => $data['apartment'] ?? null,
                'floor' => $data['floor'] ?? null,
                'lat' => $data['lat'] ?? null,
                'lng' => $data['lng'] ?? null,
                'budget_low_tiyin' => $estimate?->low_tiyin,
                'budget_high_tiyin' => $estimate?->high_tiyin,
                'preferred_date' => $data['preferred_date'],
                'preferred_slot' => $data['preferred_slot'],
                'invited_seller_id' => $data['invited_seller_id'] ?? null,
                'closes_at' => now()->addHours(ServiceRequest::OPEN_HOURS),
            ]);
            $estimate?->update(['user_id' => $estimate->user_id ?? $user->id]);
            AuditLog::record('request.created', $req);

            return $req;
        });

        $request->session()->forget('estimate_id');
        NotifySellersOfRequest::dispatch($req->id);
        try {
            foreach ($request->file('photos', []) as $photo) {
                $req->addMedia($photo)->toMediaCollection('photos');
            }
        } catch (Throwable $e) { // so‘rov bor va ustalar xabardor: 500 berilsa xaridor ikkinchisini ochardi (ARCH-27)
            report($e);

            return to_route('requests.offers', $req)->with('error', __('request.photos_failed'));
        }

        return to_route('requests.offers', $req);
    }

    /** Xaridor so‘rovni muddatidan oldin yopadi: ustalar endi taklif yubora olmaydi. Buyurtma ochilgan so‘rov yopilmaydi. */
    public function close(Request $request, ServiceRequest $serviceRequest, SellerNotifier $notifier): RedirectResponse
    {
        abort_unless($serviceRequest->buyer_id === $request->user()->id, 404);
        // Shartli UPDATE: shu payt tanlangan (ordered) so‘rov ustidan yozilmaydi (ARCH-110)
        if (ServiceRequest::whereKey($serviceRequest->id)->where('status', 'open')->update(['status' => 'closed'])) {
            AuditLog::record('request.closed', $serviceRequest, ['meta' => ['reason' => 'buyer']]);
            // Taklif yuborgan ustalarga: so‘rov yopildi, kutish shart emas
            $serviceRequest->offers()->where('status', 'sent')->with('seller.user')->get()
                ->each(fn ($offer) => $notifier->notify($offer->seller, 'request_closed', ['number' => $serviceRequest->number]));
        }

        return back()->with('status', __('request.closed_by_you'));
    }

    /** Muddati o‘tgan (5 taklifga yetmagan) so‘rovni yana 24 soatga qayta ochish — 7 kungacha. */
    public function reopen(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        abort_unless($serviceRequest->buyer_id === $request->user()->id, 404);
        if (! $serviceRequest->reopenable()) {
            return back()->withErrors(['request' => __('request.error.not_reopenable')]);
        }
        if (ServiceRequest::where('buyer_id', $serviceRequest->buyer_id)->where('status', 'open')->count() >= self::MAX_OPEN) { // NEW-002
            return back()->withErrors(['request' => __('request.error.limit')]);
        }
        $expired = $serviceRequest->closes_at->isPast();
        $reopened = ServiceRequest::whereKey($serviceRequest->id)->where('status', 'closed')->update([
            'status' => 'open', 'closes_at' => now()->addHours(ServiceRequest::OPEN_HOURS), 'preferred_date' => $serviceRequest->measureDate(),
        ]);
        if (! $reopened) {
            return back()->withErrors(['request' => __('request.error.not_reopenable')]);
        }
        AuditLog::record('request.reopened', $serviceRequest);
        if ($expired) { // yopib-ochib ustalarga qayta-qayta xabar yuborib bo‘lmaydi: oldingi 24 soat tugagan bo‘lsagina
            NotifySellersOfRequest::dispatch($serviceRequest->id);
        }

        return back()->with('status', __('request.reopened'));
    }

    public function offers(Request $request, ServiceRequest $serviceRequest): Response|RedirectResponse
    {
        abort_unless($serviceRequest->buyer_id === $request->user()?->id, 404);
        // Kelishuv yoki nizo bilan bekor bo‘lgan buyurtmada so‘rov qaytmaydi: o‘sha buyurtma ko‘rsatiladi
        $order = $serviceRequest->order ?? ($serviceRequest->status === 'ordered' ? Order::where('request_id', $serviceRequest->id)->latest('id')->first() : null);
        if ($order) {
            return to_route('orders.show', $order);
        }
        $serviceRequest->update(['offers_seen_at' => now()]); // ko‘rilmagan taklifning lidi ustaga qaytadi (COMP-12)
        $serviceRequest->load('furnitureType', 'district', 'estimate');
        $p = $serviceRequest->estimate?->params;

        $offers = $serviceRequest->offers()->where('status', 'sent')
            ->with('seller.district', 'seller.portfolio.media', 'seller.portfolio.furnitureType', 'seller.subscription.plan')
            ->get();

        return Inertia::render('Requests/Offers', [
            'request' => [
                'id' => $serviceRequest->id,
                'number' => $serviceRequest->number,
                'type' => $serviceRequest->furnitureType->localizedName(),
                'dims' => $p ? "{$p['w']} × {$p['h']} × {$p['d']}" : null,
                'district' => $serviceRequest->district->localizedName(),
                'low' => $serviceRequest->budget_low_tiyin,
                'high' => $serviceRequest->budget_high_tiyin,
                'closesAt' => $serviceRequest->closes_at->toIso8601String(),
                'open' => $serviceRequest->acceptsOffers(),
                'closable' => $serviceRequest->status === 'open',
                'reopenable' => $serviceRequest->reopenable(),
                'offersCount' => $serviceRequest->offers_count,
                'measureDate' => __('date.day_month', ['d' => $serviceRequest->measureDate()->day, 'm' => __('date.month.'.$serviceRequest->measureDate()->month)]),
                // Mos ustalar: tekshirilgan + shu tumanda ishlaydi + shu turni qiladi (PLAN §4)
                'matched' => Seller::where('status', 'verified')
                    ->whereHas('serviceAreas', fn ($q) => $q->whereKey($serviceRequest->district_id))
                    ->whereHas('furnitureTypes', fn ($q) => $q->whereKey($serviceRequest->furniture_type_id))
                    ->count(),
            ],
            'offers' => $offers->map(function (Offer $o) {
                $portfolio = $o->seller->portfolio;
                // Taklifga biriktirilgan rasmlar; bo‘lmasa — portfolioning oxirgilari
                $picked = $portfolio->whereIn('id', $o->portfolio_item_ids ?? [])->values();
                $photos = ($picked->isNotEmpty() ? $picked : $portfolio->sortByDesc('id'))->take(3)->map(fn (PortfolioItem $i) => [
                    'url' => $i->photoUrl(),
                    'full' => $i->photoUrl('large'),
                    'caption' => $i->caption ?: ($i->furnitureType?->localizedName() ?? ''),
                ])->values()->all();
                // Portfoliosi yo‘q ustada — joy egalari (preview: "Ish")
                $photos = array_pad($photos, 3, ['url' => null, 'caption' => __('offers.work')]);

                return [
                    'id' => $o->id,
                    'price' => $o->price_tiyin,
                    'days' => $o->duration_days,
                    'warrantyMonths' => $o->warranty_months,
                    'comment' => (string) $o->comment,
                    'expired' => $o->isExpired(),
                    'material' => $o->material,
                    'hardware' => $o->hardware,
                    'measurementFee' => $o->measurement_fee_tiyin,
                    'responseMinutes' => $o->seller->avg_response_minutes,
                    'morePhotos' => max(0, $portfolio->count() - 3),
                    'master' => $o->seller->summary($photos),
                ];
            }),
        ]);
    }

    /** Sessiyadagi kalkulyator natijasi (faqat shu foydalanuvchiniki yoki egasiz). */
    private function estimate(Request $request): ?PriceEstimate
    {
        $estimate = PriceEstimate::with('furnitureType')->find($request->session()->get('estimate_id'));

        return $estimate && in_array($estimate->user_id, [null, $request->user()?->id], true) ? $estimate : null;
    }

    /**
     * O‘lchash uchun ertadan boshlab 5 kun (yakshanbasiz).
     *
     * @return list<Carbon>
     */
    public static function dates(): array
    {
        $out = [];
        for ($d = today()->addDay(); count($out) < 5; $d = $d->addDay()) {
            if (! $d->isSunday() && ! in_array($d->format('m-d'), self::HOLIDAYS, true) && ! in_array($d->toDateString(), Setting::get('holidays', []), true)) {
                $out[] = $d->copy();
            }
        }

        return $out;
    }
}
