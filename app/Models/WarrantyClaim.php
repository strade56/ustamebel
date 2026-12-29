<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/** Yopilgan buyurtma bo‘yicha kafolat murojaati (FUNC-14). */
class WarrantyClaim extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $guarded = [];

    protected $casts = ['due_at' => 'datetime', 'answered_at' => 'datetime', 'escalated_at' => 'datetime', 'resolved_at' => 'datetime'];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos')->useDisk(config('filesystems.media_private'));
    }

    /** Xaridor moderatorga murojaat qila oladi: usta javobi qoniqtirmadi yoki muddatida javob yo‘q. */
    public function canEscalate(): bool
    {
        return $this->escalated_at === null && ($this->status === 'answered' || ($this->status === 'open' && $this->due_at->isPast()));
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
