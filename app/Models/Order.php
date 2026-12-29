<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class Order extends Model
{
    public const STATUSES = ['awaiting_advance', 'measuring', 'estimate_approval', 'production', 'installation', 'acceptance', 'closed', 'disputed', 'cancelled'];

    /** Faqat OrderStateMachine yoqadi: shu nusxaning holatini yozishga ruxsat. */
    public bool $transitioning = false;

    // Mass assignment butunlay yopiq (SEC-19): so‘rovdan hech narsa kelmaydi, servislar forceFill/forceCreate bilan yozadi.

    protected $casts = [
        'split_bps' => 'array',
        'deadline_at' => 'datetime',
        'closed_at' => 'datetime',
        'is_late' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::created(function (self $o) {
            $o->forceFill(['number' => 'UM-'.(24816 + $o->id)])->saveQuietly();
        });
        // Holat faqat OrderStateMachine orqali o‘zgaradi (PLAN §2)
        static::updating(function (self $o) {
            if ($o->isDirty('status') && ! $o->transitioning) {
                throw new LogicException("Buyurtma holatini to‘g‘ridan-to‘g‘ri o‘zgartirib bo‘lmaydi ({$o->getOriginal('status')} → {$o->status})");
            }
        });
    }

    /** @return HasMany<OrderStage, $this> */
    public function stages(): HasMany
    {
        return $this->hasMany(OrderStage::class)->orderBy('position');
    }

    public function stage(string $code): OrderStage
    {
        return $this->stages()->where('code', $code)->firstOrFail();
    }

    /** @return BelongsTo<ServiceRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class, 'request_id');
    }

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /** @return BelongsTo<Seller, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    /**
     * Yashirilgani ham: buyurtmaga ikkinchi sharh yozilmaydi.
     *
     * @return HasOne<Review, $this>
     */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class)->withoutGlobalScope('visible');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<Dispute, $this> */
    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }

    /** @return HasMany<WarrantyClaim, $this> */
    public function warrantyClaims(): HasMany
    {
        return $this->hasMany(WarrantyClaim::class);
    }

    /** Kafolat tugaydigan sana; yopilmagan yoki kafolatsiz buyurtmada null. */
    public function warrantyUntil(): ?CarbonInterface
    {
        return $this->closed_at && $this->offer->warranty_months ? $this->closed_at->copy()->addMonths($this->offer->warranty_months) : null;
    }

    /** @return BelongsTo<User, $this> */
    public function measurer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'measurer_id');
    }
}
