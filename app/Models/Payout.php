<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payout extends Model
{
    /** Provayder javobi shu vaqtdan uzoq kelmasa natija noma‘lum: xodim qo‘lda hal qiladi. */
    public const STUCK_MINUTES = 10;

    /** Qo‘lda o‘tkazma shu vaqtdan uzoq kutsa — ogohlantirish (dam olish kunlari sig‘adi). */
    public const MANUAL_HOURS = 72;

    protected $casts = ['destination' => 'encrypted:array', 'manual_at' => 'datetime'];

    // Mass assignment butunlay yopiq (SEC-19): so‘rovdan hech narsa kelmaydi, servislar forceFill/forceCreate bilan yozadi.

    /**
     * Xodimni kutayotganlar: qo‘lda o‘tkaziladigan yoki natijasi noma‘lum.
     *
     * @param  Builder<self>  $q
     */
    public function scopeNeedsStaff(Builder $q): void
    {
        $q->where('status', 'pending')->where(fn (Builder $w) => $w->whereNotNull('manual_at')->orWhere('created_at', '<', now()->subMinutes(self::STUCK_MINUTES)));
    }

    /** {@see self::scopeNeedsStaff()} bitta yozuv uchun. */
    public function waitsStaff(): bool
    {
        return $this->status === 'pending' && ($this->manual_at !== null || $this->created_at < now()->subMinutes(self::STUCK_MINUTES));
    }

    /**
     * Ogohlantirish kerak: natijasi noma‘lum yoki qo‘lda o‘tkazma kechikkan.
     *
     * @param  Builder<self>  $q
     */
    public function scopeStuck(Builder $q): void
    {
        $q->needsStaff()->where(fn (Builder $w) => $w->whereNull('manual_at')->orWhere('manual_at', '<', now()->subHours(self::MANUAL_HOURS)));
    }

    /** @return BelongsTo<Seller, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }
}
