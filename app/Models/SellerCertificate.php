<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/** Ustaning ommaviy sertifikati (masalan, ishlab chiqaruvchi hamkorligi). Profilda faqat moderator tasdiqlagandan keyin ko‘rinadi. */
class SellerCertificate extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const MAX_PER_SELLER = 10;

    protected $guarded = [];

    protected $casts = ['reviewed_at' => 'datetime'];

    public function registerMediaCollections(): void
    {
        // fayl maxfiy diskda; ommaga faqat tasdiqlangan bo‘lsa, marshrut orqali beriladi
        $this->addMediaCollection('file')->useDisk(config('filesystems.media_private'))->singleFile();
    }

    /** @return BelongsTo<Seller, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }
}
