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

    protected $casts = ['data' => 'array', 'reviewed_at' => 'datetime'];
}
