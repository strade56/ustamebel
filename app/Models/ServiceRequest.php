<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Xaridor so‘rovi. `Request` nomi Laravel’niki bilan to‘qnashmasligi uchun ServiceRequest.
 *
 * @property int|null $invited_seller_id
 */
class ServiceRequest extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const SLOTS = ['09-12', '12-15', '15-19'];

    public const OPEN_HOURS = 24;

    public const MAX_OFFERS = 5;

    protected $table = 'requests';

    protected $guarded = [];

    protected $casts = [
        'address' => 'encrypted',
        'apartment' => 'encrypted',
        'floor' => 'encrypted',
        'preferred_date' => 'date',
        'closes_at' => 'datetime',
        'offers_seen_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::created(function (self $r) {
            $r->forceFill(['number' => 'S-'.(5000 + $r->id)])->saveQuietly();
        });
    }

    public function registerMediaCollections(): void
    {
        // Xonadon ichi fotolari — ommaviy emas
        $this->addMediaCollection('photos')->useDisk(config('filesystems.media_private'));
    }

    /** @return HasMany<Offer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class, 'request_id');
    }

    /**
     * Amaldagi buyurtma: bekor bo‘lgani so‘rovni band qilmaydi (FUNC-112).
     *
     * @return HasOne<Order, $this>
     */
    public function order(): HasOne
    {
        return $this->hasOne(Order::class, 'request_id')->where('status', '!=', 'cancelled');
    }

    /** O‘lchash kuni: xaridor tanlagan sana, u o‘tib ketgan bo‘lsa — ertaga. */
    public function measureDate(): CarbonInterface
    {
        return $this->preferred_date->lt(today()) ? today()->addDay() : $this->preferred_date;
    }

    /** Qayta ochish mumkinmi: yopilgan, buyurtma yo‘q, o‘rinlar to‘lmagan, 7 kundan eski emas. */
    public function reopenable(): bool
    {
        return $this->status === 'closed' && $this->offers_count < self::MAX_OFFERS
            && $this->created_at->gt(now()->subDays(7)) && ! $this->order()->exists();
    }

    /** Taklif qabul qiladimi: ochiq, muddati o‘tmagan, 5 ta taklif to‘lmagan. */
    public function acceptsOffers(): bool
    {
        return $this->status === 'open' && $this->closes_at->isFuture() && $this->offers_count < self::MAX_OFFERS;
    }

    /**
     * Sotuvchi hududi va turlariga mos so‘rovlar.
     *
     * @param  Builder<self>  $q
     */
    public function scopeMatching(Builder $q, Seller $seller): void
    {
        $q->whereIn('district_id', $seller->serviceAreas()->pluck('districts.id'))
            ->whereIn('furniture_type_id', $seller->furnitureTypes()->pluck('furniture_types.id'));
    }

    /** @return BelongsTo<User, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /** @return BelongsTo<FurnitureType, $this> */
    public function furnitureType(): BelongsTo
    {
        return $this->belongsTo(FurnitureType::class);
    }

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /** @return BelongsTo<PriceEstimate, $this> */
    public function estimate(): BelongsTo
    {
        return $this->belongsTo(PriceEstimate::class, 'price_estimate_id');
    }
}
