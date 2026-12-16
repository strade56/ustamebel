<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/** Xaridor so‘rovi. `Request` nomi Laravel’niki bilan to‘qnashmasligi uchun ServiceRequest. */
class ServiceRequest extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const SLOTS = ['09-12', '12-15', '15-19'];

    public const OPEN_HOURS = 24;

    public const MAX_OFFERS = 5;

    protected $table = 'requests';

    protected $guarded = [];

    protected $casts = [
        'preferred_date' => 'date',
        'closes_at' => 'datetime',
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
        $this->addMediaCollection('photos')->useDisk('local');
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
