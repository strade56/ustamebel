<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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

    protected $casts = ['signed_at' => 'datetime', 'superseded_at' => 'datetime'];

    /** Qayta o‘lchashdan keyin eski dalolatnoma arxivda qoladi; hamma joyda faqat amaldagisi ko‘rinadi (FUNC-13). */
    protected static function booted(): void
    {
        static::addGlobalScope('current', fn (Builder $q) => $q->whereNull('superseded_at'));
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos')->useDisk(config('filesystems.media_private'));
        $this->addMediaCollection('signature')->useDisk(config('filesystems.media_private'))->singleFile();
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
