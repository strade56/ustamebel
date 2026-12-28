<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payout extends Model
{
    /** Provayder javobi shu vaqtdan uzoq kelmasa natija noma‘lum: xodim qo‘lda hal qiladi. */
    public const STUCK_MINUTES = 10;

    protected $guarded = [];

    /** @param Builder<self> $q */
    public function scopeStuck(Builder $q): void
    {
        $q->where('status', 'pending')->where('created_at', '<', now()->subMinutes(self::STUCK_MINUTES));
    }

    /** {@see self::scopeStuck()} bitta yozuv uchun. */
    public function isStuck(): bool
    {
        return $this->status === 'pending' && $this->created_at < now()->subMinutes(self::STUCK_MINUTES);
    }

    /** @return BelongsTo<Seller, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }
}
