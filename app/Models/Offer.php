<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Offer extends Model
{
    protected $guarded = [];

    /** Taklif narxi shuncha kun amal qiladi; narx o‘zgartirilsa yoki taklif tiklansa, qaytadan sanaladi. */
    public const VALID_DAYS = 14;

    protected $casts = ['portfolio_item_ids' => 'array'];

    public function isExpired(): bool
    {
        return (bool) $this->updated_at?->lt(now()->subDays(self::VALID_DAYS));
    }

    /** @return BelongsTo<ServiceRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class, 'request_id');
    }

    /** @return BelongsTo<Seller, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    /** @return HasOne<Lead, $this> */
    public function lead(): HasOne
    {
        return $this->hasOne(Lead::class);
    }
}
