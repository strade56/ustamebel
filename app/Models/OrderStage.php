<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderStage extends Model
{
    /** Tartib bo‘yicha; pul faqat avans, ishlab chiqarish va o‘rnatishda (split_bps shu tartibda). */
    public const CODES = ['advance', 'measurement', 'estimate', 'production', 'installation', 'acceptance', 'closed'];

    public const PAID = ['advance', 'production', 'installation'];

    protected $guarded = [];

    protected $casts = [
        'funded_at' => 'datetime',
        'due_at' => 'datetime',
        'submitted_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'reminder_sent_at' => 'datetime',
    ];

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<StageEvidence, $this> */
    public function evidence(): HasMany
    {
        return $this->hasMany(StageEvidence::class);
    }
}
