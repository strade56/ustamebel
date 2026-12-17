<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Xaridorning ustaga savoli. Usta javob bergandan keyingina profilda ommaga ko‘rinadi. */
class SellerQuestion extends Model
{
    protected $guarded = [];

    protected $casts = ['answered_at' => 'datetime'];

    /** @return BelongsTo<Seller, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }
}
