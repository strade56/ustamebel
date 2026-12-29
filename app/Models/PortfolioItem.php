<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class PortfolioItem extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $guarded = [];

    public function registerMediaCollections(): void
    {
        // Portfolio ommaviy: xaridorlar taklif va profilda ko‘radi
        $this->addMediaCollection('photo')->useDisk(config('filesystems.media_public'))->singleFile();
    }

    /** Katak uchun 400 px, kattalashtirish uchun 1200 px (UX-114). Yuklash paytida tayyorlanadi: ImageScrub ham shu rasmni shu yerda ochadi. */
    public function registerMediaConversions(?Media $media = null): void
    {
        foreach (['thumb' => 400, 'large' => 1200] as $name => $px) {
            $this->addMediaConversion($name)->nonQueued()->fit(Fit::Max, $px, $px)->format('webp');
        }
    }

    /** Tayyor nusxasi yo‘q eski rasmda asl fayl qaytadi. */
    public function photoUrl(string $size = 'thumb'): ?string
    {
        return $this->getFirstMedia('photo')?->getAvailableUrl([$size]);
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
}
