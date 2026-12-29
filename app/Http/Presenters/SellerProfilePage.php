<?php

namespace App\Http\Presenters;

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
use App\Support\Phone;
use Illuminate\Support\Facades\DB;

/** Ustaning o‘z profili (Seller/Profile) uchun props. */
class SellerProfilePage
{
    /** @return array<string, mixed> */
    public function build(Seller $seller): array
    {
        $seller->load('user', 'district', 'documents', 'portfolio.media', 'portfolio.furnitureType', 'portfolio.district');
        $docs = $seller->documents->keyBy('type');
        $from = DB::table('seller_furniture_types')->where('seller_id', $seller->id)->pluck('from_price_tiyin', 'furniture_type_id');

        return [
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
            ]])->concat($seller->user->notices()->latest('id')->limit(20)->get()->map(fn (UserNotice $n) => ['at' => $n->created_at, 'row' => $n->present()]))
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
        ];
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
