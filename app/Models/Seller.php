<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Seller extends Model
{
    protected $guarded = [];

    protected $casts = [
        'verified_at' => 'datetime',
        'payout_enabled_at' => 'datetime',
        'rating_avg' => 'float',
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
        return $this->belongsToMany(FurnitureType::class, 'seller_furniture_types');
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

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }

    /** Pul yechish faqat bank rekvizitlari tasdiqlangach. */
    public function canWithdraw(): bool
    {
        return $this->payout_enabled_at !== null;
    }

    public function initials(): string
    {
        return initials($this->brand_name);
    }
}
