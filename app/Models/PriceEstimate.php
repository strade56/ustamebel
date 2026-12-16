<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceEstimate extends Model
{
    protected $guarded = [];

    protected $casts = ['params' => 'array'];

    /** @return BelongsTo<FurnitureType, $this> */
    public function furnitureType(): BelongsTo
    {
        return $this->belongsTo(FurnitureType::class);
    }
}
