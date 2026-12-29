<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class StageEvidence extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $table = 'stage_evidence';

    protected $guarded = [];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('file')->useDisk(config('filesystems.media_private'))->singleFile();
    }
}
