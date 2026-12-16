<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\PhoneLoginController;
use App\Jobs\NotifySellersOfRequest;
use App\Models\AuditLog;
use App\Models\District;
use App\Models\FurnitureType;
use App\Models\PriceEstimate;
use App\Models\Seller;
use App\Models\ServiceRequest;
use App\Services\Auth\PhoneLogin;
use App\Services\Auth\SmsCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ServiceRequestController extends Controller
{
    public const MAX_PHOTOS = 6;

    public function create(Request $request, SmsCodeService $codes): Response
    {
        $estimate = $this->estimate($request);
        $type = $estimate->furnitureType ?? FurnitureType::where('slug', $request->query('tur'))->first();
        $phone = $request->user() ? null : $request->session()->get('sms_phone');

        return Inertia::render('Requests/Create', [
            'estimate' => $estimate ? [
                'params' => $estimate->params,
                'low' => $estimate->low_tiyin,
                'high' => $estimate->high_tiyin,
            ] : null,
            'typeId' => $type?->id,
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
            'code' => [Rule::requiredIf(! $request->user()), 'nullable', 'digits:6'],
        ]);

        // Kod faqat qolgan maydonlar to‘g‘ri bo‘lgandan keyin ishlatiladi — aks holda behuda yonib ketadi
        $user = $request->user() ?? $login->login($request, PhoneLoginController::phoneFrom($request), $data['code']);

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
                'closes_at' => now()->addHours(ServiceRequest::OPEN_HOURS),
            ]);
            $estimate?->update(['user_id' => $estimate->user_id ?? $user->id]);
            AuditLog::record('request.created', $req);

            return $req;
        });

        foreach ($request->file('photos', []) as $photo) {
            $req->addMedia($photo)->toMediaCollection('photos');
        }
        $request->session()->forget('estimate_id');
        NotifySellersOfRequest::dispatch($req->id);

        return to_route('requests.offers', $req);
    }

    public function offers(Request $request, ServiceRequest $serviceRequest): Response
    {
        abort_unless($serviceRequest->buyer_id === $request->user()?->id, 404);
        $serviceRequest->load('furnitureType', 'district');

        // shortcut: takliflar ro‘yxati 4-bosqichda; hozircha kutish holati
        return Inertia::render('Requests/Offers', [
            'request' => [
                'number' => $serviceRequest->number,
                'type' => $serviceRequest->furnitureType->localizedName(),
                'district' => $serviceRequest->district->localizedName(),
                'low' => $serviceRequest->budget_low_tiyin,
                'high' => $serviceRequest->budget_high_tiyin,
                'closesAt' => $serviceRequest->closes_at->toIso8601String(),
                'offersCount' => $serviceRequest->offers_count,
                // Mos ustalar: tekshirilgan + shu tumanda ishlaydi + shu turni qiladi (PLAN §4)
                'matched' => Seller::where('status', 'verified')
                    ->whereHas('serviceAreas', fn ($q) => $q->whereKey($serviceRequest->district_id))
                    ->whereHas('furnitureTypes', fn ($q) => $q->whereKey($serviceRequest->furniture_type_id))
                    ->count(),
            ],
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
            if (! $d->isSunday()) {
                $out[] = $d->copy();
            }
        }

        return $out;
    }
}
