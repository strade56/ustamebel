<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class SellerDocument extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const TYPES = ['passport', 'license', 'workshop_photo', 'bank_details'];

    protected $guarded = [];

    protected $casts = ['data' => 'encrypted:array', 'reviewed_at' => 'datetime'];

    public function registerMediaCollections(): void
    {
        // Shaxsiy hujjatlar — faqat moderator ko‘radi
        $this->addMediaCollection('file')->useDisk(config('filesystems.media_private'))->singleFile();
    }
}
