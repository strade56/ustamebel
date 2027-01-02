<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /** Rozilik matni o‘zgarsa, versiyani oshiring: hamma qayta rozilik beradi. */
    public const CONSENT_VERSION = '2';

    /** Shu versiyadan boshlab rozilik matnida “7 kun javob bo‘lmasa, avtomatik tasdiq” qoidasi bor (COMP-14). */
    public const AUTO_CONFIRM_CONSENT = 2;

    protected $fillable = ['name', 'phone', 'locale', 'phone_verified_at', 'telegram_chat_id'];

    protected $hidden = ['remember_token', 'totp_secret', 'totp_setup_code'];

    protected function casts(): array
    {
        return ['phone_verified_at' => 'datetime', 'totp_secret' => 'encrypted', 'totp_confirmed_at' => 'datetime', 'totp_setup_expires_at' => 'datetime', 'consent_at' => 'datetime', 'blocked_at' => 'datetime'];
    }

    /** Parol ustuni yo‘q (SMS-kirish): null qaytsa, SessionGuard “eslab qolish” cookie’sini jimgina rad etadi. */
    public function getAuthPassword(): string
    {
        return '';
    }

    /** Xodimga 2FA ni birinchi ulash uchun bir martalik kod (3 kun): SMS’ning o‘zi yetarli emas (NEW-003). */
    public function issueTotpSetupCode(): string
    {
        $code = str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT);
        $this->forceFill(['totp_setup_code' => Hash::make($code), 'totp_setup_expires_at' => now()->addDays(3)])->save();

        return $code;
    }

    /** @return HasOne<Seller, $this> */
    public function seller(): HasOne
    {
        return $this->hasOne(Seller::class);
    }

    /** @return HasMany<UserNotice, $this> */
    public function notices(): HasMany
    {
        return $this->hasMany(UserNotice::class);
    }

    /** "Nodira Rahimova" -> "NR" */
    public function initials(): string
    {
        return initials((string) $this->name);
    }
}
