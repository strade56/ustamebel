<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    public const PROVIDERS = ['payme', 'click', 'installment'];

    // Mass assignment butunlay yopiq (SEC-19): so‘rovdan hech narsa kelmaydi, servislar forceFill/forceCreate bilan yozadi.

    protected $casts = ['stage_codes' => 'array', 'paid_at' => 'datetime', 'failed_at' => 'datetime'];

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Seller, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function isTopup(): bool
    {
        return $this->purpose === 'lead_topup';
    }

    /** @return BelongsTo<OrderStage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(OrderStage::class, 'order_stage_id');
    }

    /** @return HasMany<ProviderTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(ProviderTransaction::class);
    }

    /** To‘lash mumkin: hali yakuniy holatda emas. */
    public function isPayable(): bool
    {
        return in_array($this->status, ['created', 'pending'], true);
    }
}
