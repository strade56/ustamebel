<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\District;
use App\Models\FurnitureType;
use App\Models\PortfolioItem;
use App\Models\Review;
use App\Models\Seller;
use App\Models\SellerCertificate;
use App\Models\SellerDocument;
use App\Models\SellerNotice;
use App\Models\SellerQuestion;
use App\Models\SellerReport;
use App\Models\UserNotice;
use App\Support\ImageScrub;
use App\Support\NoLink;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function show(Request $request): Response
    {
        $seller = FeedController::seller($request);
        $seller->load('user', 'district', 'documents', 'portfolio.media', 'portfolio.furnitureType', 'portfolio.district');
        $docs = $seller->documents->keyBy('type');
        $from = DB::table('seller_furniture_types')->where('seller_id', $seller->id)->pluck('from_price_tiyin', 'furniture_type_id');

        return Inertia::render('Seller/Profile', [
            'profile' => [
                'name' => $seller->brand_name,
                'initials' => $seller->initials(),
                'color' => $seller->avatar_color,
                'verified' => $seller->isVerified(),
                'status' => $seller->status,
                'reviewNote' => $seller->isVerified() ? null : $seller->review_note,
                'rating' => (float) $seller->rating_avg,
                'reviews' => $seller->rating_count,
                'orders' => $seller->orders_done,
                'since' => $seller->experience_since,
                'owner' => $seller->user->name,
                'phone' => Phone::format($seller->user->phone),
                'address' => $seller->workshop_address,
                'capacity' => $seller->monthly_capacity,
                'warranty' => $seller->warranty_months,
                'payoutEnabled' => $seller->canWithdraw(),
                'telegram' => (bool) $seller->user->telegram_chat_id,
            ],
            'documents' => array_map(fn (string $type) => [
                'type' => $type,
                'status' => $docs[$type]->status ?? 'missing',
                'detail' => $this->detail($seller, $type, $docs[$type] ?? null),
                'note' => $docs[$type]->note ?? null,
            ], SellerDocument::TYPES),
            'questions' => $seller->questions()->orderByRaw('answered_at is not null')->latest('id')->limit(50)->get()->map(fn (SellerQuestion $q) => [
                'id' => $q->id,
                'body' => $q->body,
                'answer' => $q->answer,
            ]),
            'warrantyTerms' => $seller->warranty_terms,
            'social' => ['telegram' => $seller->telegram_username, 'instagram' => $seller->instagram_username],
            // Shikoyat qiluvchi shaxsi va izohi ustaga ko‘rsatilmaydi: faqat sabab, sana va holat
            'reports' => $seller->reports()->whereNull('review_id')->latest('id')->limit(20)->get()->map(fn (SellerReport $r) => [
                'id' => $r->id,
                'reason' => $r->reason,
                'date' => $r->created_at?->format('d.m.Y'),
                'status' => $r->status,
            ]),
            'reviewsToAnswer' => Review::with('buyer')->where('seller_id', $seller->id)->latest('id')->limit(10)->get()->map(fn (Review $r) => [
                'id' => $r->id,
                'rating' => $r->rating,
                'body' => $r->body,
                'author' => $r->anonymous ? null : explode(' ', (string) $r->buyer?->name)[0],
                'reply' => $r->reply,
            ]),
            'notifyOn' => array_values(array_filter(Seller::NOTIFY_GROUPS, fn (string $g) => $seller->wantsTelegram($g))),
            // Usta va hisob (buyurtma) xabarlari bitta ro‘yxatda
            'notices' => $seller->notices()->latest('id')->limit(20)->get()->toBase()->map(fn (SellerNotice $n) => ['at' => $n->created_at, 'row' => [
                'id' => "s{$n->id}",
                'text' => __("sellernotice.$n->kind", $n->params ?? []),
                'url' => null,
                'date' => $n->created_at->format('d.m.Y H:i'),
                'unread' => $n->read_at === null,
            ]])->concat($request->user()->notices()->latest('id')->limit(20)->get()->map(fn (UserNotice $n) => ['at' => $n->created_at, 'row' => $n->present()]))
                ->sortByDesc('at')->take(20)->pluck('row'),
            'typePrices' => $seller->furnitureTypes->sortBy('sort')->map(fn (FurnitureType $t) => ['id' => $t->id, 'name' => $t->localizedName(), 'som' => ($from[$t->id] ?? null) ? intdiv((int) $from[$t->id], 100) : null])->values(),
            'lead' => ['min' => $seller->lead_days_min, 'max' => $seller->lead_days_max],
            'hours' => ['days' => $seller->work_days ?? [], 'from' => $seller->work_from, 'to' => $seller->work_to],
            'certificates' => $seller->certificates()->with('media')->latest('id')->get()->map(fn (SellerCertificate $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'issuer' => $c->issuer,
                'year' => $c->year,
                'status' => $c->status,
                'reason' => $c->status === 'rejected' ? $c->reject_reason : null,
            ]),
            'areas' => $seller->serviceAreas->pluck('id'),
            'types' => $seller->furnitureTypes->pluck('id'),
            'allDistricts' => District::orderBy('sort')->get()->map(fn (District $d) => ['id' => $d->id, 'name' => $d->localizedName()]),
            'allTypes' => FurnitureType::orderBy('sort')->get()->map(fn (FurnitureType $t) => ['id' => $t->id, 'name' => $t->localizedName()]),
            'portfolio' => $seller->portfolio->sortByDesc('id')->values()->map(fn (PortfolioItem $p) => [
                'id' => $p->id,
                'caption' => $p->caption ?: collect([$p->furnitureType?->localizedName(), $p->district?->localizedName()])->filter()->join(', '),
                'typeId' => $p->furniture_type_id,
                'url' => $p->photoUrl(),
            ]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $seller = FeedController::seller($request);
        $seller->update($request->validate([
            'brand_name' => ['required', 'string', 'max:80', NoLink::RULE],
            'workshop_address' => ['nullable', 'string', 'max:255'],
            'experience_since' => ['nullable', 'integer', 'between:1980,'.now()->year],
            'warranty_months' => ['required', 'integer', 'between:0,120'],
            'monthly_capacity' => ['nullable', 'string', 'max:32'],
        ]));
        AuditLog::record('seller.updated', $seller, ['meta' => ['fields' => array_keys($seller->getChanges())]]);

        return back()->with('status', __('profile.saved'));
    }

    /** Ish soatlari: ommaviy profilda ko‘rinadi. Kunlar bo‘sh bo‘lsa — ko‘rsatilmaydi. */
    public function hours(Request $request): RedirectResponse
    {
        $seller = FeedController::seller($request);
        $data = $request->validate([
            'work_days' => ['present', 'array'],
            'work_days.*' => ['integer', 'between:1,7', 'distinct'],
            'work_from' => ['nullable', 'required_with:work_days.0', 'date_format:H:i'],
            'work_to' => ['nullable', 'required_with:work_days.0', 'date_format:H:i', 'after:work_from'],
        ]);
        sort($data['work_days']);
        $seller->update($data['work_days'] ? $data : ['work_days' => null, 'work_from' => null, 'work_to' => null]);
        AuditLog::record('seller.updated', $seller, ['meta' => ['fields' => ['work_hours']]]);

        return back()->with('status', __('profile.saved'));
    }

    /** Yetkazib berish muddati (kun, dan–gacha): ommaviy profilda ko‘rinadi. Bo‘sh qoldirilsa — yashiriladi. */
    public function leadTime(Request $request): RedirectResponse
    {
        $seller = FeedController::seller($request);
        $data = $request->validate([
            'lead_days_min' => ['nullable', 'required_with:lead_days_max', 'integer', 'between:1,365'],
            'lead_days_max' => ['nullable', 'required_with:lead_days_min', 'integer', 'between:1,365', 'gte:lead_days_min'],
        ]);
        $seller->update($data);
        AuditLog::record('seller.updated', $seller, ['meta' => ['fields' => ['lead_days']]]);

        return back()->with('status', __('profile.saved'));
    }

    /** Kafolat shartlari (nimani qoplaydi, nimani qoplamaydi): ommaviy profilda ko‘rinadi. */
    public function warrantyTerms(Request $request): RedirectResponse
    {
        $seller = FeedController::seller($request);
        $data = $request->validate(['warranty_terms' => ['nullable', 'string', 'max:1000']]);
        $seller->update($data);
        AuditLog::record('seller.updated', $seller, ['meta' => ['fields' => ['warranty_terms']]]);

        return back()->with('status', __('profile.saved'));
    }

    /** Telegram va Instagram: faqat shu usta bilan buyurtmasi bor xaridorga ko‘rinadi (telefon bilan bir xil qoida). */
    public function social(Request $request): RedirectResponse
    {
        $seller = FeedController::seller($request);
        $data = $request->validate([
            'telegram_username' => ['nullable', 'regex:/^@?[A-Za-z][A-Za-z0-9_]{4,31}$/'],
            'instagram_username' => ['nullable', 'regex:/^@?[A-Za-z0-9._]{1,30}$/'],
        ]);
        $seller->update(array_map(fn ($v) => $v ? ltrim($v, '@') : null, $data));
        AuditLog::record('seller.updated', $seller, ['meta' => ['fields' => ['social']]]);

        return back()->with('status', __('profile.saved'));
    }

    /** Mutaxassislik bo‘yicha boshlang‘ich narx (so‘mda kiritiladi, tiyinda saqlanadi). Bo‘sh — ko‘rsatilmaydi. */
    public function typePrices(Request $request): RedirectResponse
    {
        $seller = FeedController::seller($request);
        $own = $seller->furnitureTypes->pluck('id')->all();
        $data = $request->validate([
            'prices' => ['present', 'array'],
            'prices.*' => ['nullable', 'integer', 'between:10000,1000000000'],
        ]);
        foreach ($data['prices'] as $typeId => $som) {
            if (in_array((int) $typeId, $own, true)) {
                $seller->furnitureTypes()->updateExistingPivot((int) $typeId, ['from_price_tiyin' => $som ? $som * 100 : null]);
            }
        }
        AuditLog::record('seller.updated', $seller, ['meta' => ['fields' => ['type_prices']]]);

        return back()->with('status', __('profile.saved'));
    }

    /** Telegram bildirishnomalari: qaysi guruhlar yoqilgan (kabinetdagi ro‘yxat doim yoziladi). */
    public function notifySettings(Request $request): RedirectResponse
    {
        $seller = FeedController::seller($request);
        $data = $request->validate(['on' => ['present', 'array'], 'on.*' => ['string', Rule::in(Seller::NOTIFY_GROUPS)]]);
        $seller->update(['notify_off' => array_values(array_diff(Seller::NOTIFY_GROUPS, $data['on'])) ?: null]);

        return back()->with('status', __('profile.saved'));
    }

    /** Barcha bildirishnomalarni o‘qilgan deb belgilaydi. */
    public function noticesRead(Request $request): RedirectResponse
    {
        FeedController::seller($request)->notices()->whereNull('read_at')->update(['read_at' => now()]);
        $request->user()->notices()->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }

    /** Xizmat hududlari va mebel turlari (lenta va Telegram xabarlari shunga qarab). */
    public function areas(Request $request): RedirectResponse
    {
        $seller = FeedController::seller($request);
        $data = $request->validate([
            'district_ids' => ['required', 'array', 'min:1'],
            'district_ids.*' => ['integer', Rule::exists('districts', 'id')],
            'furniture_type_ids' => ['required', 'array', 'min:1'],
            'furniture_type_ids.*' => ['integer', Rule::exists('furniture_types', 'id')],
        ]);
        $seller->serviceAreas()->sync($data['district_ids']);
        $seller->furnitureTypes()->sync($data['furniture_type_ids']);
        AuditLog::record('seller.areas_updated', $seller, ['meta' => $data]);

        return back()->with('status', __('profile.saved'));
    }

    /** Tekshiruv hujjati yuklash: tasdiqlanganini almashtirib bo‘lmaydi; to‘rttasi ham bo‘lsa — moderatsiyaga. */
    public function document(Request $request, string $type): RedirectResponse
    {
        abort_unless(in_array($type, SellerDocument::TYPES, true), 404);
        $seller = FeedController::seller($request);
        $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:20480']]);

        $doc = SellerDocument::firstOrNew(['seller_id' => $seller->id, 'type' => $type]);
        if ($doc->status === 'approved') {
            throw ValidationException::withMessages(['file' => __('profile.doc_locked')]);
        }
        $doc->fill(['status' => 'pending', 'note' => null, 'reviewer_id' => null, 'reviewed_at' => null])->save();
        $doc->addMediaFromRequest('file')->toMediaCollection('file');

        $complete = $seller->documents()->whereIn('status', ['pending', 'approved'])->count() === count(SellerDocument::TYPES);
        if ($complete && in_array($seller->status, ['draft', 'needs_info', 'rejected'], true)) {
            $seller->forceFill(['status' => 'pending', 'submitted_at' => now()])->save();
        }
        AuditLog::record('seller.document_uploaded', $doc, ['meta' => ['type' => $type]]);

        return back()->with('status', __('profile.doc_sent'));
    }

    public function portfolioStore(Request $request): RedirectResponse
    {
        $seller = FeedController::seller($request);
        $data = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'caption' => ['nullable', 'string', 'max:80'],
            'furniture_type_id' => ['nullable', 'integer', Rule::exists('furniture_types', 'id')],
            'district_id' => ['nullable', 'integer', Rule::exists('districts', 'id')],
        ]);
        // ommaviy rasm: EXIF tozalanadi, nom va kengaytma serverda beriladi
        [$clean, $ext] = ImageScrub::clean($data['photo'], 'photo');
        $item = $seller->portfolio()->create(collect($data)->except('photo')->all());
        $item->addMedia($clean)->usingFileName(Str::random(20).'.'.$ext)->toMediaCollection('photo');

        return back()->with('status', __('profile.portfolio_added'));
    }

    public function portfolioDestroy(Request $request, PortfolioItem $item): RedirectResponse
    {
        abort_unless($item->seller_id === FeedController::seller($request)->id, 404);
        AuditLog::record('seller.portfolio_deleted', $item, ['meta' => ['caption' => $item->caption]]);
        $item->delete(); // medialibrary faylni ham o‘chiradi

        return back();
    }

    private function detail(Seller $seller, string $type, ?SellerDocument $doc): ?string
    {
        if (! $doc) {
            return null;
        }

        return match ($type) {
            'passport' => $seller->user->name,
            'license' => $seller->stir ? 'STIR '.trim(chunk_split($seller->stir, 3, ' ')) : null,
            'workshop_photo' => $seller->workshop_address,
            'bank_details' => collect([$doc->data['bank'] ?? null, $doc->data['card_mask'] ?? null])->filter()->join(' · ') ?: null,
            default => null,
        };
    }
}
