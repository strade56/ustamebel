<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Xaridor shikoyati ustaga qarshi; moderator ko‘rib chiqadi. */
class SellerReport extends Model
{
    public const REASONS = ['fraud', 'off_platform', 'quality', 'fake_reviews', 'other'];

    protected $guarded = [];

    protected $casts = ['reviewed_at' => 'datetime'];

    /** @return BelongsTo<Seller, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    /** @return BelongsTo<Review, $this> */
    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class)->withoutGlobalScope('visible');
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
