<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Review extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const TAGS = ['material', 'polite', 'ontime', 'clean', 'price'];

    public const CRITERIA = ['quality', 'deadline', 'communication', 'cleanliness'];

    protected $guarded = [];

    protected $casts = ['tags' => 'array', 'anonymous' => 'boolean', 'replied_at' => 'datetime', 'hidden_at' => 'datetime'];

    /** Moderator yashirgan sharh hech qayerda ko‘rinmaydi va reytingga kirmaydi (FUNC-17). */
    protected static function booted(): void
    {
        static::addGlobalScope('visible', fn (Builder $q) => $q->whereNull('reviews.hidden_at'));
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos')->useDisk(config('filesystems.media_private'));
    }

    /** @return BelongsTo<Seller, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    /** @return BelongsTo<User, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }
}
