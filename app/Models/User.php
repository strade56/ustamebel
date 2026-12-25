<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /** Rozilik matni o‘zgarsa, versiyani oshiring: hamma qayta rozilik beradi. */
    public const CONSENT_VERSION = '1';

    protected $fillable = ['name', 'phone', 'locale', 'phone_verified_at', 'telegram_chat_id'];

    protected $hidden = ['remember_token', 'totp_secret'];

    protected function casts(): array
    {
        return ['phone_verified_at' => 'datetime', 'totp_secret' => 'encrypted', 'totp_confirmed_at' => 'datetime', 'consent_at' => 'datetime', 'blocked_at' => 'datetime'];
    }

    /** @return HasOne<Seller, $this> */
    public function seller(): HasOne
    {
        return $this->hasOne(Seller::class);
    }

    /** "Nodira Rahimova" -> "NR" */
    public function initials(): string
    {
        return initials((string) $this->name);
    }
}
