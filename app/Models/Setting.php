<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['value' => 'array'];

    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::rememberForever("setting.$key", fn () => static::find($key)?->value) ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        $before = static::find($key)?->value;
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget("setting.$key");
        // Eski va yangi qiymat auditda: kim nimani qanchadan qanchaga o‘zgartirgani ko‘rinadi
        AuditLog::record('setting.updated', null, ['meta' => ['key' => $key, 'from' => $before, 'to' => $value]]);
    }
}
