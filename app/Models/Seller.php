<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Seller extends Model
{
    // Faqat usta o‘zi tahrirlaydigan maydonlar (SEC-19): holat, tekshiruv, reyting va karta forceFill bilan yoziladi
    protected $fillable = [
        'user_id', 'brand_name', 'legal_type', 'stir', 'district_id', 'workshop_address', 'experience_since', 'warranty_months', 'warranty_terms',
        'monthly_capacity', 'work_days', 'work_from', 'work_to', 'lead_days_min', 'lead_days_max', 'telegram_username', 'instagram_username', 'notify_off',
    ];

    protected $casts = [
        'stir' => 'encrypted',
        'payout_account' => 'encrypted:array',
        'verified_at' => 'datetime',
        'submitted_at' => 'datetime',
        'payout_enabled_at' => 'datetime',
        'rating_avg' => 'float',
        'work_days' => 'array',
        'notify_off' => 'array',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /** @return HasMany<SellerDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(SellerDocument::class);
    }

    /** @return BelongsToMany<District, $this> */
    public function serviceAreas(): BelongsToMany
    {
        return $this->belongsToMany(District::class, 'seller_service_areas');
    }

    /** @return BelongsToMany<FurnitureType, $this> */
    public function furnitureTypes(): BelongsToMany
    {
        return $this->belongsToMany(FurnitureType::class, 'seller_furniture_types')->withPivot('from_price_tiyin');
    }

    /** Telegram bildirishnoma guruhlari; kabinetdagi ro‘yxatga yozish doim ishlaydi. */
    public const NOTIFY_GROUPS = ['requests', 'questions', 'certificates'];

    public function wantsTelegram(string $group): bool
    {
        return ! in_array($group, $this->notify_off ?? [], true);
    }

    /** @return HasMany<SellerReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(SellerReport::class);
    }

    /** @return HasMany<SellerNotice, $this> */
    public function notices(): HasMany
    {
        return $this->hasMany(SellerNotice::class);
    }

    /** @return HasMany<SellerQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(SellerQuestion::class);
    }

    /** @return HasMany<SellerCertificate, $this> */
    public function certificates(): HasMany
    {
        return $this->hasMany(SellerCertificate::class);
    }

    /** @return HasMany<PortfolioItem, $this> */
    public function portfolio(): HasMany
    {
        return $this->hasMany(PortfolioItem::class);
    }

    /** @return HasOne<Subscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->where('status', 'active')->latestOfMany();
    }

    /** @return HasMany<Offer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /** Joriy tarif; obuna bo‘lmasa — bepul. */
    public function plan(): Plan
    {
        return $this->subscription->plan ?? Plan::where('code', 'free')->firstOrFail();
    }

    public function serves(ServiceRequest $request): bool
    {
        // Xaridor shaxsan taklif qilgan usta hudud yoki turidan qat’i nazar javob bera oladi (FUNC-107)
        return $request->invited_seller_id === $this->id
            || ($this->serviceAreas->contains('id', $request->district_id)
                && $this->furnitureTypes->contains('id', $request->furniture_type_id));
    }

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }

    /**
     * Hisob raqami kiritilgan, admin tasdig‘i kutilmoqda.
     *
     * @param  Builder<self>  $q
     */
    public function scopeAwaitingPayoutReview(Builder $q): void
    {
        $q->whereNotNull('payout_account')->whereNull('payout_enabled_at');
    }

    /** Pul yechish faqat bank rekvizitlari tasdiqlangach. */
    public function canWithdraw(): bool
    {
        return $this->payout_enabled_at !== null;
    }

    /**
     * Usta kartasi uchun (MasterCard / OfferCard: MasterSummary).
     *
     * @param  list<array{url: ?string, caption: string}>  $photos
     * @return array<string, mixed>
     */
    public function summary(array $photos = []): array
    {
        return [
            'id' => $this->id,
            'name' => $this->brand_name,
            'initials' => $this->initials(),
            'color' => $this->avatar_color,
            'district' => $this->district?->localizedName() ?? '',
            'verified' => $this->isVerified(),
            'rating' => (float) $this->rating_avg,
            'reviews' => $this->rating_count,
            'orders' => $this->orders_done,
            'photos' => $photos,
        ];
    }

    public function initials(): string
    {
        return initials($this->brand_name);
    }
}
