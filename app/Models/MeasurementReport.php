<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class MeasurementReport extends Model implements HasMedia
{
    use InteractsWithMedia;

    /** Majburiy fotolar (preview: Umumiy, Burchak, Rozetka, Shift). */
    public const PHOTOS = ['general', 'corner', 'socket', 'ceiling'];

    /** Devor shundan qiyshiq bo‘lsa, ustaga ogohlantirish (mm). */
    public const SKEW_WARN_MM = 5;

    protected $guarded = [];

    protected $casts = ['signed_at' => 'datetime'];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos')->useDisk('local');
        $this->addMediaCollection('signature')->useDisk('local')->singleFile();
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function skewWarning(): bool
    {
        return $this->wall_skew_mm >= self::SKEW_WARN_MM;
    }
}
