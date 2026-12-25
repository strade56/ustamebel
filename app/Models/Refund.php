<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Refund extends Model
{
    protected $fillable = ['order_id', 'payment_id', 'amount_tiyin', 'status', 'attempts', 'external_ref', 'error', 'refunded_at'];

    protected $casts = ['refunded_at' => 'datetime'];

    /**
     * Xodim qo‘li kerak: yiqilgan yoki Payme kabinetida bekor qilinishi kutilayotgan (Payme'da savdogar qaytarishni API orqali boshlay olmaydi).
     *
     * @param  Builder<self>  $q
     */
    public function scopeNeedsStaff(Builder $q): void
    {
        $q->where(fn (Builder $w) => $w->where('status', 'failed')
            ->orWhere(fn (Builder $p) => $p->where('status', 'pending')->whereNotNull('error')->whereRelation('payment', 'provider', 'payme')));
    }

    /** {@see self::scopeNeedsStaff()} bitta yozuv uchun. */
    public function staffNeeded(): bool
    {
        return $this->status === 'failed'
            || ($this->status === 'pending' && $this->error !== null && $this->payment?->provider === 'payme');
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
