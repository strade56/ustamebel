<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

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

    /** Fayl diskda APP_KEY bilan shifrlangan yotadi: disk yoki zaxira nusxasi tarqalsa ham hujjat ochilmaydi (SEC-23). */
    public function storeFile(UploadedFile $file): void
    {
        $this->addMediaFromString(Crypt::encryptString($file->getContent()))->usingFileName(Str::random(20).'.enc')
            ->withCustomProperties(['mime' => $file->getMimeType()])->toMediaCollection('file');
    }

    /** Shifrlangan faylning asl mazmuni; `mime` belgisi yo‘q (eski) fayl — null. */
    public static function decrypted(Media $media): ?string
    {
        return $media->hasCustomProperty('mime') ? Crypt::decryptString((string) stream_get_contents($media->stream())) : null;
    }
}
