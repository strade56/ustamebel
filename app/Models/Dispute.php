<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dispute extends Model
{
    public const REASONS = ['quality', 'size_mismatch', 'material_mismatch', 'delay', 'damage', 'other'];

    protected $guarded = [];

    protected $casts = [
        'reasons' => 'array',
        'proposal' => 'array',
        'deadline_at' => 'datetime',
        'escalated_at' => 'datetime',
        'extended_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::created(fn (self $d) => $d->forceFill(['number' => 'N-'.(1092 + $d->id)])->saveQuietly());
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<OrderStage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(OrderStage::class, 'order_stage_id');
    }

    /** @return HasMany<DisputeEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(DisputeEvent::class)->orderBy('id');
    }
}
